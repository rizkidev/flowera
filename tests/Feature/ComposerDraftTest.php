<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Composer draft + focus protection.
 *
 * Bug: while typing on mobile the keyboard suddenly closed and the
 * half-written message disappeared. Cause: the SPA
 * stale-while-revalidate re-render replaced #spa-root, destroying
 * the focused textarea, and there was no draft persistence at all.
 * These tests pin the client-side guards rendered into the page;
 * the behaviour itself is verified manually on a phone.
 */
class ComposerDraftTest extends TestCase
{
    use RefreshDatabase;

    private function makeChatPage(): array
    {
        $pakRiza = User::create([
            'name' => 'Pak Riza',
            'email' => 'riza@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'founder',
            'status' => 'aktif',
        ]);
        $anto = User::create([
            'name' => 'Anto General Manager',
            'email' => 'anto@flowera.id',
            'password' => Hash::make('password'),
            'role' => 'co_admin',
            'status' => 'aktif',
        ]);
        $conversation = Conversation::create([
            'type' => 'private',
            'created_by' => $pakRiza->id,
        ]);
        $conversation->participants()->attach($pakRiza->id, ['role' => 'admin', 'unread_count' => 0, 'joined_at' => now()]);
        $conversation->participants()->attach($anto->id, ['role' => 'member', 'unread_count' => 0, 'joined_at' => now()]);

        return [$pakRiza, $conversation];
    }

    public function test_chat_page_persists_draft_per_user_and_conversation(): void
    {
        [$pakRiza, $conversation] = $this->makeChatPage();

        $html = $this->actingAs($pakRiza)
            ->get("/chat/{$conversation->id}")
            ->assertOk()
            ->getContent();

        // Draft key is scoped to this user; conversation id is appended.
        $this->assertStringContainsString("flowera_draft_v1_{$pakRiza->id}_", $html);
        $this->assertStringContainsString('function saveDraft', $html);
        $this->assertStringContainsString('function restoreDraft', $html);
        // Restored on load (reload / SPA re-render) ...
        $this->assertStringContainsString('restoreDraft();', $html);
        // ... saved while typing and when the page is hidden/closed ...
        $this->assertStringContainsString("addEventListener('pagehide'", $html);
        // ... and cleared only after a confirmed send.
        $this->assertStringContainsString('clearDraft(sendingConvId)', $html);
    }

    public function test_spa_rerender_protects_focused_composer(): void
    {
        [$pakRiza, $conversation] = $this->makeChatPage();

        $html = $this->actingAs($pakRiza)
            ->get("/chat/{$conversation->id}")
            ->assertOk()
            ->getContent();

        // Layout captures/restores composer value, cursor and focus
        // around any #spa-root replacement ...
        $this->assertStringContainsString('function captureComposerState', $html);
        $this->assertStringContainsString('function restoreComposerState', $html);
        $this->assertStringContainsString('setSelectionRange', $html);
        // ... and the background revalidate render is skipped while
        // the user is typing, so the keyboard cannot be closed by it.
        $this->assertStringContainsString('!composerIsTyping()', $html);
        // The visualViewport handler must not force-scroll mid-typing.
        $this->assertStringNotContainsString(
            "visualViewport?.addEventListener('scroll'",
            $html
        );
    }
}
