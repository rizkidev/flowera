<?php

namespace Tests\Feature;

use App\Events\UserTyping;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReceiptTypingTest extends TestCase
{
    use RefreshDatabase;

    private function makeUsersAndWorker(string $rawToken = 'test-worker-token-456'): array
    {
        $pakRiza = User::create([
            'name' => 'Pak Riza',
            'email' => 'riza@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'founder',
            'status' => 'aktif',
            'is_online' => false,
        ]);

        $anto = User::create([
            'name' => 'Anto General Manager',
            'email' => 'anto@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'co_admin',
            'status' => 'aktif',
            'is_online' => true,
        ]);

        $worker = MuseWorker::create([
            'name' => 'Anto General Manager',
            'role' => 'Engineering & IT',
            'flowera_user_id' => $anto->id,
            'account_label' => 'akun utama',
            'report_token_hash' => hash('sha256', $rawToken),
            'status' => 'approved',
        ]);

        $conversation = Conversation::create([
            'type' => 'private',
            'created_by' => $pakRiza->id,
        ]);
        $conversation->participants()->attach($pakRiza->id, ['role' => 'admin', 'unread_count' => 0, 'joined_at' => now()]);
        $conversation->participants()->attach($anto->id, ['role' => 'member', 'unread_count' => 0, 'joined_at' => now()]);
        $worker->conversations()->attach($conversation->id);

        return [$pakRiza, $anto, $worker, $conversation, $rawToken];
    }

    public function test_offline_recipient_one_tick_then_ack_two_ticks_then_read_blue(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();

        // Pak Riza offline: stored only, one tick.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => 'Halo Pak Riza'])
            ->assertStatus(201);

        $message = Message::firstOrFail();
        $this->assertNull($message->delivered_at);
        $this->assertNull($message->read_at);

        // His device receives it (list/realtime ack): two grey ticks,
        // unread badge untouched.
        $this->actingAs($pakRiza)
            ->postJson("/chat/{$conversation->id}/delivered", ['last_message_id' => $message->id])
            ->assertOk()
            ->assertJson(['ok' => true, 'delivered' => 1]);

        $message->refresh();
        $this->assertNotNull($message->delivered_at);
        $this->assertNull($message->read_at);

        // Opening the room: read_at filled, blue ticks.
        $this->actingAs($pakRiza)
            ->postJson("/chat/{$conversation->id}/read")
            ->assertOk();

        $message->refresh();
        $this->assertNotNull($message->read_at);
        $this->assertNotNull($message->delivered_at);
    }

    public function test_online_recipient_is_delivered_at_send_time(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();
        $pakRiza->update(['is_online' => true]);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => 'Langsung sampai'])
            ->assertStatus(201);

        $message = Message::firstOrFail();
        $this->assertNotNull($message->delivered_at);
        $this->assertNull($message->read_at);
    }

    public function test_visible_poll_marks_read_at(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => 'Dibaca lewat poll'])
            ->assertStatus(201);

        $this->actingAs($pakRiza)
            ->getJson("/chat/{$conversation->id}/poll?after_id=0&visible=1")
            ->assertOk();

        $message = Message::firstOrFail();
        $this->assertNotNull($message->read_at);
        $this->assertNotNull($message->delivered_at);
    }

    public function test_worker_typing_endpoint_broadcasts_and_guards(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();
        Event::fake([UserTyping::class]);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/typing', ['conversation_id' => $conversation->id, 'typing' => true])
            ->assertOk()
            ->assertJson(['ok' => true, 'typing' => true]);

        Event::assertDispatched(UserTyping::class, function (UserTyping $event) use ($conversation, $anto) {
            return $event->conversationId === $conversation->id
                && $event->userId === $anto->id
                && $event->typing === true;
        });

        // Wrong token: 401.
        $this->withHeader('Authorization', 'Bearer token-salah')
            ->postJson('/api/worker/typing', ['conversation_id' => $conversation->id, 'typing' => true])
            ->assertStatus(401);

        // Conversation the worker is not part of: 403.
        $other = Conversation::create(['type' => 'private', 'created_by' => $pakRiza->id]);
        $other->participants()->attach($pakRiza->id, ['role' => 'admin', 'joined_at' => now()]);
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/typing', ['conversation_id' => $other->id, 'typing' => true])
            ->assertStatus(403);
    }

    public function test_web_typing_endpoint_requires_participant(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();
        Event::fake([UserTyping::class]);

        $this->actingAs($pakRiza)
            ->postJson("/chat/{$conversation->id}/typing", ['typing' => true])
            ->assertOk();

        Event::assertDispatched(UserTyping::class);

        $outsider = User::create([
            'name' => 'Orang Lain',
            'email' => 'lain@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'staff',
            'status' => 'aktif',
        ]);
        $this->actingAs($outsider)
            ->postJson("/chat/{$conversation->id}/typing", ['typing' => true])
            ->assertStatus(403);
        $this->actingAs($outsider)
            ->postJson("/chat/{$conversation->id}/delivered", [])
            ->assertStatus(403);
    }
}
