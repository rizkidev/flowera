<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * WhatsApp-style media albums: several files sent together share
 * one album_id, render as one grid bubble, upload in parallel,
 * and every payload carries the ordered album_attachments list.
 */
class AlbumMediaTest extends TestCase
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

    public function test_web_multi_upload_forms_one_album(): void
    {
        Storage::fake('public');
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $anto = $this->user('anto@flowera.id', 'co_admin');
        $conv = $this->conversation($pakRiza, $anto);

        $response = $this->actingAs($pakRiza)
            ->postJson("/chat/{$conv->id}/messages", [
                'body' => 'caption album',
                'attachments' => [
                    UploadedFile::fake()->image('satu.jpg'),
                    UploadedFile::fake()->image('dua.jpg'),
                    UploadedFile::fake()->create('tiga.mp4', 100, 'video/mp4'),
                ],
            ])
            ->assertOk();

        $messages = $response->json('messages');
        $this->assertCount(3, $messages);
        $albumId = $messages[0]['album_id'];
        $this->assertNotEmpty($albumId);
        foreach ($messages as $i => $m) {
            $this->assertSame($albumId, $m['album_id']);
            $this->assertSame($i, $m['album_position']);
        }
        // Last sibling payload lists the whole album in order.
        $this->assertSame(3, $messages[2]['album_count']);
        $this->assertSame(
            ['satu.jpg', 'dua.jpg', 'tiga.mp4'],
            array_column($messages[2]['album_attachments'], 'name')
        );
        $this->assertSame('caption album', $messages[0]['body']);
        $this->assertNull($messages[1]['body']);

        // One unread bump for the whole album, not per file.
        $unread = $conv->participantRecords()
            ->where('user_id', $anto->id)->value('unread_count');
        $this->assertSame(1, (int) $unread);

        // Poll payload carries the album as one unit.
        $poll = $this->actingAs($anto)
            ->getJson("/chat/{$conv->id}/poll?after_id=0")
            ->assertOk()
            ->json('messages');
        $this->assertSame($albumId, $poll[0]['album_id']);
        $this->assertCount(3, $poll[0]['album_attachments']);
    }

    public function test_web_parallel_album_sends_share_album_id(): void
    {
        Storage::fake('public');
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $anto = $this->user('anto@flowera.id', 'co_admin');
        $conv = $this->conversation($pakRiza, $anto);
        $albumId = 'album-test-uuid';

        // Position 1 lands first (parallel upload), then position 0
        // with the caption.
        $this->actingAs($pakRiza)->postJson("/chat/{$conv->id}/messages", [
            'attachment' => UploadedFile::fake()->image('dua.jpg'),
            'album_id' => $albumId,
            'album_position' => 1,
            'album_total' => 2,
            'client_message_id' => 'job-1',
        ])->assertOk();
        $first = $this->actingAs($pakRiza)->postJson("/chat/{$conv->id}/messages", [
            'body' => 'caption',
            'attachment' => UploadedFile::fake()->image('satu.jpg'),
            'album_id' => $albumId,
            'album_position' => 0,
            'album_total' => 2,
            'client_message_id' => 'job-0',
        ])->assertOk()->json('message');

        $this->assertSame($albumId, $first['album_id']);
        $this->assertSame(
            ['satu.jpg', 'dua.jpg'],
            array_column($first['album_attachments'], 'name')
        );
        $unread = $conv->participantRecords()
            ->where('user_id', $anto->id)->value('unread_count');
        $this->assertSame(1, (int) $unread);
    }

    public function test_worker_files_array_forms_album(): void
    {
        $billy = $this->user('billy@flowera.id');
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $worker = MuseWorker::create([
            'name' => $billy->name,
            'role' => 'Digital Media Staff',
            'flowera_user_id' => $billy->id,
            'account_label' => 'akun uji',
            'report_token_hash' => hash('sha256', 'billy-token'),
            'status' => 'approved',
        ]);
        $conv = $this->conversation($pakRiza, $billy);
        $worker->conversations()->attach($conv->id);

        $response = $this->withHeader('Authorization', 'Bearer billy-token')
            ->post("/api/worker/conversations/{$conv->id}/attachments", [
                'caption' => 'album kerudung',
                'files' => [
                    UploadedFile::fake()->image('a.jpg'),
                    UploadedFile::fake()->image('b.jpg'),
                ],
            ])
            ->assertCreated();

        $this->assertNotEmpty($response->json('album_id'));
        $message = $response->json('message');
        $this->assertSame(2, $message['album_count']);
        $this->assertSame(
            ['a.jpg', 'b.jpg'],
            array_column($message['album_attachments'], 'name')
        );
        // Worker download URLs inside the album list.
        $this->assertStringContainsString(
            "/api/worker/conversations/{$conv->id}/messages/",
            $message['album_attachments'][0]['url']
        );
        $this->assertSame(
            2,
            Message::where('album_id', $response->json('album_id'))->count()
        );
    }

    public function test_chat_page_renders_album_grid_and_viewer_nav(): void
    {
        Storage::fake('public');
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $anto = $this->user('anto@flowera.id', 'co_admin');
        $conv = $this->conversation($pakRiza, $anto);
        foreach (['satu.jpg', 'dua.jpg'] as $i => $name) {
            Message::create([
                'conversation_id' => $conv->id,
                'sender_id' => $anto->id,
                'body' => $i === 0 ? 'caption album' : null,
                'attachment_path' => "attachments/{$name}",
                'attachment_name' => $name,
                'attachment_type' => 'image/jpeg',
                'attachment_size' => 123,
                'album_id' => 'album-render',
                'album_position' => $i,
            ]);
        }

        $html = $this->actingAs($pakRiza)
            ->get("/chat/{$conv->id}")
            ->assertOk()
            ->getContent();

        // One grid bubble for the album, tiles clickable, viewer nav.
        $this->assertSame(1, substr_count($html, 'data-album-grid'));
        $this->assertStringContainsString('data-album-tile="0"', $html);
        $this->assertStringContainsString('data-album-tile="1"', $html);
        $this->assertStringContainsString('id="media-viewer-prev"', $html);
        $this->assertStringContainsString('id="media-viewer-next"', $html);
        $this->assertStringContainsString('window.mediaViewerNav', $html);
        $this->assertStringContainsString('Promise.all(jobs.map', $html);
    }
}
