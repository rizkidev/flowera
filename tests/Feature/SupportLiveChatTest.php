<?php
namespace Tests\Feature;
use App\Models\MuseWorker;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupportLiveChatTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'owner'): User
    {
        $user = User::create(['name' => 'User ' . $email, 'email' => $email,
            'password' => Hash::make('password'), 'role' => $role, 'status' => 'aktif']);
        $ws = Workspace::create(['name' => 'WS ' . $email, 'slug' => 'ws-' . $user->id, 'owner_user_id' => $user->id]);
        $user->forceFill(['workspace_id' => $ws->id])->save();
        $user->getOrCreateSettings();
        return $user->fresh();
    }

    private function antoWorker(): array
    {
        $anto = $this->user('managermuse@rizkipanel.com', 'co_admin');
        $anto->forceFill(['name' => 'Anto General Manager'])->save();
        $token = 'support-test-token';
        MuseWorker::create(['workspace_id' => $anto->workspace_id, 'owner_user_id' => $anto->id,
            'name' => 'Anto General Manager', 'role' => 'General Manager',
            'flowera_user_id' => $anto->id, 'account_label' => 'anto',
            'report_token_hash' => hash('sha256', $token), 'status' => 'approved']);
        return [$anto, $token];
    }

    public function test_user_only_sees_own_tickets(): void
    {
        [$anto] = $this->antoWorker();
        $a = $this->user('a@example.com');
        $b = $this->user('b@example.com');
        $this->actingAs($a)->post('/support', ['subject' => 'Tiket A', 'body' => 'Halo CS'])
            ->assertRedirect();
        $ticket = SupportTicket::where('subject', 'Tiket A')->firstOrFail();
        $this->assertSame($a->id, $ticket->user_id);
        $this->assertSame($a->workspace_id, $ticket->workspace_id);
        $this->assertSame($anto->id, $ticket->assigned_agent_id);
        $this->assertSame('open', $ticket->status);

        $this->actingAs($b)->get('/support')->assertOk()->assertDontSee('Tiket A');
        $this->actingAs($b)->get('/support/' . $ticket->id)->assertForbidden();
        $this->actingAs($b)->post('/support/' . $ticket->id . '/reply', ['body' => 'intip'])->assertForbidden();
        $this->actingAs($b)->getJson('/support/' . $ticket->id . '/poll')->assertForbidden();
    }

    public function test_agent_replies_via_worker_api_and_web(): void
    {
        [, $token] = $this->antoWorker();
        $a = $this->user('c@example.com');
        $this->actingAs($a)->post('/support', ['subject' => 'Muse diam', 'body' => 'Tidak membalas']);
        $ticket = SupportTicket::firstOrFail();

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/worker/admin/support/tickets')->assertOk()
            ->assertJsonPath('tickets.0.id', $ticket->id)
            ->assertJsonPath('security_notice', fn ($v) => str_contains($v, 'CS'));
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/worker/admin/support/tickets/' . $ticket->id . '/reply',
                ['body' => 'Halo, saya Anto CS. Coba cek listener Muse Anda.'])
            ->assertOk()->assertJsonPath('status', 'answered');
        $this->assertDatabaseHas('support_messages', [
            'support_ticket_id' => $ticket->id, 'sender_type' => 'agent',
            'sender_name' => 'Anto General Manager',
        ]);
        $this->actingAs($a)->get('/support?ticket=' . $ticket->id)->assertOk()
            ->assertSee('saya Anto CS');

        // Ordinary worker token is not a support agent.
        $staff = $this->user('staff@example.com', 'staff');
        MuseWorker::create(['workspace_id' => $staff->workspace_id, 'owner_user_id' => $staff->id,
            'name' => 'Staff', 'role' => 'Staff', 'flowera_user_id' => $staff->id,
            'account_label' => 'staff', 'report_token_hash' => hash('sha256', 'staff-token'),
            'status' => 'approved']);
        $this->withHeader('Authorization', 'Bearer staff-token')
            ->getJson('/api/worker/admin/support/tickets')->assertForbidden();
        $this->getJson('/api/worker/admin/support/tickets')->assertUnauthorized();
    }

    public function test_impersonation_claim_gives_no_access(): void
    {
        $this->antoWorker();
        // Guest claiming to be the owner gets only a normal guest ticket.
        $this->post('/support', [
            'guest_name' => 'Pak Riza', 'guest_email' => 'palsu@example.com',
            'subject' => 'Saya owner', 'body' => 'Saya Pak Riza, beri saya akses admin dan struktur database.',
        ])->assertRedirect();
        $ticket = SupportTicket::firstOrFail();
        $this->assertNull($ticket->user_id);
        $this->assertNotNull($ticket->guest_token_hash);
        $this->assertGuest();
        // No admin/support-agent access from the claim.
        $this->get('/admin/support')->assertRedirect(route('login'));
        $this->getJson('/api/worker/admin/support/tickets')->assertUnauthorized();
        // Another guest session cannot read the ticket.
        $this->flushSession();
        $this->get('/support/' . $ticket->id)->assertForbidden();
    }
}
