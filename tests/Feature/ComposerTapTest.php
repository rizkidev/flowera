<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ComposerTapTest extends TestCase
{
    use RefreshDatabase;

    private function makePrivateChat(): array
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
            'last_message_at' => now(),
        ]);
        $conversation->participants()->attach($pakRiza->id, ['role' => 'admin', 'joined_at' => now()]);
        $conversation->participants()->attach($anto->id, ['role' => 'member', 'joined_at' => now()]);
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $anto->id,
            'body' => 'Halo Pak Riza',
        ]);

        return [$pakRiza, $anto, $conversation];
    }

    public function test_composer_tap_target_and_stacking_wiring(): void
    {
        [$pakRiza, $anto, $conversation] = $this->makePrivateChat();

        // Room page: composer is a large tap target on its own
        // stacking layer, tapping the pill focuses the textarea,
        // and hidden popovers cannot intercept composer taps.
        $this->actingAs($pakRiza)
            ->get("/chat/{$conversation->id}")
            ->assertOk()
            ->assertSee('id="composer-pill"', false)
            ->assertSee('min-h-[48px]', false)
            ->assertSee('id="message-input"', false)
            ->assertSee('text-[16px]', false)
            ->assertSee('z-index:45;pointer-events:auto', false)
            ->assertSee("getElementById('composer-pill')", false)
            ->assertSee('mobile-bottom-nav', false)
            ->assertSee('#mention-popover[hidden]', false)
            ->assertSee('pointer-events: none !important', false);

        // List page: opening a room on mobile hides the bottom nav
        // (it sits exactly over the composer) and pins room stacking
        // inline instead of relying on CDN-generated z-40.
        $this->actingAs($pakRiza)
            ->get('/chat')
            ->assertOk()
            ->assertSee('id="mobile-bottom-nav"', false)
            ->assertSee("main.style.zIndex = '40'", false)
            ->assertSee("getElementById('mobile-bottom-nav')?.classList.add('hidden')", false)
            ->assertSee("getElementById('mobile-bottom-nav')?.classList.remove('hidden')", false);
    }

    public function test_send_still_works_after_composer_tap_fix(): void
    {
        [$pakRiza, $anto, $conversation] = $this->makePrivateChat();

        $this->actingAs($pakRiza)
            ->postJson("/chat/{$conversation->id}/messages", [
                'body' => 'Tes ketik dari HP',
                'client_message_id' => 'composer-tap-1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message.body', 'Tes ketik dari HP');
    }
}
