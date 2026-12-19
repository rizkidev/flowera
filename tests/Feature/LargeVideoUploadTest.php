<?php

namespace Tests\Feature;

use App\Http\Controllers\ChunkedUploadController;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Large video upload: chunked resumable upload for the worker API
 * (bearer token) and the web album path, 1 MiB chunks, up to
 * 100 GB per file subject to hosting disk quota, with clear
 * errors instead of silent failures.
 */
class LargeVideoUploadTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'staff'): User
    {
        return User::create([
            'name' => ucfirst(strstr($email, '@', true)),
            'email' => $email,
            'password' => Hash::make('password'),
            'division' => 'Digital Media',
            'job_title' => 'Staff',
            'role' => $role,
            'status' => 'aktif',
        ]);
    }

    private function conversation(User $a, User $b): Conversation
    {
        $conv = Conversation::create([
            'type' => 'private',
            'created_by' => $a->id,
            'last_message_at' => now(),
        ]);
        $conv->participants()->attach([
            $a->id => ['role' => 'admin', 'joined_at' => now()],
            $b->id => ['role' => 'member', 'joined_at' => now()],
        ]);

        return $conv;
    }

    private function worker(User $user, string $token): MuseWorker
    {
        return MuseWorker::create([
            'name' => $user->name,
            'role' => 'Digital Media Staff',
            'flowera_user_id' => $user->id,
            'account_label' => 'akun uji',
            'report_token_hash' => hash('sha256', $token),
            'status' => 'approved',
        ]);
    }

    public function test_worker_chunked_upload_assembles_large_video_in_album(): void
    {
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $billy = $this->user('billy@flowera.id');
        $this->worker($billy, 'billy-token');
        $conv = $this->conversation($pakRiza, $billy);
        // Note: no task assignment; participation is enough.

        $chunkSize = ChunkedUploadController::CHUNK_SIZE;
        $content = str_repeat('v', $chunkSize + 12345);
        $totalChunks = (int) ceil(strlen($content) / $chunkSize);
        $headers = ['Authorization' => 'Bearer billy-token'];

        $init = $this->withHeaders($headers)->postJson(
            "/api/worker/conversations/{$conv->id}/attachments/chunked/init",
            [
                'original_name' => 'video-besar.mp4',
                'total_size' => strlen($content),
                'total_chunks' => $totalChunks,
                'caption' => 'video besar @Riza',
                'album_id' => 'album-video-besar',
                'album_position' => 99,
                'album_total' => 100,
            ]
        )->assertOk();
        $this->assertSame($chunkSize, $init->json('chunk_size'));
        $uploadId = $init->json('upload_id');
        $this->assertNotEmpty($uploadId);

        foreach (range(0, $totalChunks - 1) as $i) {
            $slice = substr($content, $i * $chunkSize, $chunkSize);
            $this->withHeaders($headers)->post(
                "/api/worker/attachments/chunked/{$uploadId}/chunk",
                [
                    'chunk_index' => $i,
                    'chunk' => UploadedFile::fake()->createWithContent('chunk.part', $slice),
                ]
            )->assertOk()->assertJsonPath('received_count', $i + 1);
        }

        $this->withHeaders($headers)
            ->getJson("/api/worker/attachments/chunked/{$uploadId}/status")
            ->assertOk()
            ->assertJsonPath('total_chunks', $totalChunks);

        $complete = $this->withHeaders($headers)->postJson(
            "/api/worker/attachments/chunked/{$uploadId}/complete"
        )->assertOk();

        $message = $complete->json('message');
        $this->assertSame('video-besar.mp4', $message['attachment_name']);
        $this->assertSame('album-video-besar', $message['album_id']);
        $this->assertSame(99, $message['album_position']);
        $this->assertStringContainsString(
            "/api/worker/conversations/{$conv->id}/messages/",
            $message['attachment_url']
        );
        $stored = Message::find($message['id']);
        $this->assertSame(strlen($content), (int) $stored->attachment_size);
        $this->assertSame(
            strlen($content),
            filesize(storage_path('app/public/' . $stored->attachment_path))
        );

        // Complete is idempotent: a retry returns the same message.
        $again = $this->withHeaders($headers)->postJson(
            "/api/worker/attachments/chunked/{$uploadId}/complete"
        )->assertOk();
        $this->assertSame($message['id'], $again->json('message.id'));
        $this->assertSame(1, Message::count());
    }

    public function test_chunked_init_rejects_over_100_gb_and_unsupported_format_clearly(): void
    {
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $billy = $this->user('billy@flowera.id');
        $this->worker($billy, 'billy-token');
        $conv = $this->conversation($pakRiza, $billy);
        $headers = ['Authorization' => 'Bearer billy-token'];

        $tooBig = ChunkedUploadController::MAX_TOTAL_SIZE + 1;
        $this->withHeaders($headers)->postJson(
            "/api/worker/conversations/{$conv->id}/attachments/chunked/init",
            [
                'original_name' => 'raksasa.mp4',
                'total_size' => $tooBig,
                'total_chunks' => (int) ceil($tooBig / ChunkedUploadController::CHUNK_SIZE),
            ]
        )->assertStatus(422)
            ->assertJsonPath('error', fn ($e) => str_contains($e, '100 GB'));

        $this->withHeaders($headers)->postJson(
            "/api/worker/conversations/{$conv->id}/attachments/chunked/init",
            [
                'original_name' => 'jahat.php',
                'total_size' => 2048,
                'total_chunks' => 1,
            ]
        )->assertStatus(422)
            ->assertJsonPath('error', fn ($e) => str_contains($e, 'tidak didukung'));

        // Bad token is still 401, not a silent failure.
        $this->withHeaders(['Authorization' => 'Bearer salah'])->postJson(
            "/api/worker/conversations/{$conv->id}/attachments/chunked/init",
            [
                'original_name' => 'video.mp4',
                'total_size' => 2048,
                'total_chunks' => 1,
            ]
        )->assertStatus(401);
    }

    public function test_web_chunked_album_video_and_page_wiring(): void
    {
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $anto = $this->user('anto@flowera.id', 'co_admin');
        $conv = $this->conversation($pakRiza, $anto);

        $content = str_repeat('w', 5000);
        $init = $this->actingAs($pakRiza)->postJson(
            "/uploads/chunked/{$conv->id}/init",
            [
                'original_name' => 'album-video.webm',
                'total_size' => strlen($content),
                'total_chunks' => 1,
                'caption' => 'caption album',
                'album_id' => 'album-web',
                'album_position' => 0,
                'album_total' => 2,
            ]
        )->assertOk();
        $uploadId = $init->json('upload_id');

        $this->actingAs($pakRiza)->post(
            "/uploads/chunked/{$uploadId}/chunk",
            [
                'chunk_index' => 0,
                'chunk' => UploadedFile::fake()->createWithContent('chunk.part', $content),
            ]
        )->assertOk();

        $complete = $this->actingAs($pakRiza)->postJson(
            "/uploads/chunked/{$uploadId}/complete"
        )->assertOk();
        $this->assertSame('album-web', $complete->json('message.album_id'));
        $this->assertSame('caption album', $complete->json('message.body'));

        // Chat page carries the 1 MiB chunked sender with retry,
        // the 100 GB pre-check and visible error text.
        $html = $this->actingAs($pakRiza)
            ->get("/chat/{$conv->id}")
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('const chunkSize = 1024 * 1024', $html);
        $this->assertStringContainsString('100 * 1024 * 1024 * 1024', $html);
        $this->assertStringContainsString('Batas upload Flowera adalah 100 GB', $html);
        $this->assertStringContainsString('data-tile-error', $html);
    }
}
