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
            ->assertSee('font-bold', false)
            // Bold styling must survive snapshot/poll class rewrites:
            // it is driven by data-unread-count in CSS, and a stale
            // cached bootstrap snapshot may not downgrade unread.
            ->assertSee('.chat-list-item[data-unread-count]:not([data-unread-count="0"]) [data-chat-name]', false)
            ->assertSee('font-weight: 800', false)
            ->assertSee('staleSnapshot', false);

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

    public function test_opening_room_data_and_poll_return_latest_worker_message(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => 'Pesan test badge'])
            ->assertStatus(201);

        // The sync the room runs when opened from the list must return
        // the newest message, so it renders without a reload.
        $this->actingAs($pakRiza)
            ->getJson("/chat/{$conversation->id}/data")
            ->assertOk()
            ->assertJsonPath('messages.0.body', 'Pesan test badge');
        $this->assertSame(0, $this->unreadFor($pakRiza, $conversation));

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => 'Pesan kedua'])
            ->assertStatus(201);

        // Polling from a stale feed position returns the missing message.
        $this->actingAs($pakRiza)
            ->getJson("/chat/{$conversation->id}/poll?after_id=0&visible=1")
            ->assertOk()
            ->assertJsonPath('messages.1.body', 'Pesan kedua');
    }

    public function test_private_unread_survives_room_prefetch_and_poll_list_reports_count(): void
    {
        [$pakRiza, $anto, $worker, $conversation, $token] = $this->makeUsersAndWorker();

        foreach (['Private satu', 'Private dua'] as $body) {
            $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson("/api/worker/conversations/{$conversation->id}/messages", ['body' => $body])
                ->assertStatus(201);
        }
        $this->assertSame(2, $this->unreadFor($pakRiza, $conversation));

        // Background prefetch of the room page (hover/touch/SPA idle)
        // must not mark the private chat read before it is opened.
        $this->actingAs($pakRiza)
            ->withHeader('X-Flowera-Prefetch', '1')
            ->get("/chat/{$conversation->id}")
            ->assertOk();
        $this->assertSame(2, $this->unreadFor($pakRiza, $conversation));

        $this->actingAs($pakRiza)
            ->get("/chat/{$conversation->id}?peek=1")
            ->assertOk();
        $this->assertSame(2, $this->unreadFor($pakRiza, $conversation));

        // Poll-list (realtime fallback / new private item creation)
        // reports the exact count plus private flag for the badge.
        $this->actingAs($pakRiza)
            ->getJson('/chat/poll-list')
            ->assertOk()
            ->assertJsonPath('conversations.0.id', $conversation->id)
            ->assertJsonPath('conversations.0.unread_count', 2)
            ->assertJsonPath('conversations.0.is_group', false);
        $this->assertSame(2, $this->unreadFor($pakRiza, $conversation));

        // List page shows bold + numeric badge for the private chat,
        // and the JS wiring that keeps it realtime is present.
        $this->actingAs($pakRiza)
            ->get('/chat')
            ->assertOk()
            ->assertSee('data-unread-count="2"', false)
            ->assertSee('data-unread-badge', false)
            ->assertSee('createChatListItem', false)
            ->assertSee('floweraRefreshChatList', false)
            ->assertSee('__floweraSeenUnreadAlbums', false)
            ->assertSee('X-Flowera-Prefetch', false);
        $this->assertSame(2, $this->unreadFor($pakRiza, $conversation));

        // Only really opening the room clears it.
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
