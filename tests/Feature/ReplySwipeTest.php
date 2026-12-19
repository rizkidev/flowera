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

class ReplySwipeTest extends TestCase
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

    private function privateConversation(User $a, User $b): Conversation
    {
        $conv = Conversation::create([
            'type' => 'private',
            'created_by' => $a->id,
            'last_message_at' => now(),
        ]);
        $conv->participants()->attach([
            $a->id => ['role' => 'member', 'joined_at' => now()],
            $b->id => ['role' => 'member', 'joined_at' => now()],
        ]);

        return $conv;
    }

    public function test_web_reply_valid_and_payload_carries_quote(): void
    {
        $a = $this->user('riza@flowera.id', 'founder');
        $b = $this->user('anto@flowera.id');
        $conv = $this->privateConversation($a, $b);
        $orig = Message::create([
            'conversation_id' => $conv->id, 'sender_id' => $b->id, 'body' => 'pesan asal',
        ]);

        $this->actingAs($a)
            ->postJson("/chat/{$conv->id}/messages", ['body' => 'balasan', 'reply_to_id' => $orig->id])
            ->assertOk()
            ->assertJsonPath('message.reply_to.id', $orig->id)
            ->assertJsonPath('message.reply_to.sender_name', $b->name)
            ->assertJsonPath('message.reply_to.body', 'pesan asal');

        $this->assertDatabaseHas('messages', ['body' => 'balasan', 'reply_to_id' => $orig->id]);

        // Poll and bootstrap carry the same quote without a reload.
        $this->actingAs($a)->getJson("/chat/{$conv->id}/poll?after_id=0")
            ->assertOk()
            ->assertJsonPath('messages.1.reply_to.id', $orig->id);
        $this->actingAs($a)->getJson('/api/bootstrap')
            ->assertOk()
            ->assertJsonPath('latest_conversation.messages.1.reply_to.id', $orig->id)
            ->assertJsonPath('latest_conversation.messages.1.reply_to_id', $orig->id);
    }

    public function test_web_reply_to_other_conversation_rejected(): void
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

    public function test_web_attachment_reply_and_foreign_attachment_reply_rejected(): void
    {
        Storage::fake('public');
        $a = $this->user('a@flowera.id');
        $b = $this->user('b@flowera.id');
        $c = $this->user('c@flowera.id');
        $conv = $this->privateConversation($a, $b);
        $other = $this->privateConversation($a, $c);
        $orig = Message::create([
            'conversation_id' => $conv->id, 'sender_id' => $b->id, 'body' => 'asal',
        ]);
        $foreign = Message::create([
            'conversation_id' => $other->id, 'sender_id' => $c->id, 'body' => 'asing',
        ]);

        $this->actingAs($a)->postJson("/chat/{$conv->id}/messages", [
            'body' => 'dengan foto',
            'reply_to_id' => $orig->id,
            'attachment' => UploadedFile::fake()->image('foto.jpg'),
        ])->assertOk()->assertJsonPath('message.reply_to.id', $orig->id);

        $this->actingAs($a)->postJson("/chat/{$conv->id}/messages", [
            'body' => 'salah kutip',
            'reply_to_id' => $foreign->id,
            'attachment' => UploadedFile::fake()->image('foto2.jpg'),
        ])->assertUnprocessable();
    }

    public function test_worker_reply_send_read_and_foreign_rejected(): void
    {
        $founder = $this->user('riza@flowera.id', 'founder');
        $workerUser = $this->user('alan@flowera.id');
        $worker = $this->worker($workerUser, 'alan-token');
        $conv = $this->privateConversation($founder, $workerUser);
        $worker->allConversations()->attach($conv->id, ['is_disabled' => false]);
        $orig = Message::create([
            'conversation_id' => $conv->id, 'sender_id' => $founder->id, 'body' => 'tugas asal',
        ]);

        $other = $this->privateConversation($founder, $this->user('billy@flowera.id'));
        $foreign = Message::create([
            'conversation_id' => $other->id, 'sender_id' => $founder->id, 'body' => 'asing',
        ]);

        $this->withHeader('Authorization', 'Bearer alan-token')
            ->postJson("/api/worker/conversations/{$conv->id}/messages", [
                'body' => 'siap Pak', 'reply_to_id' => $orig->id,
            ])
            ->assertCreated()
            ->assertJsonPath('reply_to_id', $orig->id)
            ->assertJsonPath('reply_to.body', 'tugas asal');

        $this->withHeader('Authorization', 'Bearer alan-token')
            ->postJson("/api/worker/conversations/{$conv->id}/messages", [
                'body' => 'salah', 'reply_to_id' => $foreign->id,
            ])
            ->assertUnprocessable();

        $this->withHeader('Authorization', 'Bearer alan-token')
            ->getJson("/api/worker/conversations/{$conv->id}/messages?after_id=0")
            ->assertOk()
            ->assertJsonPath('messages.1.reply_to_id', $orig->id)
            ->assertJsonPath('messages.1.reply_to.sender_name', $founder->name)
            ->assertJsonPath('messages.1.reply_to.body', 'tugas asal');
    }

    public function test_chat_page_has_swipe_reply_and_quote_jump_markup(): void
    {
        $a = $this->user('riza@flowera.id', 'founder');
        $b = $this->user('anto@flowera.id');
        $conv = $this->privateConversation($a, $b);
        $orig = Message::create([
            'conversation_id' => $conv->id, 'sender_id' => $b->id, 'body' => 'pesan asal',
        ]);
        Message::create([
            'conversation_id' => $conv->id, 'sender_id' => $a->id,
            'body' => 'balasan', 'reply_to_id' => $orig->id,
        ]);

        $this->actingAs($a)->get("/chat/{$conv->id}")
            ->assertOk()
            ->assertSee('data-reply-sender', false)
            ->assertSee('data-reply-quote="'.$orig->id.'"', false)
            ->assertSee('flowera-reply-arrow', false)
            ->assertSee('jumpToMessage', false)
            ->assertSee('pointermove', false);
    }
}
