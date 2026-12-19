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
 * Multi-media send: several files at once, each its own message,
 * caption/reply on the first file only (WhatsApp-style).
 */
class MultiMediaUploadTest extends TestCase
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

    public function test_web_multi_upload_creates_one_message_per_file(): void
    {
        Storage::fake('public');
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $anto = $this->user('anto@flowera.id', 'co_admin');
        $conv = $this->conversation($pakRiza, $anto);
        $original = Message::create([
            'conversation_id' => $conv->id,
            'sender_id' => $anto->id,
            'body' => 'pesan asal',
        ]);

        $response = $this->actingAs($pakRiza)
            ->postJson("/chat/{$conv->id}/messages", [
                'body' => 'ini caption album',
                'reply_to_id' => $original->id,
                'attachments' => [
                    UploadedFile::fake()->image('satu.jpg'),
                    UploadedFile::fake()->create('dua.mp4', 100, 'video/mp4'),
                    UploadedFile::fake()->create('tiga.pdf', 50, 'application/pdf'),
                ],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $messages = $response->json('messages');
        $this->assertCount(3, $messages);
        $this->assertSame('satu.jpg', $messages[0]['attachment_name']);
        $this->assertSame('dua.mp4', $messages[1]['attachment_name']);
        $this->assertSame('tiga.pdf', $messages[2]['attachment_name']);
        // Caption + reply quote only on the first file.
        $this->assertSame('ini caption album', $messages[0]['body']);
        $this->assertSame($original->id, $messages[0]['reply_to']['id']);
        $this->assertNull($messages[1]['body']);
        $this->assertNull($messages[1]['reply_to']);
        $this->assertSame(3, Message::where('conversation_id', $conv->id)
            ->whereNotNull('attachment_path')->count());

        // Exactly 100 files is accepted.
        $hundred = array_map(
            fn ($i) => UploadedFile::fake()->image("h{$i}.jpg"),
            range(1, 100)
        );
        $this->actingAs($pakRiza)
            ->postJson("/chat/{$conv->id}/messages", ['attachments' => $hundred])
            ->assertOk()
            ->assertJsonCount(100, 'messages');

        // More than 100 files is rejected.
        $tooMany = array_map(
            fn ($i) => UploadedFile::fake()->image("f{$i}.jpg"),
            range(1, 101)
        );
        $this->actingAs($pakRiza)
            ->postJson("/chat/{$conv->id}/messages", ['attachments' => $tooMany])
            ->assertUnprocessable();
    }

    public function test_worker_multi_upload_files_array(): void
    {
        $billy = $this->user('billy@flowera.id');
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        MuseWorker::create([
            'name' => $billy->name,
            'role' => 'Digital Media Staff',
            'flowera_user_id' => $billy->id,
            'account_label' => 'akun uji',
            'report_token_hash' => hash('sha256', 'billy-token'),
            'status' => 'approved',
        ]);
        $conv = $this->conversation($pakRiza, $billy);
        // Worker uploads require the conversation as an assigned task.
        $worker = MuseWorker::where('flowera_user_id', $billy->id)->first();
        $worker->conversations()->attach($conv->id);

        $response = $this->withHeader('Authorization', 'Bearer billy-token')
            ->post("/api/worker/conversations/{$conv->id}/attachments", [
                'caption' => 'video kerudung',
                'files' => [
                    UploadedFile::fake()->create('iklan.mp4', 100, 'video/mp4'),
                    UploadedFile::fake()->image('cover.jpg'),
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $messages = $response->json('messages');
        $this->assertCount(2, $messages);
        $this->assertSame('iklan.mp4', $messages[0]['attachment_name']);
        $this->assertSame('video kerudung', $messages[0]['body']);
        $this->assertSame('cover.jpg', $messages[1]['attachment_name']);
        $this->assertNull($messages[1]['body']);

        // More than 100 worker files is rejected.
        $tooMany = array_map(
            fn ($i) => UploadedFile::fake()->image("w{$i}.jpg"),
            range(1, 101)
        );
        $this->withHeader('Authorization', 'Bearer billy-token')
            ->post("/api/worker/conversations/{$conv->id}/attachments", ['files' => $tooMany])
            ->assertUnprocessable();

        // No file at all: 422. Bad token: 401.
        $this->withHeader('Authorization', 'Bearer billy-token')
            ->postJson("/api/worker/conversations/{$conv->id}/attachments", [])
            ->assertUnprocessable();
        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->post("/api/worker/conversations/{$conv->id}/attachments", [
                'files' => [UploadedFile::fake()->image('x.jpg')],
            ])
            ->assertUnauthorized();
    }

    public function test_composer_renders_multi_file_grid_preview(): void
    {
        $pakRiza = $this->user('riza@flowera.id', 'founder');
        $anto = $this->user('anto@flowera.id', 'co_admin');
        $conv = $this->conversation($pakRiza, $anto);

        $html = $this->actingAs($pakRiza)
            ->get("/chat/{$conv->id}")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="attachments[]" multiple', $html);
        $this->assertStringContainsString('id="attachment-preview-grid"', $html);
        $this->assertStringContainsString('onclick="addMoreAttachments()"', $html);
        $this->assertStringContainsString('window.removeAttachmentItem = function', $html);
        $this->assertStringContainsString('MAX_ATTACHMENT_FILES = 100', $html);
        $this->assertStringContainsString('data-upload-bar', $html);
    }
}
