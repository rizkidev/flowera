<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\MuseAppPairing;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MuseAppPairingTest extends TestCase
{
    use RefreshDatabase;

    private User $anto;
    private Conversation $group;

    protected function setUp(): void
    {
        parent::setUp();

        // Recreate the production id layout the pairing targets:
        // Anto user 8, Alan 15, Billy 18, group conversation 26.
        $names = [
            8 => ['Anto General Manager', 'co_admin'],
            15 => ['Alan SPV Digmed', 'staff'],
            18 => ['Billy Staf Digmed', 'staff'],
        ];
        for ($id = 1; $id <= 18; $id++) {
            [$name, $role] = $names[$id] ?? ["Pengguna {$id}", 'staff'];
            User::create([
                'name' => $name,
                'email' => "user{$id}@flowera.id",
                'password' => Hash::make('password'),
                'role' => $role,
                'status' => 'aktif',
            ]);
        }
        $this->anto = User::findOrFail(8);
        foreach ([8 => 'anto-token', 15 => 'alan-token', 18 => 'billy-token'] as $userId => $token) {
            $user = User::findOrFail($userId);
            MuseWorker::create([
                'name' => $user->name,
                'role' => 'Pekerja Muse',
                'flowera_user_id' => $userId,
                'account_label' => 'akun utama',
                'report_token_hash' => hash('sha256', $token),
                'status' => 'approved',
            ]);
        }

        for ($id = 1; $id <= 25; $id++) {
            Conversation::create([
                'type' => 'private',
                'created_by' => $this->anto->id,
                'last_message_at' => now(),
            ]);
        }
        $this->group = Conversation::create([
            'type' => 'group',
            'name' => 'RIZKI DEV CORPORATION',
            'created_by' => $this->anto->id,
            'last_message_at' => now(),
        ]);
        $this->group->participants()->attach([8, 15, 18], ['role' => 'member', 'joined_at' => now()]);
    }

    private function startPairing(): array
    {
        $response = $this->postJson('/api/muse-app/pairings/start', [
            'device_name' => 'PC Pak Riza',
        ]);
        $response->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('poll_interval', 3);
        $this->assertMatchesRegularExpression('/^RP-[A-Z0-9]{6}$/', $response->json('code'));
        $this->assertSame(64, strlen($response->json('device_secret')));

        // Only hashes are stored.
        $pairing = MuseAppPairing::latest('id')->firstOrFail();
        $this->assertSame(hash('sha256', $response->json('code')), $pairing->code_hash);
        $this->assertSame(hash('sha256', $response->json('device_secret')), $pairing->device_secret_hash);

        return [$response->json('code'), $response->json('device_secret')];
    }

    private function approve(string $code, string $token = 'anto-token')
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/admin/muse-app-pairings/approve', ['code' => $code]);
    }

    public function test_full_pairing_flow_claims_token_once(): void
    {
        [$code, $secret] = $this->startPairing();

        $this->postJson('/api/muse-app/pairings/poll', [
            'code' => $code, 'device_secret' => $secret,
        ])->assertOk()->assertJsonPath('status', 'pending');

        $approve = $this->approve(strtolower($code));
        $approve->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('group_conversation_id', 26)
            ->assertJsonPath('missing_targets', []);
        $this->assertCount(3, $approve->json('private_conversation_ids'));

        $appUser = User::where('email', 'openai-app@rizkipanel.com')->firstOrFail();
        $this->assertSame('OpenAI App Pak Riza', $appUser->name);
        $this->assertSame('staff', $appUser->role);
        $this->assertFalse($appUser->isAdmin());

        $worker = MuseWorker::where('flowera_user_id', $appUser->id)->firstOrFail();
        $this->assertSame('approved', $worker->status);
        $taskIds = $worker->conversations()->pluck('conversations.id')->all();
        $this->assertContains(26, $taskIds);
        foreach ($approve->json('private_conversation_ids') as $conversationId) {
            $this->assertContains($conversationId, $taskIds);
        }
        $this->assertTrue($this->group->participants()
            ->where('users.id', $appUser->id)->exists());

        // Anto/Alan/Billy tokens untouched.
        $this->assertSame(hash('sha256', 'anto-token'),
            MuseWorker::where('flowera_user_id', 8)->value('report_token_hash'));

        $claim = $this->postJson('/api/muse-app/pairings/poll', [
            'code' => $code, 'device_secret' => $secret,
        ]);
        $claim->assertOk()->assertJsonPath('status', 'claimed');
        $token = $claim->json('token');
        $this->assertSame(hash('sha256', $token), $worker->fresh()->report_token_hash);
        $this->assertStringNotContainsString($token, $approve->getContent());

        // Claimed exactly once; ciphertext wiped.
        $this->postJson('/api/muse-app/pairings/poll', [
            'code' => $code, 'device_secret' => $secret,
        ])->assertStatus(410)->assertJsonPath('status', 'claimed');
        $pairing = MuseAppPairing::firstOrFail();
        $this->assertSame('claimed', $pairing->status);
        $this->assertNull($pairing->encrypted_token);
        $this->assertNotNull($pairing->claimed_at);

        // Audit log carries neither code nor token nor secret.
        foreach (ActivityLog::all() as $log) {
            $this->assertStringNotContainsString($code, $log->action . $log->meta);
            $this->assertStringNotContainsString($token, $log->action . $log->meta);
            $this->assertStringNotContainsString($secret, $log->action . $log->meta);
        }
    }

    public function test_wrong_secret_and_unknown_code_look_the_same(): void
    {
        [$code] = $this->startPairing();

        $this->postJson('/api/muse-app/pairings/poll', [
            'code' => $code, 'device_secret' => str_repeat('a', 64),
        ])->assertStatus(404)->assertJsonPath('status', 'invalid');
        $this->assertSame(1, MuseAppPairing::firstOrFail()->attempts);

        $this->postJson('/api/muse-app/pairings/poll', [
            'code' => 'RP-ZZZZZZ', 'device_secret' => str_repeat('a', 64),
        ])->assertStatus(404)->assertJsonPath('status', 'invalid');
    }

    public function test_expired_pairing_cannot_be_approved_or_claimed(): void
    {
        [$code, $secret] = $this->startPairing();
        $this->travel(11)->minutes();

        $this->approve($code)->assertStatus(410)
            ->assertJsonPath('status', 'expired');
        $this->postJson('/api/muse-app/pairings/poll', [
            'code' => $code, 'device_secret' => $secret,
        ])->assertStatus(410)->assertJsonPath('status', 'expired');
        $this->assertDatabaseMissing('users', ['email' => 'openai-app@rizkipanel.com']);
    }

    public function test_only_co_admin_worker_can_approve(): void
    {
        [$code] = $this->startPairing();

        $this->postJson('/api/worker/admin/muse-app-pairings/approve', ['code' => $code])
            ->assertStatus(401);
        $this->approve($code, 'alan-token')->assertStatus(403);
        $this->assertSame('pending', MuseAppPairing::firstOrFail()->status);
    }

    public function test_admin_email_conflict_fails_without_demoting(): void
    {
        User::create([
            'name' => 'Admin Lain',
            'email' => 'openai-app@rizkipanel.com',
            'password' => Hash::make('password'),
            'role' => 'super_admin',
            'status' => 'aktif',
        ]);
        [$code] = $this->startPairing();

        $this->approve($code)->assertStatus(409)
            ->assertJsonPath('status', 'admin_conflict');
        $this->assertSame('super_admin',
            User::where('email', 'openai-app@rizkipanel.com')->value('role'));
        $this->assertSame('pending', MuseAppPairing::firstOrFail()->status);
    }

    public function test_revoke_pairing_and_worker_then_reapprove_rotates(): void
    {
        [$code, $secret] = $this->startPairing();
        $this->withHeader('Authorization', 'Bearer anto-token')
            ->postJson('/api/worker/admin/muse-app-pairings/revoke', ['code' => $code])
            ->assertOk()->assertJsonPath('pairing_status', 'revoked');
        $this->postJson('/api/muse-app/pairings/poll', [
            'code' => $code, 'device_secret' => $secret,
        ])->assertStatus(410)->assertJsonPath('status', 'revoked');

        // Pair for real, claim, then revoke the worker: token dies.
        [$code2, $secret2] = $this->startPairing();
        $this->approve($code2)->assertOk();
        $token = $this->postJson('/api/muse-app/pairings/poll', [
            'code' => $code2, 'device_secret' => $secret2,
        ])->assertOk()->json('token');

        $this->withHeader('Authorization', 'Bearer anto-token')
            ->postJson('/api/worker/admin/muse-app-pairings/revoke', [
                'revoke_worker' => true, 'confirm' => true,
            ])->assertOk()->assertJsonPath('worker_revoked', true);
        $worker = MuseWorker::where('name', 'OpenAI App Pak Riza')->firstOrFail();
        $this->assertSame('disabled', $worker->status);
        $this->assertNull($worker->report_token_hash);

        // A fresh approval re-enables the same worker with a new token.
        [$code3, $secret3] = $this->startPairing();
        $this->approve($code3)->assertOk();
        $newToken = $this->postJson('/api/muse-app/pairings/poll', [
            'code' => $code3, 'device_secret' => $secret3,
        ])->assertOk()->json('token');
        $this->assertNotSame($token, $newToken);
        $this->assertSame('approved', $worker->fresh()->status);
        $this->assertSame(1, User::where('email', 'openai-app@rizkipanel.com')->count());
    }
}
