<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UnreadBadgeTest extends TestCase
{
    use RefreshDatabase;

    private function makeUsersAndWorker(string $rawToken = 'test-worker-token-123'): array
    {
        $pakRiza = User::create([
            'name' => 'Pak Riza',
            'email' => 'riza@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'founder',
            'status' => 'aktif',
        ]);

        $anto = User::create([
            'name' => 'Anto General Manager',
            'email' => 'anto@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'co_admin',
            'status' => 'aktif',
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

    private function unreadFor(User $user, Conversation $conversation): int
    {
        return (int) ConversationParticipant::where('user_id', $user->id)
            ->where('conversation_id', $conversation->id)
            ->value('unread_count');
    }

    public function test_worker_message_increments_recipient_unread_and_list_page_keeps_it(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => 'Halo Pak Riza'])
            ->assertStatus(201);

        $this->assertSame(1, $this->unreadFor($pakRiza, $conversation));
        $this->assertSame(0, $this->unreadFor($anto, $conversation));

        // Sitting on the chat list must not mark the previewed
        // conversation read, and the item shows badge + bold styling.
        $this->actingAs($pakRiza)
            ->get('/chat')
            ->assertOk()
            ->assertSee('data-unread-badge', false)
            ->assertSee('data-unread-count="1"', false)
            ->assertSee('font-bold', false);

        $this->assertSame(1, $this->unreadFor($pakRiza, $conversation));
    }

    public function test_peek_and_hidden_poll_keep_unread_but_opening_room_clears_it(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => 'Pesan belum dibaca'])
            ->assertStatus(201);

        // Hover/touch prefetch must not clear the badge.
        $this->actingAs($pakRiza)
            ->getJson("/chat/{$conversation->id}/data?peek=1")
            ->assertOk();
        $this->assertSame(1, $this->unreadFor($pakRiza, $conversation));

        // Room poll while the room is not visible must not clear it.
        $this->actingAs($pakRiza)
            ->getJson("/chat/{$conversation->id}/poll?after_id=0")
            ->assertOk();
        $this->assertSame(1, $this->unreadFor($pakRiza, $conversation));

        // Actually opening the room clears it.
        $this->actingAs($pakRiza)
            ->get("/chat/{$conversation->id}")
            ->assertOk();
        $this->assertSame(0, $this->unreadFor($pakRiza, $conversation));
    }

    public function test_visible_poll_clears_unread(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => 'Pesan terlihat'])
            ->assertStatus(201);

        $this->actingAs($pakRiza)
            ->getJson("/chat/{$conversation->id}/poll?after_id=0&visible=1")
            ->assertOk();

        $this->assertSame(0, $this->unreadFor($pakRiza, $conversation));
    }
}
