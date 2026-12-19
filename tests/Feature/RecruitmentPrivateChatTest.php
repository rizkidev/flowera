<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RecruitmentPrivateChatTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $name, string $email, string $role = 'staff'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
            'status' => 'aktif',
        ]);
    }

    private function privateBetween(int $a, int $b): ?Conversation
    {
        return Conversation::where('type', 'private')
            ->where('private_pair_key', Conversation::privatePairKey($a, $b))
            ->first();
    }

    public function test_recruiting_worker_creates_private_chats_with_founder_and_other_workers(): void
    {
        $founder = $this->makeUser('Moch Riza Rizkianto', 'riza@flowera.id', 'founder');
        $founder2 = $this->makeUser('Ade Heaven N', 'ade@flowera.id', 'founder');
        $group = Conversation::create([
            'type' => 'group',
            'name' => 'RIZKI DEV CORPORATION',
            'created_by' => $founder->id,
            'last_message_at' => now(),
        ]);
        $group->participants()->attach($founder->id, ['role' => 'admin', 'joined_at' => now()]);

        // Existing approved worker (coordinator Anto).
        $antoUser = $this->makeUser('Anto General Manager', 'anto@flowera.id', 'co_admin');
        MuseWorker::create([
            'name' => 'Anto General Manager',
            'role' => 'General Manager',
            'flowera_user_id' => $antoUser->id,
            'account_label' => 'akun utama',
            'report_token_hash' => hash('sha256', 'anto-token'),
            'status' => 'approved',
        ]);

        // Recruit Billy through the web Generate Prompt flow.
        $response = $this->actingAs($founder)->post('/admin/muse-workers/pairing', [
            'name' => 'Billy Staf Digmed',
            'role' => 'Digital Media Staff',
            'conversation_ids' => [$group->id],
        ]);
        $response->assertOk();

        $billy = MuseWorker::where('name', 'Billy Staf Digmed')->firstOrFail();

        // Private chat with the founder exists without any manual step,
        // even though the founder is not a Muse worker.
        $founderChat = $this->privateBetween($founder->id, $billy->flowera_user_id);
        $this->assertNotNull($founderChat, 'private Billy-Pak Riza harus dibuat saat rekrutmen');
        $this->assertNotNull($founderChat->last_message_at);

        // Private chat with the second founder exists too, registered
        // as a task just like Pak Riza's.
        $founder2Chat = $this->privateBetween($founder2->id, $billy->flowera_user_id);
        $this->assertNotNull($founder2Chat, 'private Billy-Ade Heaven N harus dibuat saat rekrutmen');
        $this->assertNotNull($founder2Chat->last_message_at);

        // Private chat with the other worker exists too.
        $antoChat = $this->privateBetween($antoUser->id, $billy->flowera_user_id);
        $this->assertNotNull($antoChat);

        // Both are registered task conversations for Billy.
        $taskIds = $billy->allConversations()->pluck('conversations.id')->all();
        $this->assertContains($founderChat->id, $taskIds);
        $this->assertContains($founder2Chat->id, $taskIds);
        $this->assertContains($antoChat->id, $taskIds);

        // The empty founder chat appears in the founder's chat list.
        $this->actingAs($founder)->get('/chat')
            ->assertOk()
            ->assertSee('Billy Staf Digmed');

        // Prompt names both founders and the equal-obedience rule.
        $promptText = html_entity_decode($response->getContent());
        $this->assertStringContainsString('Ade Heaven N', $promptText);
        $this->assertStringContainsString('both founders', $promptText);
        $this->assertStringContainsString('sender_is_founder', $promptText);

        // Prompt tells the listener to keep refreshing the task list.
        $this->assertStringContainsString(
            'Never freeze the conversation list',
            html_entity_decode($response->getContent())
        );

        // Re-recruiting (regenerate) reuses the same chats, no duplicates.
        $this->actingAs($founder)
            ->post("/admin/muse-workers/{$billy->id}/regenerate-token")
            ->assertOk();
        $this->assertSame(
            1,
            Conversation::where('type', 'private')
                ->where('private_pair_key', Conversation::privatePairKey($founder->id, $billy->flowera_user_id))
                ->count()
        );
        $this->assertSame(
            1,
            Conversation::where('type', 'private')
                ->where('private_pair_key', Conversation::privatePairKey($antoUser->id, $billy->flowera_user_id))
                ->count()
        );
    }
}
