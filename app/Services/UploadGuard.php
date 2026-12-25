<?php

namespace App\Services;

/**
 * Upload safety gate shared by every upload path (web chat, worker
 * direct, chunked, avatars).
 *
 * 2026-12-25 finding: a public user uploaded shell.php.jpg and a
 * shell.jpg whose bytes are PHP (detected text/x-php). The old
 * checks only looked at the final extension, and the web chat path
 * had no format check at all while Laravel's store() guessed the
 * stored extension from the detected MIME.
 *
 * Rules here:
 *  - Any dot-segment of the original name that is an executable /
 *    script / server-config extension is rejected, not just the
 *    final one (shell.php.jpg, archive.tar.php, photo.jpg.php).
 *  - The stored bytes are sniffed server-side: PHP/script tags,
 *    shebangs, ELF/PE/Mach-O binaries and script MIME types are
 *    rejected even when the name looks like an image. Plain-text
 *    documents (txt/md/json/csv/log) may quote code; they are
 *    stored as random .bin names and served as downloads.
 *  - Callers must store attachments under a random .bin name so a
 *    stored file can never be web-executable by name.
 */
class UploadGuard
{
    /** Extensions that must never appear as any name segment. */
    private const BLOCKED_EXTENSIONS = [
        // PHP and friends
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phtml', 'phar', 'inc',
        // Other server-side scripts
        'cgi', 'pl', 'pm', 'py', 'pyc', 'pyo', 'rb', 'asp', 'aspx', 'ascx', 'ashx',
        'asmx', 'axd', 'cfm', 'cfc', 'jsp', 'jspa', 'jsw', 'jsv', 'jspx', 'shtml', 'shtm',
        // Shell / OS executables and installers
        'sh', 'bash', 'zsh', 'ksh', 'exe', 'dll', 'com', 'bat', 'cmd', 'ps1', 'psm1',
        'vbs', 'vbe', 'wsf', 'wsh', 'msi', 'scr', 'reg', 'lnk', 'url', 'scf', 'inf',
        'jar', 'war', 'ear', 'class', 'swf', 'xap', 'hta',
        // Browser-executable / scriptable markup
        'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx', 'html', 'htm', 'xhtml', 'svg',
        // Server configuration
        'htaccess', 'ini', 'conf',
    ];

    private const BLOCKED_BASENAMES = ['.htaccess', 'web.config', '.user.ini', 'php.ini'];

    /** Server-detected MIME types that are never a safe attachment. */
    private const BLOCKED_MIMES = [
        'text/x-php', 'application/x-php', 'application/x-httpd-php',
        'application/x-httpd-php-source', 'text/x-shellscript',
        'application/x-sh', 'application/x-shellscript',
        'application/x-executable', 'application/x-elf',
        'application/x-mach-binary', 'application/x-msdownload',
        'application/x-dosexec', 'application/x-msdos-program',
        'text/html', 'application/xhtml+xml', 'image/svg+xml',
        'text/javascript', 'application/javascript', 'application/x-javascript',
    ];

    /** Plain-text documents may legitimately quote code. */
    private const TEXT_EXTENSIONS = ['txt', 'md', 'json', 'csv', 'log'];

    private const ERROR = 'File ditolak: format executable/script tidak diizinkan di Flowera.';

    /** Reject dangerous names, including double extensions. */
    public static function nameError(string $originalName): ?string
    {
        $base = basename(str_replace('\\', '/', trim($originalName)));
        // Trailing dots/spaces are stripped by some filesystems and
        // servers, turning shell.php. back into shell.php.
        $base = rtrim($base, ". \t");
        if ($base === '' || str_contains($base, "\0")) {
            return self::ERROR;
        }
        if (in_array(strtolower($base), self::BLOCKED_BASENAMES, true)) {
            return self::ERROR;
        }
        $segments = explode('.', $base);
        // Every segment after the first dot is an extension segment:
        // shell.php.jpg must fail on "php", not pass on "jpg".
        foreach (array_slice($segments, 1) as $segment) {
            if (in_array(strtolower(trim($segment)), self::BLOCKED_EXTENSIONS, true)) {
                return self::ERROR;
            }
        }

        return null;
    }

    /**
     * Reject dangerous bytes regardless of the claimed name.
     * Detection is server-side only; client MIME is never trusted.
     */
    public static function contentError(string $path, string $originalName): ?string
    {
        if (! is_file($path)) {
            return self::ERROR;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return self::ERROR;
        }
        $head = (string) fread($handle, 8192);
        fclose($handle);

        // Native binaries are never chat attachments.
        if (str_starts_with($head, "\x7fELF")                 // ELF
            || str_starts_with($head, 'MZ')                   // PE/DOS executable
            || str_starts_with($head, "\xFE\xED\xFA\xCE")     // Mach-O
            || str_starts_with($head, "\xCE\xFA\xED\xFE")
            || str_starts_with($head, "\xFE\xED\xFA\xCF")
            || str_starts_with($head, "\xCF\xFA\xED\xFE")) {
            return self::ERROR;
        }

        $ext = strtolower(pathinfo(rtrim(trim($originalName), ". \t"), PATHINFO_EXTENSION));
        $isTextDocument = in_array($ext, self::TEXT_EXTENSIONS, true);

        $mime = strtolower(trim(explode(';', (string) (mime_content_type($path) ?: ''))[0]));
        if (in_array($mime, self::BLOCKED_MIMES, true)
            && ! ($isTextDocument && str_starts_with($mime, 'text/'))) {
            return self::ERROR;
        }

        if (! $isTextDocument) {
            $lower = strtolower($head);
            if (str_contains($lower, '<?php') || str_contains($lower, '<?=')
                || str_starts_with($head, '#!/')) {
                return self::ERROR;
            }
        }

        return null;
    }

    /** Combined name + content check for an uploaded temp file. */
    public static function fileError(string $path, string $originalName): ?string
    {
        return self::nameError($originalName) ?? self::contentError($path, $originalName);
    }

    /** MIME types that must be served as a download, never inline. */
    public static function isDangerousMime(?string $mime): bool
    {
        $mime = strtolower(trim(explode(';', (string) $mime)[0]));

        return in_array($mime, self::BLOCKED_MIMES, true)
            || in_array($mime, ['text/xml', 'application/xml'], true);
    }
}
