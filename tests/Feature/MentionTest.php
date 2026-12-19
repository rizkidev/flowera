<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MentionTest extends TestCase
{
    use RefreshDatabase;

    private function makeGroup(): array
    {
        $pakRiza = User::create([
            'name' => 'Pak Riza', 'email' => 'riza@flowera.id',
            'password' => Hash::make('password'), 'role' => 'founder', 'status' => 'aktif',
        ]);
        $anto = User::create([
            'name' => 'Anto General Manager', 'email' => 'anto@flowera.id',
            'password' => Hash::make('password'), 'role' => 'co_admin', 'status' => 'aktif',
        ]);
        $alan = User::create([
            'name' => 'Alan Content Creator', 'email' => 'alan@flowera.id',
            'password' => Hash::make('password'), 'role' => 'staff', 'status' => 'aktif',
        ]);
        $outsider = User::create([
            'name' => 'Orang Luar', 'email' => 'luar@flowera.id',
            'password' => Hash::make('password'), 'role' => 'staff', 'status' => 'aktif',
        ]);

        $worker = MuseWorker::create([
            'name' => 'Anto General Manager', 'role' => 'Engineering & IT',
            'flowera_user_id' => $anto->id, 'account_label' => 'akun utama',
            'report_token_hash' => hash('sha256', 'test-mention-token'),
            'status' => 'approved',
        ]);

        $group = Conversation::create([
            'type' => 'group', 'name' => 'Grup AI', 'created_by' => $pakRiza->id,
        ]);
        foreach ([$pakRiza, $anto, $alan] as $member) {
            $group->participants()->attach($member->id, [
                'role' => $member->id === $pakRiza->id ? 'admin' : 'member',
                'unread_count' => 0, 'joined_at' => now(),
            ]);
        }
        $worker->conversations()->attach($group->id);

        return [$pakRiza, $anto, $alan, $outsider, $worker, $group];
    }

    private function mentionCount(User $user, Conversation $group): int
    {
        return (int) ConversationParticipant::where('conversation_id', $group->id)
            ->where('user_id', $user->id)->value('mention_unread_count');
    }

    public function test_web_mention_recorded_and_badge_clears_on_read(): void
    {
        [$pakRiza, $anto, $alan, $outsider, $worker, $group] = $this->makeGroup();

        $this->actingAs($pakRiza)
            ->postJson("/chat/{$group->id}/messages", [
                'body' => '@Anto General Manager tolong cek ini',
                'mentioned_user_ids' => [$anto->id, $outsider->id],
            ])
            ->assertOk()
            ->assertJsonPath('message.mentioned_user_ids', [$anto->id])
            ->assertJsonPath('message.mention_all', false);

        $message = Message::firstOrFail();
        $this->assertDatabaseHas('message_mentions', [
            'message_id' => $message->id, 'user_id' => $anto->id,
        ]);
        // Non-participant id from the client is ignored.
        $this->assertDatabaseMissing('message_mentions', [
            'message_id' => $message->id, 'user_id' => $outsider->id,
        ]);
        $this->assertSame(1, $this->mentionCount($anto, $group));
        $this->assertSame(0, $this->mentionCount($alan, $group));

        // Chat list payload carries the mention badge count.
        $this->actingAs($anto)->getJson('/chat/poll-list')
            ->assertOk()
            ->assertJsonPath('conversations.0.mention_unread_count', 1);

        // Server-rendered list shows "@" badge, never raw Blade syntax.
        $this->actingAs($anto)->get('/chat')
            ->assertOk()
            ->assertSee('data-mention-badge', false)
            ->assertDontSee('{{ $mentionUnread', false);

        // Opening/reading the room clears it.
        $this->actingAs($anto)->postJson("/chat/{$group->id}/read")->assertOk();
        $this->assertSame(0, $this->mentionCount($anto, $group));
    }

    public function test_mention_all_records_every_other_participant(): void
    {
        [$pakRiza, $anto, $alan, $outsider, $worker, $group] = $this->makeGroup();

        $this->actingAs($pakRiza)
            ->postJson("/chat/{$group->id}/messages", ['body' => '@all rapat jam 9'])
            ->assertOk()
            ->assertJsonPath('message.mention_all', true);

        $message = Message::firstOrFail();
        $this->assertTrue((bool) $message->mention_all);
        $tagged = DB::table('message_mentions')->where('message_id', $message->id)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame([$anto->id, $alan->id], $tagged);
        $this->assertSame(1, $this->mentionCount($anto, $group));
        $this->assertSame(1, $this->mentionCount($alan, $group));
        $this->assertSame(0, $this->mentionCount($pakRiza, $group));
    }

    public function test_worker_api_parses_text_mention_and_payload_carries_it(): void
    {
        [$pakRiza, $anto, $alan, $outsider, $worker, $group] = $this->makeGroup();

        // No explicit ids: server parses @Alan Content Creator.
        $this->withHeader('Authorization', 'Bearer test-mention-token')
            ->postJson("/api/worker/conversations/{$group->id}/messages", [
                'body' => '@Alan Content Creator buatkan konten ya',
            ])
            ->assertStatus(201)
            ->assertJsonPath('mentioned_user_ids', [$alan->id]);

        // Worker read payload exposes mentions for listener filtering.
        $this->withHeader('Authorization', 'Bearer test-mention-token')
            ->getJson("/api/worker/conversations/{$group->id}/messages?after_id=0")
            ->assertOk()
            ->assertJsonPath('messages.0.mentioned_user_ids', [$alan->id])
            ->assertJsonPath('messages.0.mention_all', false)
            ->assertJsonPath('messages.0.mentions.0.name', 'Alan Content Creator');
    }

    public function test_group_quote_reply_tags_original_sender_only(): void
    {
        [$pakRiza, $anto, $alan, $outsider, $worker, $group] = $this->makeGroup();
        $original = Message::create([
            'conversation_id' => $group->id, 'sender_id' => $alan->id,
            'body' => 'draft video selesai',
        ]);

        // Pak Riza quote-replies Alan without writing @Alan: Alan is
        // the tagged worker, Anto is not.
        $this->actingAs($pakRiza)
            ->postJson("/chat/{$group->id}/messages", [
                'body' => 'revisi bagian akhir ya',
                'reply_to_id' => $original->id,
            ])
            ->assertOk()
            ->assertJsonPath('message.mentioned_user_ids', [$alan->id])
            ->assertJsonPath('message.reply_to_sender_id', $alan->id)
            ->assertJsonPath('message.reply_to.sender_id', $alan->id)
            ->assertJsonPath('message.reply_targets_me', false);

        $reply = Message::where('reply_to_id', $original->id)->firstOrFail();
        $this->assertDatabaseHas('message_mentions', [
            'message_id' => $reply->id, 'user_id' => $alan->id,
        ]);
        $this->assertDatabaseMissing('message_mentions', [
            'message_id' => $reply->id, 'user_id' => $anto->id,
        ]);
        $this->assertSame(1, $this->mentionCount($alan, $group));
        $this->assertSame(0, $this->mentionCount($anto, $group));

        // Anto's worker payload says clearly: not for me.
        $this->withHeader('Authorization', 'Bearer test-mention-token')
            ->getJson("/api/worker/conversations/{$group->id}/messages?after_id={$original->id}")
            ->assertOk()
            ->assertJsonPath('messages.0.mentioned_user_ids', [$alan->id])
            ->assertJsonPath('messages.0.mentions_me', false)
            ->assertJsonPath('messages.0.reply_to_sender_id', $alan->id)
            ->assertJsonPath('messages.0.reply_targets_me', false);
    }

    public function test_private_chat_mentions_are_not_recorded(): void
    {
        [$pakRiza, $anto] = $this->makeGroup();
        $private = Conversation::create(['type' => 'private', 'created_by' => $pakRiza->id]);
        $private->participants()->attach($pakRiza->id, ['role' => 'member', 'joined_at' => now()]);
        $private->participants()->attach($anto->id, ['role' => 'member', 'joined_at' => now()]);

        $this->actingAs($pakRiza)
            ->postJson("/chat/{$private->id}/messages", [
                'body' => '@Anto General Manager halo',
                'mentioned_user_ids' => [$anto->id],
            ])
            ->assertOk()
            ->assertJsonPath('message.mentioned_user_ids', []);

        $this->assertSame(0, DB::table('message_mentions')->count());
    }
}
