<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\MessageMentions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MessageLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_linkify_makes_http_and_https_urls_clickable(): void
    {
        $html = MessageMentions::linkifyHtml(
            'Upload di https://www.tiktok.com/tiktokstudio/upload?from=webapp&lang=en ya, atau http://example.com/a'
        );

        $this->assertStringContainsString(
            '<a class="flowera-message-link" href="https://www.tiktok.com/tiktokstudio/upload?from=webapp&amp;lang=en" target="_blank" rel="noopener noreferrer">',
            $html
        );
        $this->assertStringContainsString('href="http://example.com/a"', $html);
    }

    public function test_linkify_keeps_sentence_punctuation_outside_the_link(): void
    {
        $html = MessageMentions::linkifyHtml('Lihat https://example.com/a. Lalu (https://example.com/b), selesai!');

        $this->assertStringContainsString('href="https://example.com/a"', $html);
        $this->assertStringNotContainsString('href="https://example.com/a."', $html);
        $this->assertStringContainsString('href="https://example.com/b"', $html);
        $this->assertStringContainsString('</a>), selesai!', $html);
    }

    public function test_linkify_escapes_markup_and_ignores_non_http_schemes(): void
    {
        $html = MessageMentions::linkifyHtml(
            '<script>alert(1)</script> javascript:alert(1) https://example.com/"onclick="alert(1)'
        );

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringNotContainsString('"onclick="', $html);
        // The quote stays entity-escaped inside the href value, so it
        // can never break out of the attribute.
        $this->assertStringContainsString('href="https://example.com/&quot;onclick=&quot;alert(1)"', $html);
    }

    public function test_chat_page_renders_clickable_link_and_quote_link(): void
    {
        $a = User::create([
            'name' => 'Riza', 'email' => 'riza@flowera.id',
            'password' => Hash::make('password'), 'division' => 'Umum',
            'job_title' => 'Founder', 'role' => 'founder', 'status' => 'aktif',
        ]);
        $b = User::create([
            'name' => 'Anto', 'email' => 'anto@flowera.id',
            'password' => Hash::make('password'), 'division' => 'Umum',
            'job_title' => 'Staff', 'role' => 'staff', 'status' => 'aktif',
        ]);
        $conv = Conversation::create([
            'type' => 'private', 'created_by' => $a->id, 'last_message_at' => now(),
        ]);
        $conv->participants()->attach([
            $a->id => ['role' => 'member', 'joined_at' => now()],
            $b->id => ['role' => 'member', 'joined_at' => now()],
        ]);
        $orig = Message::create([
            'conversation_id' => $conv->id, 'sender_id' => $b->id,
            'body' => 'Upload di https://example.com/upload sekarang',
        ]);
        Message::create([
            'conversation_id' => $conv->id, 'sender_id' => $a->id,
            'body' => 'Siap, buka https://example.com/upload.',
            'reply_to_id' => $orig->id,
        ]);

        $this->actingAs($a)->get("/chat/{$conv->id}")
            ->assertOk()
            // Bubble link (server render) and quote link.
            ->assertSee('class="flowera-message-link" href="https://example.com/upload"', false)
            ->assertSee('target="_blank" rel="noopener noreferrer"', false)
            // JS linkifier for realtime/poll/bootstrap bubbles.
            ->assertSee('function linkifyEscaped', false)
            ->assertSee('function linkifyText', false)
            // Clicking a link must not jump to the quoted message.
            ->assertSee("closest('a.flowera-message-link')", false);
    }
}
