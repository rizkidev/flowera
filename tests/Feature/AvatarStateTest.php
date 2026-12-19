<?php

namespace Tests\Feature;

use App\Events\AvatarStateChanged;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarStateTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkerUser(string $role = 'staff'): array
    {
        $user = User::create([
            'name' => 'Anto GM',
            'email' => 'anto@flowera.id',
            'password' => Hash::make('password'),
            'role' => $role,
            'status' => 'aktif',
            'avatar_path' => 'avatars/anto-idle.webp',
            'avatar_animations' => [
                'idle' => 'avatars/animations/1/idle.webp',
                'working' => 'avatars/animations/1/working.webp',
            ],
            'avatar_state' => 'idle',
        ]);

        $token = 'test-avatar-token';
        MuseWorker::create([
            'name' => 'Anto GM',
            'role' => 'Engineering & IT',
            'flowera_user_id' => $user->id,
            'account_label' => 'akun utama',
            'report_token_hash' => hash('sha256', $token),
            'status' => 'approved',
        ]);

        return [$user, $token];
    }

    public function test_avatar_url_follows_state_with_idle_fallback(): void
    {
        [$user] = $this->createWorkerUser();

        $this->assertStringEndsWith('/media/avatars/animations/1/idle.webp', $user->avatar_url);

        $user->update(['avatar_state' => 'working']);
        $this->assertStringEndsWith('/media/avatars/animations/1/working.webp', $user->fresh()->avatar_url);

        // No building animation uploaded: falls back to idle.
        $user->update(['avatar_state' => 'building']);
        $this->assertStringEndsWith('/media/avatars/animations/1/idle.webp', $user->fresh()->avatar_url);
    }

    public function test_worker_can_set_own_avatar_state(): void
    {
        Event::fake([AvatarStateChanged::class]);
        [$user, $token] = $this->createWorkerUser();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/avatar-state', ['state' => 'working'])
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'avatar_state' => 'working']);

        $this->assertSame('working', $user->fresh()->avatar_state);
        Event::assertDispatched(AvatarStateChanged::class);
    }

    public function test_avatar_state_rejects_bad_token_and_state(): void
    {
        [, $token] = $this->createWorkerUser();

        $this->postJson('/api/worker/avatar-state', ['state' => 'working'])
            ->assertStatus(401);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/worker/avatar-state', ['state' => 'dancing'])
            ->assertStatus(422);
    }

    public function test_worker_can_upload_own_avatar_animations(): void
    {
        Storage::fake('public');
        Event::fake([AvatarStateChanged::class]);
        [$user, $token] = $this->createWorkerUser();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->post('/api/worker/avatar-animations', [
                'idle' => UploadedFile::fake()->image('idle.webp', 240, 240),
                'working' => UploadedFile::fake()->image('working.webp', 240, 240),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'user_id' => $user->id, 'uploaded_states' => ['idle', 'working']]);

        $fresh = $user->fresh();
        $this->assertNotEmpty($fresh->avatar_animations['idle']);
        $this->assertNotEmpty($fresh->avatar_animations['working']);
        $this->assertSame($fresh->avatar_animations['idle'], $fresh->avatar_path);
        Storage::disk('public')->assertExists($fresh->avatar_animations['idle']);
        Event::assertDispatched(AvatarStateChanged::class);
    }

    public function test_avatar_animation_upload_rejects_bad_token_and_no_file(): void
    {
        Storage::fake('public');
        [, $token] = $this->createWorkerUser();

        $this->post('/api/worker/avatar-animations', [
            'idle' => UploadedFile::fake()->image('idle.webp', 240, 240),
        ], ['Accept' => 'application/json'])->assertStatus(401);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->post('/api/worker/avatar-animations', [], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_worker_cannot_change_another_users_avatar(): void
    {
        Storage::fake('public');
        [$user, $token] = $this->createWorkerUser();
        $other = User::create([
            'name' => 'Alan SPV Digmed',
            'email' => 'alan@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'supervisor',
            'status' => 'aktif',
        ]);

        // A user_id field is ignored: upload always lands on the worker.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->post('/api/worker/avatar-animations', [
                'user_id' => $other->id,
                'idle' => UploadedFile::fake()->image('idle.webp', 240, 240),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'user_id' => $user->id]);

        $this->assertEmpty($other->fresh()->avatar_animations);
        $this->assertNotEmpty($user->fresh()->avatar_animations['idle']);
    }
}
