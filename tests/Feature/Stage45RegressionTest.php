<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Stage45RegressionTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'staff'): User
    {
        return User::create([
            'name' => ucfirst(strstr($email, '@', true)),
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
            'status' => 'aktif',
        ]);
    }

    private function privateConversation(User $a, User $b): Conversation
    {
        $conv = Conversation::create([
            'type' => 'private',
            'private_pair_key' => Conversation::privatePairKey($a->id, $b->id),
            'created_by' => $a->id,
            'last_message_at' => now(),
        ]);
        $conv->participants()->attach([
            $a->id => ['role' => 'member', 'joined_at' => now()],
            $b->id => ['role' => 'member', 'joined_at' => now()],
        ]);

        return $conv;
    }

    private function worker(User $workerUser, string $token = 'stage45-token'): MuseWorker
    {
        return MuseWorker::create([
            'name' => $workerUser->name,
            'role' => 'Digital Media',
            'flowera_user_id' => $workerUser->id,
            'account_label' => 'akun uji',
            'report_token_hash' => hash('sha256', $token),
            'status' => 'approved',
        ]);
    }

    public function test_media_requires_login_and_participant(): void
    {
        Storage::fake('public');
        $owner = $this->user('owner@flowera.id');
        $outsider = $this->user('outsider@flowera.id');
        $peer = $this->user('peer@flowera.id');
        $conv = $this->privateConversation($owner, $peer);
        Storage::disk('public')->put('attachments/secret.txt', 'rahasia');
        Message::create([
            'conversation_id' => $conv->id,
            'sender_id' => $owner->id,
            'attachment_path' => 'attachments/secret.txt',
            'attachment_name' => 'secret.txt',
        ]);

        $this->get('/media/attachments/secret.txt')->assertRedirect('/login');
        $this->actingAs($outsider)->get('/media/attachments/secret.txt')->assertForbidden();
        $this->actingAs($peer)->get('/media/attachments/secret.txt')->assertOk();
        // Path traversal must not escape the public storage folder.
        $this->actingAs($peer)->get('/media/../secret.txt')->assertNotFound();
    }

    public function test_worker_loses_access_when_not_participant(): void
    {
        $admin = $this->user('admin@flowera.id', 'founder');
        $workerUser = $this->user('billy@flowera.id');
        $worker = $this->worker($workerUser);
        $conv = $this->privateConversation($admin, $workerUser);
        // Assigned as a task but then removed as a participant.
        $worker->allConversations()->attach($conv->id, ['is_disabled' => false]);
        $conv->participants()->detach($workerUser->id);

        $this->withHeader('Authorization', 'Bearer stage45-token')
            ->getJson("/api/worker/conversations/{$conv->id}/messages")
            ->assertForbidden();
        $this->withHeader('Authorization', 'Bearer stage45-token')
            ->postJson("/api/worker/conversations/{$conv->id}/messages", ['body' => 'halo'])
            ->assertForbidden();
    }

    public function test_reply_to_must_be_same_conversation(): void
    {
        $a = $this->user('a@flowera.id');
        $b = $this->user('b@flowera.id');
        $c = $this->user('c@flowera.id');
        $conv1 = $this->privateConversation($a, $b);
        $conv2 = $this->privateConversation($a, $c);
        $foreign = Message::create([
            'conversation_id' => $conv2->id, 'sender_id' => $c->id, 'body' => 'rahasia',
        ]);

        $this->actingAs($a)
            ->postJson("/chat/{$conv1->id}/messages", ['body' => 'kutip', 'reply_to_id' => $foreign->id])
            ->assertUnprocessable();
        $this->assertDatabaseMissing('messages', ['body' => 'kutip']);
    }

    public function test_token_report_requires_both_token_types_and_reset(): void
    {
        $workerUser = $this->user('fajar@flowera.id');
        $worker = $this->worker($workerUser);

        // Missing extra tokens / reset -> 422, nothing stored.
        $this->withHeader('Authorization', 'Bearer stage45-token')
            ->postJson('/api/token-tracker/report', [
                'plan' => 'free', 'weekly_used_percent' => 100,
            ])->assertUnprocessable();
        $this->assertSame(0, TokenUsage::count());

        // Complete report -> stored with worker_id and server time,
        // even if the client tries to backdate reported_at.
        $this->withHeader('Authorization', 'Bearer stage45-token')
            ->postJson('/api/token-tracker/report', [
                'plan' => 'free',
                'weekly_used_percent' => 100,
                'weekly_reset_at' => now()->addDays(3)->format('Y-m-d H:i'),
                'extra_tokens_used_percent' => 22,
                'extra_tokens_left' => 1500000000,
                'reported_at' => '2000-01-01 00:00:00',
            ])->assertCreated();

        $usage = TokenUsage::first();
        $this->assertSame($worker->id, $usage->worker_id);
        $this->assertTrue($usage->reported_at->isToday());
    }

    public function test_manual_token_entry_is_admin_only(): void
    {
        $staff = $this->user('staff@flowera.id');
        $payload = [
            'worker_name' => 'Fajar', 'account_label' => 'akun', 'plan' => 'free',
            'weekly_used_percent' => 10,
            'weekly_reset_at' => now()->addDay()->format('Y-m-d H:i'),
            'extra_tokens_used_percent' => 5, 'extra_tokens_left' => 1000,
        ];

        $this->actingAs($staff)->post('/token-tracker', $payload)->assertForbidden();
        $this->assertSame(0, TokenUsage::count());
    }

    public function test_web_and_worker_send_are_idempotent(): void
    {
        $a = $this->user('a@flowera.id');
        $b = $this->user('b@flowera.id');
        $conv = $this->privateConversation($a, $b);

        $first = $this->actingAs($a)->postJson("/chat/{$conv->id}/messages", [
            'body' => 'sekali saja', 'client_message_id' => 'web-key-1',
        ])->assertOk();
        $retry = $this->actingAs($a)->postJson("/chat/{$conv->id}/messages", [
            'body' => 'sekali saja', 'client_message_id' => 'web-key-1',
        ])->assertOk()->assertJson(['duplicate' => true]);

        $this->assertSame($first->json('message.id'), $retry->json('message.id'));
        $this->assertSame(1, Message::where('body', 'sekali saja')->count());

        // Worker API retry with the same key returns the same id.
        $worker = $this->worker($b);
        $worker->allConversations()->attach($conv->id, ['is_disabled' => false]);
        $w1 = $this->withHeader('Authorization', 'Bearer stage45-token')
            ->postJson("/api/worker/conversations/{$conv->id}/messages", [
                'body' => 'dari pekerja', 'client_message_id' => 'worker-key-1',
            ])->assertCreated();
        $w2 = $this->withHeader('Authorization', 'Bearer stage45-token')
            ->postJson("/api/worker/conversations/{$conv->id}/messages", [
                'body' => 'dari pekerja', 'client_message_id' => 'worker-key-1',
            ])->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame($w1->json('id'), $w2->json('id'));
        $this->assertSame(1, Message::where('body', 'dari pekerja')->count());
    }

    public function test_bootstrap_has_contacts_and_no_pin(): void
    {
        $a = $this->user('a@flowera.id');
        $this->user('b@flowera.id');
        $a->getOrCreateSettings()->update(['two_factor_pin' => Hash::make('123456')]);

        $res = $this->actingAs($a)->getJson('/api/bootstrap')->assertOk();
        $res->assertJsonStructure(['user', 'settings', 'conversations', 'groups', 'contacts', 'token_tracker']);
        $this->assertArrayNotHasKey('two_factor_pin', $res->json('settings'));
    }
}
