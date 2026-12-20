<?php

namespace Tests\Feature;

use App\Models\ChunkedUpload;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttachmentRetentionTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private Conversation $conv;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->sender = User::create([
            'name' => 'Pengirim',
            'email' => 'pengirim@flowera.id',
            'password' => Hash::make('password'),
            'division' => 'Umum',
            'job_title' => 'Staff',
            'role' => 'staff',
            'status' => 'aktif',
        ]);
        $this->conv = Conversation::create([
            'type' => 'group',
            'name' => 'Grup Uji',
            'created_by' => $this->sender->id,
            'last_message_at' => now(),
        ]);
        $this->conv->participants()->attach($this->sender->id, ['role' => 'member', 'joined_at' => now()]);
    }

    private function attachmentMessage(string $path, int $ageDays, ?string $albumId = null): Message
    {
        Storage::disk('public')->put($path, 'isi-file-' . $path);
        $message = Message::create([
            'conversation_id' => $this->conv->id,
            'sender_id' => $this->sender->id,
            'body' => 'caption tetap ada',
            'attachment_path' => $path,
            'attachment_name' => basename($path),
            'attachment_type' => 'application/pdf',
            'attachment_size' => 123,
            'album_id' => $albumId,
        ]);
        $message->forceFill(['created_at' => now()->subDays($ageDays)])->saveQuietly();

        return $message->fresh();
    }

    public function test_prune_deletes_eight_day_old_attachment_but_keeps_six_day_old_and_caption(): void
    {
        $old = $this->attachmentMessage('attachments/lama.pdf', 8);
        $fresh = $this->attachmentMessage('attachments/baru.pdf', 6);
        $albumOld = $this->attachmentMessage('attachments/album-1.pdf', 9, 'album-uji');
        $albumOld2 = $this->attachmentMessage('attachments/album-2.pdf', 9, 'album-uji');

        $this->artisan('flowera:prune-expired-attachments')->assertSuccessful();

        Storage::disk('public')->assertMissing('attachments/lama.pdf');
        Storage::disk('public')->assertMissing('attachments/album-1.pdf');
        Storage::disk('public')->assertMissing('attachments/album-2.pdf');
        Storage::disk('public')->assertExists('attachments/baru.pdf');

        $old->refresh();
        $this->assertNull($old->attachment_path);
        $this->assertNull($old->attachment_size);
        $this->assertSame('lama.pdf', $old->attachment_name);
        $this->assertSame('caption tetap ada', $old->body);
        $this->assertNull($albumOld->fresh()->attachment_path);
        $this->assertNull($albumOld2->fresh()->attachment_path);
        $this->assertSame('attachments/baru.pdf', $fresh->fresh()->attachment_path);

        // Idempotent: a second run succeeds and changes nothing.
        $this->artisan('flowera:prune-expired-attachments')->assertSuccessful();
        Storage::disk('public')->assertExists('attachments/baru.pdf');
    }

    public function test_prune_never_touches_avatars(): void
    {
        Storage::disk('public')->put('avatars/profil.webp', 'avatar-bytes');
        Storage::disk('public')->put('avatars/animations/1/idle.webp', 'animasi-bytes');
        $this->sender->forceFill(['avatar_path' => 'avatars/profil.webp'])->saveQuietly();
        $this->attachmentMessage('attachments/lama.pdf', 30);

        $this->artisan('flowera:prune-expired-attachments')->assertSuccessful();

        Storage::disk('public')->assertExists('avatars/profil.webp');
        Storage::disk('public')->assertExists('avatars/animations/1/idle.webp');
        $this->actingAs($this->sender)->get('/media/avatars/profil.webp')->assertOk();
    }

    public function test_expired_attachment_download_is_refused_before_prune(): void
    {
        $old = $this->attachmentMessage('attachments/lama.pdf', 8);
        $fresh = $this->attachmentMessage('attachments/baru.pdf', 6);

        MuseWorker::create([
            'name' => 'Pekerja',
            'role' => 'Staff',
            'flowera_user_id' => $this->sender->id,
            'account_label' => 'akun uji',
            'report_token_hash' => hash('sha256', 'token-uji'),
            'status' => 'approved',
        ]);

        // File still on disk, but past 7 days: web and worker refuse.
        $this->actingAs($this->sender)->get('/media/attachments/lama.pdf')->assertStatus(410);
        $this->withHeader('Authorization', 'Bearer token-uji')
            ->get("/api/worker/conversations/{$this->conv->id}/messages/{$old->id}/attachment")
            ->assertStatus(410);

        $this->actingAs($this->sender)->get('/media/attachments/baru.pdf')->assertOk();
        $this->withHeader('Authorization', 'Bearer token-uji')
            ->get("/api/worker/conversations/{$this->conv->id}/messages/{$fresh->id}/attachment")
            ->assertOk();
    }

    public function test_prune_cleans_unfinished_chunked_upload_older_than_seven_days(): void
    {
        $uploadId = (string) Str::uuid();
        $chunkDir = storage_path('app/chunks/' . $uploadId);
        File::ensureDirectoryExists($chunkDir);
        File::put($chunkDir . '/0.part', 'potongan');

        $upload = ChunkedUpload::create([
            'upload_id' => $uploadId,
            'user_id' => $this->sender->id,
            'conversation_id' => $this->conv->id,
            'original_name' => 'video.mp4',
            'total_size' => 1000,
            'total_chunks' => 1,
            'received_chunks' => [0],
            'expires_at' => now()->subDays(7),
            'status' => 'pending',
        ]);
        $upload->forceFill(['created_at' => now()->subDays(8)])->saveQuietly();

        try {
            $this->artisan('flowera:prune-expired-attachments')->assertSuccessful();
            $this->assertDirectoryDoesNotExist($chunkDir);
            $this->assertDatabaseMissing('chunked_uploads', ['id' => $upload->id]);
        } finally {
            File::deleteDirectory($chunkDir);
        }
    }
}
