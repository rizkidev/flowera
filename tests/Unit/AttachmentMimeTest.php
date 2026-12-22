<?php

namespace Tests\Unit;

use App\Services\AttachmentMime;
use PHPUnit\Framework\TestCase;

class AttachmentMimeTest extends TestCase
{
    public function test_webp_magic_bytes_win_over_generic_detection(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'flowera-webp-');
        // Minimal RIFF/WEBP signature; stored attachments use a .bin
        // name, so detection must come from the bytes themselves.
        file_put_contents($path, "RIFF\x1a\x00\x00\x00WEBPVP8L\x0d\x00\x00\x00\x00\x00\x00\x00\x00");

        try {
            $this->assertSame('image/webp', AttachmentMime::detect($path, 'desain-karakter.webp'));
            $this->assertSame('image/webp', AttachmentMime::detect($path, 'lampiran.bin'));
        } finally {
            @unlink($path);
        }
    }

    public function test_generic_stored_type_falls_back_to_extension(): void
    {
        // Rows saved before the fix: WebP stored as octet-stream must
        // still render inline in bubble, album, and lightbox.
        $this->assertSame('image/webp', AttachmentMime::normalize('application/octet-stream', 'karakter.webp'));
        $this->assertSame('image/webp', AttachmentMime::normalize(null, 'karakter.WEBP'));
        $this->assertSame('image/webp', AttachmentMime::normalize('image/x-webp', 'karakter.webp'));
        $this->assertSame('image/png', AttachmentMime::normalize('image/png', 'karakter.webp'));
        $this->assertSame('application/octet-stream', AttachmentMime::normalize('application/octet-stream', 'arsip.zip'));
    }
}
