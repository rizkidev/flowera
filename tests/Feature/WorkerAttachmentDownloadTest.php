<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkerAttachmentDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email): User
    {
        return User::create([
            'name' => ucfirst(strstr($email, '@', true)),
            'email' => $email,
            'password' => Hash::make('password'),
            'division' => 'Digital Media',
            'job_title' => 'Staff',
            'role' => 'staff',
            'status' => 'aktif',
        ]);
    }

    private function worker(User $user, string $token): MuseWorker
    {
        return MuseWorker::create([
            'name' => $user->name,
            'role' => 'Digital Media',
            'flowera_user_id' => $user->id,
            'account_label' => 'akun uji',
            'report_token_hash' => hash('sha256', $token),
            'status' => 'approved',
        ]);
    }

    public function test_participant_worker_downloads_attachment_without_task_assignment(): void
    {
        Storage::fake('public');
        $sender = $this->user('billy@flowera.id');
        $peer = $this->user('alan@flowera.id');
        $outsider = $this->user('outsider@flowera.id');
        $this->worker($peer, 'alan-token');
        $this->worker($outsider, 'outsider-token');

        $conv = Conversation::create([
            'type' => 'group',
            'name' => 'RIZKI DEV CORPORATION',
            'created_by' => $sender->id,
            'last_message_at' => now(),
        ]);
        $conv->participants()->attach([
            $sender->id => ['role' => 'member', 'joined_at' => now()],
            $peer->id => ['role' => 'member', 'joined_at' => now()],
        ]);
        // Deliberately no muse_worker_conversations assignment for Alan:
        // group participation alone must be enough to fetch the file.
        Storage::disk('public')->put('attachments/video.mp4', 'fake-video-bytes');
        $message = Message::create([
            'conversation_id' => $conv->id,
            'sender_id' => $sender->id,
            'attachment_path' => 'attachments/video.mp4',
            'attachment_name' => 'video.mp4',
            'attachment_type' => 'video/mp4',
        ]);
        $url = "/api/worker/conversations/{$conv->id}/messages/{$message->id}/attachment";

        $this->withHeader('Authorization', 'Bearer alan-token')->get($url)->assertOk();
        // The /media URL form works with the worker token too.
        $this->withHeader('Authorization', 'Bearer alan-token')
            ->get('/media/attachments/video.mp4')->assertOk();
        // Non-participant worker and bad token are rejected.
        $this->withHeader('Authorization', 'Bearer outsider-token')->get($url)->assertForbidden();
        $this->withHeader('Authorization', 'Bearer outsider-token')
            ->get('/media/attachments/video.mp4')->assertForbidden();
        $this->withHeader('Authorization', 'Bearer wrong-token')->get($url)->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->get('/media/attachments/video.mp4')->assertUnauthorized();
        // Missing file / wrong conversation: 404.
        $this->withHeader('Authorization', 'Bearer alan-token')
            ->get("/api/worker/conversations/{$conv->id}/messages/999999/attachment")
            ->assertNotFound();
        // Web login participant still downloads as before; guest is
        // sent to login.
        $this->actingAs($peer)->get('/media/attachments/video.mp4')->assertOk();
        auth()->logout();
        $this->get('/media/attachments/video.mp4')->assertRedirect('/login');
    }
}
