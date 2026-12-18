<?php

namespace Tests\Feature;

use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WorkerConversationTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkerWithToken(string $rawToken = 'test-worker-token-123'): array
    {
        $admin = User::create([
            'name' => 'Pak Riza',
            'email' => 'riza@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'founder',
            'status' => 'aktif',
        ]);

        $workerUser = User::create([
            'name' => 'Fajar GM',
            'email' => 'fajar@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'staff',
            'status' => 'aktif',
        ]);

        $staffUser = User::create([
            'name' => 'Staff Biasa',
            'email' => 'staff@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'staff',
            'status' => 'aktif',
        ]);

        $worker = MuseWorker::create([
            'name' => 'Fajar GM',
            'role' => 'Engineering & IT',
            'flowera_user_id' => $workerUser->id,
            'account_label' => 'akun utama',
            'report_token_hash' => hash('sha256', $rawToken),
            'status' => 'approved',
        ]);

        return [$admin, $workerUser, $staffUser, $worker, $rawToken];
    }

    public function test_worker_can_create_and_get_conversation_with_admin(): void
    {
        [$admin, $workerUser, $staffUser, $worker, $token] = $this->createWorkerWithToken();

        // 1. First call -> 201 Created
        $res1 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/conversations', ['user_id' => $admin->id]);

        $res1->assertStatus(201)
            ->assertJson([
                'created' => true,
                'worker_id' => $worker->id,
                'user_id' => $admin->id,
            ]);

        $convId = $res1->json('conversation_id');
        $this->assertNotEmpty($convId);

        // 2. Second call with same user_id -> 200 OK, same conversation_id
        $res2 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/conversations', ['user_id' => $admin->id]);

        $res2->assertStatus(200)
            ->assertJson([
                'conversation_id' => $convId,
                'created' => false,
                'worker_id' => $worker->id,
                'user_id' => $admin->id,
            ]);

        // 6. Worker can GET messages and POST reply in that conversation
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/worker/conversations/{$convId}/messages", ['body' => 'Halo Pak Riza'])
            ->assertStatus(201);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/worker/conversations/{$convId}/messages?after_id=0")
            ->assertStatus(200)
            ->assertJsonFragment(['body' => 'Halo Pak Riza']);
    }

    public function test_invalid_token_returns_401(): void
    {
        $this->postJson('/api/worker/conversations', ['user_id' => 1])
            ->assertStatus(401);
    }

    public function test_missing_or_invalid_user_id_returns_422(): void
    {
        [$admin, $workerUser, $staffUser, $worker, $token] = $this->createWorkerWithToken();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/conversations', [])
            ->assertStatus(422);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/conversations', ['user_id' => 99999])
            ->assertStatus(422);
    }

    public function test_disallowed_target_user_returns_403(): void
    {
        [$admin, $workerUser, $staffUser, $worker, $token] = $this->createWorkerWithToken();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/conversations', ['user_id' => $staffUser->id])
            ->assertStatus(403);
    }
}
