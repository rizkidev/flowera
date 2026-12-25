<?php

namespace Tests\Unit;

use App\Services\UploadGuard;
use PHPUnit\Framework\TestCase;

/**
 * 2026-12-25 finding: shell.php.jpg and a PHP-bytes shell.jpg were
 * accepted. Every upload path now shares UploadGuard: dangerous
 * name segments and dangerous bytes are rejected, legitimate
 * media/documents/archives keep working.
 */
class UploadGuardTest extends TestCase
{
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'flowera-guard-');
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    public function test_double_extension_names_are_rejected(): void
    {
        foreach ([
            'shell.php.jpg', 'shell.php', 'photo.jpg.php', 'archive.tar.php',
            'run.sh.png', 'setup.exe.zip', 'page.html.jpg', 'icon.svg',
            '.htaccess', 'web.config', 'shell.php.', 'SHELL.PHP.JPG',
        ] as $name) {
            $this->assertNotNull(UploadGuard::nameError($name), $name);
        }
    }

    public function test_legitimate_names_are_allowed(): void
    {
        foreach ([
            'foto-keluarga.jpg', 'video.mp4', 'dokumen.pdf', 'arsip.tar.gz',
            'backup.zip', 'catatan.txt', 'data.json', 'lagu.mp3',
            'presentasi.final.pptx',
        ] as $name) {
            $this->assertNull(UploadGuard::nameError($name), $name);
        }
    }

    public function test_php_bytes_named_as_image_are_rejected(): void
    {
        // Harmless marker only; the guard must reject by content.
        $path = $this->tempFile('<?php echo "uji";');

        $this->assertNotNull(UploadGuard::contentError($path, 'shell.jpg'));
        $this->assertNotNull(UploadGuard::fileError($path, 'shell.php.jpg'));
    }

    public function test_script_and_binary_bytes_are_rejected(): void
    {
        $this->assertNotNull(UploadGuard::contentError(
            $this->tempFile("#!/bin/sh\necho uji\n"), 'foto.png'));
        $this->assertNotNull(UploadGuard::contentError(
            $this->tempFile("\x7fELF" . str_repeat("\0", 64)), 'video.mp4'));
        $this->assertNotNull(UploadGuard::contentError(
            $this->tempFile('MZ' . str_repeat("\0", 64)), 'dokumen.pdf'));
    }

    public function test_legitimate_bytes_are_allowed(): void
    {
        // JPEG magic, ZIP magic, and plain text quoting code in a
        // .txt document (stored .bin, served as download).
        $this->assertNull(UploadGuard::contentError(
            $this->tempFile("\xFF\xD8\xFF\xE0" . str_repeat("\0", 64)), 'foto.jpg'));
        $this->assertNull(UploadGuard::contentError(
            $this->tempFile("PK\x03\x04" . str_repeat("\0", 64)), 'arsip.zip'));
        $this->assertNull(UploadGuard::contentError(
            $this->tempFile('contoh kode: <?php echo 1;'), 'catatan.txt'));
    }

    public function test_dangerous_mimes_are_never_served_inline(): void
    {
        $this->assertTrue(UploadGuard::isDangerousMime('text/x-php'));
        $this->assertTrue(UploadGuard::isDangerousMime('application/x-httpd-php'));
        $this->assertTrue(UploadGuard::isDangerousMime('image/svg+xml'));
        $this->assertFalse(UploadGuard::isDangerousMime('image/jpeg'));
        $this->assertFalse(UploadGuard::isDangerousMime('video/mp4'));
    }
}
