<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChatListEmptySendTest extends TestCase
{
    use RefreshDatabase;

    private function makePrivateChat(): array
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
        $conversation = Conversation::create([
            'type' => 'private',
            'created_by' => $pakRiza->id,
            'last_message_at' => now(),
        ]);
        $conversation->participants()->attach($pakRiza->id, ['role' => 'admin', 'joined_at' => now()]);
        $conversation->participants()->attach($anto->id, ['role' => 'member', 'joined_at' => now()]);
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $anto->id,
            'body' => 'Halo Pak Riza',
        ]);

        return [$pakRiza, $anto, $conversation];
    }

    public function test_empty_archive_filter_falls_back_to_all_chats(): void
    {
        [$pakRiza, $anto, $conversation] = $this->makePrivateChat();

        // Stale ?filter=archived with nothing archived must not show
        // an empty list that blocks opening/sending messages.
        $this->actingAs($pakRiza)
            ->get('/chat?filter=archived')
            ->assertOk()
            ->assertSee('data-chat-filter="all"', false)
            ->assertSee('id="chat-list-items"', false)
            ->assertSee('data-conv-id="' . $conversation->id . '"', false)
            ->assertDontSee('Tidak ada obrolan ditemukan.')
            ->assertDontSee('Kembali dari Arsip');

        // Invalid filters also fall back to all chats.
        $this->actingAs($pakRiza)
            ->get('/chat?filter=ngawur')
            ->assertOk()
            ->assertSee('data-conv-id="' . $conversation->id . '"', false);
    }

    public function test_poll_list_respects_filter_and_repopulates_empty_list(): void
    {
        [$pakRiza, $anto, $conversation] = $this->makePrivateChat();

        $this->actingAs($pakRiza)
            ->getJson('/chat/poll-list?filter=all')
            ->assertOk()
            ->assertJsonPath('conversations.0.id', $conversation->id);

        $this->actingAs($pakRiza)
            ->getJson('/chat/poll-list?filter=archived')
            ->assertOk()
            ->assertJsonCount(0, 'conversations');

        // JS wiring: empty list heals itself via poll-list into the
        // list container without a manual reload.
        $this->actingAs($pakRiza)
            ->get('/chat')
            ->assertOk()
            ->assertSee('chat-list-items', false)
            ->assertSee('data-empty-chat-list', false)
            ->assertSee('bulkCreate', false);
    }

    public function test_web_send_text_message_and_validation_error(): void
    {
        [$pakRiza, $anto, $conversation] = $this->makePrivateChat();

        $this->actingAs($pakRiza)
            ->postJson("/chat/{$conversation->id}/messages", [
                'body' => 'Tes kirim dari web',
                'client_message_id' => 'web-test-1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message.body', 'Tes kirim dari web');

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_id' => $pakRiza->id,
            'body' => 'Tes kirim dari web',
        ]);

        // Empty send is rejected with a clear error, not silently.
        $this->actingAs($pakRiza)
            ->postJson("/chat/{$conversation->id}/messages", ['body' => ''])
            ->assertStatus(422);

        // Composer error surface + send-lock release wiring present.
        $this->actingAs($pakRiza)
            ->get("/chat/{$conversation->id}")
            ->assertOk()
            ->assertSee('id="send-error"', false)
            ->assertSee('isSendingMessage = false', false);
    }
}
