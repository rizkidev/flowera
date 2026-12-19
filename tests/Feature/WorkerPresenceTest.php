<?php

namespace Tests\Feature;

use App\Events\UserPresenceChanged;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WorkerPresenceTest extends TestCase
{
    use RefreshDatabase;

    private function createWorker(?\DateTimeInterface $workerSeen = null, ?\DateTimeInterface $userSeen = null): array
    {
        $user = User::create([
            'name' => 'Billy Staf Digmed',
            'email' => 'billy@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'staff',
            'status' => 'aktif',
            'is_online' => false,
            'last_seen_at' => $userSeen,
        ]);
        $token = 'test-presence-token';
        $worker = MuseWorker::create([
            'name' => 'Billy Staf Digmed',
            'role' => 'Digital Media Staff',
            'flowera_user_id' => $user->id,
            'account_label' => 'akun utama',
            'report_token_hash' => hash('sha256', $token),
            'status' => 'approved',
            'last_seen_at' => $workerSeen,
        ]);

        return [$user, $worker, $token];
    }

    public function test_worker_api_request_touches_user_and_worker_presence(): void
    {
        Event::fake([UserPresenceChanged::class]);
        [$user, $worker, $token] = $this->createWorker(now()->subHour(), null);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/worker/conversations')
            ->assertStatus(200);

        $freshUser = $user->fresh();
        $freshWorker = $worker->fresh();
        $this->assertNotNull($freshUser->getRawOriginal('last_seen_at'));
        $this->assertTrue($freshUser->is_online);
        $this->assertTrue($freshWorker->is_online);
        $this->assertTrue($freshWorker->last_seen_at->gte(now()->subMinute()));
        Event::assertDispatched(UserPresenceChanged::class);
    }

    public function test_heartbeat_keeps_worker_online_and_rejects_bad_token(): void
    {
        Event::fake([UserPresenceChanged::class]);
        [$user, $worker, $token] = $this->createWorker(now()->subHour(), now()->subHour());

        $this->postJson('/api/worker/heartbeat')->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->postJson('/api/worker/heartbeat')->assertStatus(401);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/heartbeat')
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'is_online' => true, 'user_id' => $user->id]);

        $this->assertTrue($user->fresh()->is_online);
        $this->assertTrue($worker->fresh()->is_online);
    }

    public function test_recent_worker_activity_shows_user_online_even_without_web_session(): void
    {
        // Live case: Billy worker last_seen fresh, user last_seen null.
        [$user, $worker] = $this->createWorker(now()->subSeconds(30), null);

        $this->assertTrue($user->fresh()->is_online);
        $this->assertTrue($worker->fresh()->is_online);
        $this->assertNotNull($user->fresh()->last_seen_at);
    }

    public function test_stale_last_seen_shows_offline_despite_stored_flag(): void
    {
        [$user, $worker] = $this->createWorker(now()->subMinutes(10), now()->subMinutes(10));
        $user->forceFill(['is_online' => true])->saveQuietly();

        $this->assertFalse($user->fresh()->is_online);
        $this->assertFalse($worker->fresh()->is_online);
    }
}
