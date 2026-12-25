<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RecruitmentApiKeyDisplayTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdminAndConversation(): array
    {
        $admin = User::create([
            'name' => 'Pak Riza',
            'email' => 'riza@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'founder',
            'status' => 'aktif',
        ]);
        $conversation = Conversation::create([
            'type' => 'group',
            'name' => 'Grup AI',
            'created_by' => $admin->id,
        ]);

        return [$admin, $conversation];
    }

    public function test_generate_prompt_shows_api_key_first_and_prompt_without_key(): void
    {
        [$admin, $conversation] = $this->makeAdminAndConversation();

        $response = $this->actingAs($admin)->post('/admin/muse-workers/pairing', [
            'name' => 'Citra Marketing',
            'role' => 'Marketing',
            'conversation_ids' => [$conversation->id],
        ]);

        $response->assertOk();
        $html = $response->getContent();

        // One combined recruitment panel: step 1 API key, step 2 prompt.
        $this->assertStringContainsString('id="recruitment-result"', $html);
        $this->assertStringContainsString('1. Salin API Key ke kartu aman Muse', $html);
        $this->assertStringContainsString('Salin API Key', $html);
        $this->assertStringContainsString('jangan kirim lewat chat', $html);
        $this->assertStringContainsString('2. Salin Prompt Koneksi', $html);
        $this->assertStringContainsString('Salin Prompt', $html);

        // API key block comes before the prompt block in the page.
        $this->assertLessThan(
            strpos($html, 'id="pairing-prompt-box"'),
            strpos($html, 'id="once-api-key"')
        );

        // The shown key is the worker's real key (hash matches), and the
        // prompt itself must not contain it.
        $this->assertMatchesRegularExpression('/id="once-api-key"[^>]*>([A-Za-z0-9]{40,})</', $html);
        preg_match('/id="once-api-key"[^>]*>([A-Za-z0-9]{40,})</', $html, $m);
        $rawKey = $m[1];
        $worker = MuseWorker::where('name', 'Citra Marketing')->firstOrFail();
        $this->assertSame(hash('sha256', $rawKey), $worker->report_token_hash);

        preg_match('/id="pairing-prompt-box"[^>]*>(.*?)<\/textarea>/s', $html, $p);
        $this->assertNotEmpty($p[1] ?? null);
        $this->assertStringNotContainsString($rawKey, html_entity_decode($p[1]));
        $this->assertStringContainsString('Anto General Manager', html_entity_decode($p[1]));
        $prompt = html_entity_decode($p[1]);
        $this->assertStringContainsString('ONE PROMPT INCLUDES TOKEN CONNECTION', $prompt);
        $this->assertStringContainsString('/api/token-tracker/report', $prompt);
        $this->assertStringContainsString('watchdog', $prompt);
        $this->assertStringContainsString('heartbeat every 60 seconds', $prompt);
        $this->assertStringContainsString('Never stop it because the chat is quiet', $prompt);
        $this->assertStringContainsString('without waiting for a new chat message', $prompt);
        $this->assertStringContainsString('quote-reply counts as tagging the original sender', $prompt);
        $this->assertStringContainsString('reply_targets_me', $prompt);
        $this->assertStringContainsString("replies to another worker's message, do NOT answer", $prompt);

        // Session persistence hook is present so the panel survives
        // navigating away and back within the same session.
        $this->assertStringContainsString('flowera_recruitment_once_', $html);
        $this->assertStringContainsString('sessionStorage', $html);
    }

    public function test_regenerate_replaces_old_key_and_shows_new_one(): void
    {
        [$admin, $conversation] = $this->makeAdminAndConversation();

        $first = $this->actingAs($admin)->post('/admin/muse-workers/pairing', [
            'name' => 'Citra Marketing',
            'role' => 'Marketing',
            'conversation_ids' => [$conversation->id],
        ])->assertOk();
        preg_match('/id="once-api-key"[^>]*>([A-Za-z0-9]{40,})</', $first->getContent(), $m1);
        $oldKey = $m1[1];

        $worker = MuseWorker::where('name', 'Citra Marketing')->firstOrFail();
        $second = $this->actingAs($admin)
            ->post("/admin/muse-workers/{$worker->id}/regenerate-token")
            ->assertOk();
        preg_match('/id="once-api-key"[^>]*>([A-Za-z0-9]{40,})</', $second->getContent(), $m2);
        $newKey = $m2[1];

        $this->assertNotSame($oldKey, $newKey);
        $this->assertSame(hash('sha256', $newKey), $worker->fresh()->report_token_hash);
        $this->assertStringContainsString('Salin API Key', $second->getContent());
    }

    public function test_approve_and_enable_show_api_key_panel(): void
    {
        [$admin] = $this->makeAdminAndConversation();
        $user = User::create([
            'name' => 'Pekerja Baru',
            'email' => 'pekerja@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'staff',
            'status' => 'aktif',
        ]);
        $worker = MuseWorker::create([
            'name' => 'Pekerja Baru',
            'role' => 'Staff',
            'flowera_user_id' => $user->id,
            'account_label' => 'akun utama',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post("/admin/muse-workers/{$worker->id}/approve")
            ->assertOk()
            ->assertSee('1. Salin API Key ke kartu aman Muse', false)
            ->assertSee('Salin API Key', false);

        $worker->update(['status' => 'disabled', 'report_token_hash' => null]);
        $this->actingAs($admin)
            ->post("/admin/muse-workers/{$worker->id}/enable")
            ->assertOk()
            ->assertSee('1. Salin API Key ke kartu aman Muse', false)
            ->assertSee('Salin API Key', false);
    }
}
