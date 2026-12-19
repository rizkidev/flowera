<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkerDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;
    private User $antoUser;
    private MuseWorker $anto;
    private User $billyUser;
    private MuseWorker $billy;
    private Conversation $group;
    private Conversation $private;

    protected function setUp(): void
    {
        parent::setUp();

        $this->founder = $this->makeUser('Pak Riza', 'riza@flowera.id', 'founder');
        $this->antoUser = $this->makeUser('Anto General Manager', 'anto@flowera.id', 'co_admin');
        $this->anto = $this->makeWorker($this->antoUser, 'anto-token');

        $this->billyUser = $this->makeUser('Billy Staf Digmed', 'billy@flowera.id');
        $this->billyUser->update(['status' => 'suspended']);
        $this->billy = $this->makeWorker($this->billyUser, 'billy-token');
        $this->billy->update(['status' => 'disabled']);

        $this->group = Conversation::create([
            'type' => 'group',
            'name' => 'RIZKI DEV CORPORATION',
            'created_by' => $this->billyUser->id,
            'last_message_at' => now(),
        ]);
        foreach ([$this->founder, $this->antoUser, $this->billyUser] as $member) {
            $this->group->participants()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);
        }

        $this->private = Conversation::create([
            'type' => 'private',
            'created_by' => $this->founder->id,
            'private_pair_key' => Conversation::privatePairKey($this->founder->id, $this->billyUser->id),
            'last_message_at' => now(),
        ]);
        foreach ([$this->founder, $this->billyUser] as $member) {
            $this->private->participants()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);
        }

        Message::create([
            'conversation_id' => $this->group->id,
            'sender_id' => $this->billyUser->id,
            'body' => 'Halo, saya Billy.',
        ]);
        Message::create([
            'conversation_id' => $this->private->id,
            'sender_id' => $this->billyUser->id,
            'body' => 'Halo Pak Riza.',
        ]);

        $this->billy->allConversations()->attach([$this->group->id, $this->private->id]);
        DB::table('muse_worker_private_conversations')->insert([
            'muse_worker_id' => $this->billy->id,
            'target_user_id' => $this->founder->id,
            'conversation_id' => $this->private->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        TokenUsage::create([
            'worker_id' => $this->billy->id,
            'worker_name' => 'Billy Staf Digmed',
            'account_label' => 'akun utama',
            'weekly_used_percent' => 16,
            'reported_at' => now(),
        ]);
    }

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

    private function makeWorker(User $user, string $token): MuseWorker
    {
        return MuseWorker::create([
            'name' => $user->name,
            'role' => 'Staff',
            'flowera_user_id' => $user->id,
            'account_label' => 'akun utama',
            'report_token_hash' => hash('sha256', $token),
            'status' => 'approved',
        ]);
    }

    private function deleteAs(string $token, string $url, array $body = [])
    {
        return $this->withHeaders(['Authorization' => "Bearer {$token}"])
            ->json('DELETE', $url, $body);
    }

    public function test_co_admin_deletes_worker_and_user_permanently(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put("avatars/animations/{$this->billyUser->id}/idle-test.webp", 'x');
        $this->billyUser->update([
            'avatar_path' => "avatars/animations/{$this->billyUser->id}/idle-test.webp",
            'avatar_animations' => ['idle' => "avatars/animations/{$this->billyUser->id}/idle-test.webp"],
        ]);

        $this->deleteAs('anto-token', "/api/worker/admin/workers/{$this->billy->id}", ['confirm' => true])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deleted.user_id', $this->billyUser->id)
            ->assertJsonPath('deleted.private_conversations_deleted', 1)
            ->assertJsonPath('deleted.group_messages_preserved', 1)
            ->assertJsonPath('deleted.token_usages_deleted', 1);

        $this->assertDatabaseMissing('users', ['id' => $this->billyUser->id]);
        $this->assertDatabaseMissing('muse_workers', ['id' => $this->billy->id]);
        $this->assertDatabaseMissing('conversations', ['id' => $this->private->id]);
        $this->assertDatabaseMissing('conversation_participants', ['user_id' => $this->billyUser->id]);
        $this->assertDatabaseMissing('muse_worker_conversations', ['muse_worker_id' => $this->billy->id]);
        $this->assertDatabaseMissing('muse_worker_private_conversations', ['muse_worker_id' => $this->billy->id]);
        $this->assertDatabaseMissing('token_usages', ['worker_id' => $this->billy->id]);
        Storage::disk('public')->assertMissing("avatars/animations/{$this->billyUser->id}/idle-test.webp");

        // Group survives, ownership moved to Anto, Billy's group
        // message stays under the tombstone sender.
        $this->group->refresh();
        $this->assertSame($this->antoUser->id, $this->group->created_by);
        $groupMessage = Message::where('conversation_id', $this->group->id)->firstOrFail();
        $this->assertSame('Pengguna Terhapus', $groupMessage->sender->name);
        // users.division is NOT NULL in production; the tombstone
        // must be created with non-null division/job_title.
        $this->assertSame('Umum', $groupMessage->sender->division);
        $this->assertSame('Pengguna Terhapus', $groupMessage->sender->job_title);

        // The name is free to recruit again.
        $this->assertNull(User::where('name', 'Billy Staf Digmed')->first());
        $this->assertNull(MuseWorker::where('name', 'Billy Staf Digmed')->first());
    }

    public function test_delete_without_confirm_is_rejected(): void
    {
        $this->deleteAs('anto-token', "/api/worker/admin/workers/{$this->billy->id}")
            ->assertStatus(422);
        $this->deleteAs('anto-token', "/api/worker/admin/users/{$this->billyUser->id}", ['confirm' => false])
            ->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $this->billyUser->id]);
        $this->assertDatabaseHas('muse_workers', ['id' => $this->billy->id]);
    }

    public function test_staff_worker_cannot_delete(): void
    {
        $staffUser = $this->makeUser('Staff Biasa', 'staff@flowera.id');
        $this->makeWorker($staffUser, 'staff-token');

        $this->deleteAs('staff-token', "/api/worker/admin/workers/{$this->billy->id}", ['confirm' => true])
            ->assertStatus(403);

        $this->assertDatabaseHas('users', ['id' => $this->billyUser->id]);
    }

    public function test_cannot_delete_self_or_founder(): void
    {
        $this->deleteAs('anto-token', "/api/worker/admin/workers/{$this->anto->id}", ['confirm' => true])
            ->assertStatus(422);
        $this->deleteAs('anto-token', "/api/worker/admin/users/{$this->antoUser->id}", ['confirm' => true])
            ->assertStatus(422);
        $this->deleteAs('anto-token', "/api/worker/admin/users/{$this->founder->id}", ['confirm' => true])
            ->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $this->antoUser->id]);
        $this->assertDatabaseHas('users', ['id' => $this->founder->id]);
    }

    public function test_tombstone_hidden_from_admin_lists_and_counts(): void
    {
        // Deleting Billy creates the tombstone that keeps his group
        // message; the message stays, the tombstone stays hidden.
        $this->deleteAs('anto-token', "/api/worker/admin/workers/{$this->billy->id}", ['confirm' => true])
            ->assertOk();
        $this->assertDatabaseHas('users', ['email' => User::DELETED_USER_EMAIL]);
        $this->assertSame(1, Message::where('conversation_id', $this->group->id)->count());

        // Admin API list and summary counts exclude the tombstone:
        // only founder + Anto remain visible.
        $this->withHeaders(['Authorization' => 'Bearer anto-token'])
            ->getJson('/api/worker/admin/users')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonMissing(['email' => User::DELETED_USER_EMAIL]);
        $this->withHeaders(['Authorization' => 'Bearer anto-token'])
            ->getJson('/api/worker/admin/summary')
            ->assertOk()
            ->assertJsonPath('counts.users', 2)
            ->assertJsonPath('counts.suspended_users', 0);

        // Web Panel Admin Kontrol User: total karyawan excludes the
        // tombstone and it is not listed.
        $this->actingAs($this->founder)
            ->get('/admin/users')
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['total'] === 2 && $stats['suspended'] === 0)
            ->assertDontSee('Pengguna Terhapus')
            ->assertDontSee(User::DELETED_USER_EMAIL);

        // Contacts/pickers use the same visible scope.
        $this->assertSame(2, User::visible()->count());
        $this->assertFalse(User::visible()->where('email', User::DELETED_USER_EMAIL)->exists());
    }

    public function test_user_delete_also_removes_worker(): void
    {
        $this->deleteAs('anto-token', "/api/worker/admin/users/{$this->billyUser->id}?confirm=1")
            ->assertOk()
            ->assertJsonPath('deleted.worker_ids.0', $this->billy->id);

        $this->assertDatabaseMissing('users', ['id' => $this->billyUser->id]);
        $this->assertDatabaseMissing('muse_workers', ['id' => $this->billy->id]);
    }
}
