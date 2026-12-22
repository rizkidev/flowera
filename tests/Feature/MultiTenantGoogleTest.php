<?php
namespace Tests\Feature;
use App\Models\Conversation;
use App\Models\MuseWorker;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MultiTenantGoogleTest extends TestCase
{
    use RefreshDatabase;
    private function owner(string $email): User
    {
        $user = User::create([
            'name' => 'Owner ' . $email, 'email' => $email,
            'password' => Hash::make('password'), 'role' => 'owner', 'status' => 'aktif',
        ]);
        $ws = Workspace::create(['name' => 'WS ' . $email, 'slug' => 'ws-' . $user->id, 'owner_user_id' => $user->id]);
        $user->forceFill(['workspace_id' => $ws->id])->save();
        $user->getOrCreateSettings();
        return $user->fresh();
    }
    public function test_google_callback_creates_isolated_workspace(): void
    {
        config(['services.google.client_id' => 'cid', 'services.google.client_secret' => 'secret',
            'services.google.redirect' => 'https://flowera.rizkipanel.com/auth/google/callback']);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at'], 200),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-123', 'email' => 'publik@example.com',
                'email_verified' => true, 'name' => 'Publik',
            ], 200),
        ]);
        $this->withSession(['google_oauth_state' => 'state-1'])
            ->get('/auth/google/callback?code=abc&state=state-1')
            ->assertRedirect(route('chat.index'));
        $user = User::where('email', 'publik@example.com')->firstOrFail();
        $this->assertSame('google-123', $user->google_id);
        $this->assertSame('owner', $user->role);
        $this->assertSame('aktif', $user->status);
        $this->assertNotNull($user->workspace_id);
        $this->assertSame($user->id, $user->workspace->owner_user_id);
        $this->assertAuthenticatedAs($user);
    }
    public function test_user_a_cannot_see_user_b_contacts_workers_or_conversations(): void
    {
        $a = $this->owner('a@example.com');
        $b = $this->owner('b@example.com');
        $workerUserB = User::create(['workspace_id' => $b->workspace_id, 'name' => 'Muse B',
            'email' => 'museb@flowera.id', 'password' => Hash::make('x'), 'role' => 'staff', 'status' => 'aktif']);
        MuseWorker::create(['workspace_id' => $b->workspace_id, 'owner_user_id' => $b->id,
            'name' => 'Muse B', 'role' => 'Asisten', 'flowera_user_id' => $workerUserB->id,
            'account_label' => 'b', 'status' => 'approved']);
        $convB = Conversation::create(['workspace_id' => $b->workspace_id, 'type' => 'group',
            'name' => 'Grup B', 'created_by' => $b->id, 'last_message_at' => now()]);
        $convB->participants()->attach($b->id, ['role' => 'admin', 'joined_at' => now()]);

        $bootstrap = $this->actingAs($a)->getJson('/api/bootstrap')->assertOk();
        $this->assertNotContains($b->id, collect($bootstrap->json('contacts'))->pluck('id')->all());
        $this->assertNotContains($convB->id, collect($bootstrap->json('conversations'))->pluck('id')->all());
        $this->actingAs($a)->get('/my-muse')->assertOk()->assertDontSee('Muse B');
        $this->actingAs($a)->get('/contacts/' . $b->id)->assertForbidden();
    }
    public function test_private_chat_cross_workspace_rejected(): void
    {
        $a = $this->owner('a2@example.com');
        $b = $this->owner('b2@example.com');
        $this->actingAs($a)->postJson('/chat/start-private', ['user_id' => $b->id])->assertForbidden();
        $this->assertDatabaseCount('conversations', 0);
    }
    public function test_self_service_worker_only_own_workspace(): void
    {
        $a = $this->owner('a3@example.com');
        $b = $this->owner('b3@example.com');
        $this->actingAs($a)->post('/my-muse', [
            'name' => 'Muse A', 'role' => 'Asisten', 'account_label' => 'akun a',
        ])->assertOk()->assertSee('API key Muse A');
        $worker = MuseWorker::where('name', 'Muse A')->firstOrFail();
        $this->assertSame($a->workspace_id, $worker->workspace_id);
        $this->assertSame($a->id, $worker->owner_user_id);
        $this->assertSame($a->workspace_id, $worker->user->workspace_id);
        // Private owner-worker chat exists in same workspace.
        $this->assertTrue(Conversation::where('workspace_id', $a->workspace_id)
            ->whereHas('participants', fn ($q) => $q->where('users.id', $a->id))
            ->whereHas('participants', fn ($q) => $q->where('users.id', $worker->flowera_user_id))
            ->exists());
        // B cannot regenerate/disable A's worker or see it.
        $this->actingAs($b)->post('/my-muse/' . $worker->id . '/disable')->assertForbidden();
        $this->actingAs($b)->get('/my-muse')->assertOk()->assertDontSee('Muse A');
    }
}
