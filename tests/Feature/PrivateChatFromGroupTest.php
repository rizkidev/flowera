<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PrivateChatFromGroupTest extends TestCase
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
            'job_title' => 'General Manager', 'division' => 'IT',
        ]);

        $worker = MuseWorker::create([
            'name' => 'Anto General Manager', 'role' => 'Engineering & IT',
            'flowera_user_id' => $anto->id, 'account_label' => 'akun utama',
            'report_token_hash' => hash('sha256', 'test-private-token'),
            'status' => 'approved',
        ]);

        $group = Conversation::create([
            'type' => 'group', 'name' => 'Grup AI', 'created_by' => $pakRiza->id,
        ]);
        foreach ([$pakRiza, $anto] as $member) {
            $group->participants()->attach($member->id, [
                'role' => $member->id === $pakRiza->id ? 'admin' : 'member',
                'unread_count' => 0, 'joined_at' => now(),
            ]);
        }
        $worker->conversations()->attach($group->id);

        return [$pakRiza, $anto, $worker, $group];
    }

    public function test_clicking_member_name_creates_private_chat_and_registers_worker(): void
    {
        [$pakRiza, $anto, $worker] = $this->makeGroup();

        $response = $this->actingAs($pakRiza)
            ->postJson('/chat/start-private', ['user_id' => $anto->id])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('created', true);

        $privateId = $response->json('conversation_id');
        $this->assertNotNull($privateId);
        $this->assertDatabaseHas('conversations', ['id' => $privateId, 'type' => 'private']);
        // Auto-registered as the worker's task so Anto can reply at once.
        $this->assertTrue(
            $worker->allConversations()->where('conversations.id', $privateId)->exists()
        );
    }

    public function test_clicking_member_name_again_reuses_private_chat_without_duplicate(): void
    {
        [$pakRiza, $anto] = $this->makeGroup();

        $first = $this->actingAs($pakRiza)
            ->postJson('/chat/start-private', ['user_id' => $anto->id])
            ->assertCreated()
            ->json('conversation_id');

        $this->actingAs($pakRiza)
            ->postJson('/chat/start-private', ['user_id' => $anto->id])
            ->assertOk()
            ->assertJsonPath('created', false)
            ->assertJsonPath('conversation_id', $first);

        $this->assertSame(1, Conversation::where('type', 'private')->count());
    }

    public function test_clicking_own_name_does_nothing(): void
    {
        [$pakRiza] = $this->makeGroup();

        $this->actingAs($pakRiza)
            ->postJson('/chat/start-private', ['user_id' => $pakRiza->id])
            ->assertUnprocessable();

        $this->assertSame(0, Conversation::where('type', 'private')->count());
    }

    public function test_group_page_renders_name_private_and_avatar_info_hooks(): void
    {
        [$pakRiza, $anto, $worker, $group] = $this->makeGroup();

        $this->actingAs($pakRiza)
            ->get("/chat/{$group->id}")
            ->assertOk()
            ->assertSee('openPrivateChat', false)
            ->assertSee('openUserInfo', false)
            ->assertSee('user-info-modal', false);

        $this->actingAs($pakRiza)
            ->get("/groups/{$group->id}")
            ->assertOk()
            ->assertSee('data-private-user-id="'.$anto->id.'"', false)
            ->assertSee('data-user-info', false)
            ->assertSee('user-info-modal', false);
    }
}
