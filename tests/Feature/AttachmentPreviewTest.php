<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Attachment preview before sending (WhatsApp-style).
 *
 * Bug: after picking media, nothing was visible before sending.
 * Cause: the composer only had a small text badge, and its
 * onchange handler lived inside an IIFE, so the inline handler
 * could not even reach it. These tests pin the preview markup
 * and the window-exposed handlers rendered into the page; the
 * behaviour itself is verified manually on a phone.
 */
class AttachmentPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_page_renders_attachment_preview_panel(): void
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

        $html = $this->actingAs($pakRiza)
            ->get("/chat/{$conversation->id}")
            ->assertOk()
            ->getContent();

        // Preview panel: image, playable video, audio, file icon,
        // name + size, Ganti/Hapus buttons above the composer.
        $this->assertStringContainsString('id="attachment-preview"', $html);
        $this->assertStringContainsString('id="attachment-preview-img"', $html);
        $this->assertStringContainsString('id="attachment-preview-video" hidden controls playsinline', $html);
        $this->assertStringContainsString('id="attachment-preview-audio-el" controls', $html);
        $this->assertStringContainsString('id="attachment-preview-file"', $html);
        $this->assertStringContainsString('id="attachment-preview-name"', $html);
        $this->assertStringContainsString('id="attachment-preview-size"', $html);
        $this->assertStringContainsString('onclick="replaceAttachment()"', $html);
        $this->assertStringContainsString('onclick="clearAttachmentPreview()"', $html);
        $this->assertStringContainsString('onchange="updateAttachmentBadge(this)"', $html);

        // Inline handlers must be reachable: exposed on window,
        // not trapped inside the IIFE.
        $this->assertStringContainsString('window.updateAttachmentBadge = function', $html);
        $this->assertStringContainsString('window.clearAttachmentPreview = function', $html);
        $this->assertStringContainsString('window.replaceAttachment = function', $html);

        // Local object-URL preview (works for large/chunked files
        // too), revoked when replaced/removed/sent, and restored
        // after an SPA re-render or returning to the conversation.
        $this->assertStringContainsString('URL.createObjectURL(file)', $html);
        $this->assertStringContainsString('URL.revokeObjectURL(prev.url)', $html);
        $this->assertStringContainsString('window.__floweraAttachmentPreview', $html);
        $this->assertStringContainsString('window.restoreAttachmentPreview?.();', $html);
        $this->assertStringContainsString('window.__floweraClearAttachmentState?.();', $html);
        $this->assertStringContainsString('Tambah keterangan...', $html);

        // Background SPA re-render must not eat a visible preview.
        $this->assertStringContainsString('window.__floweraAttachmentPreview?.file', $html);
    }
}
