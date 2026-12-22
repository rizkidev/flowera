<?php

namespace App\Services;

/**
 * Attachment MIME detection that does not depend solely on the
 * hosting libmagic database.
 *
 * Some shared-hosting PHP builds report WebP (and occasionally
 * AVIF/HEIC) as application/octet-stream. Flowera decides inline
 * image/video/audio rendering from attachment_type, so that one
 * generic value turned a perfectly valid WebP into a download-only
 * document bubble, and /media served it as an attachment too.
 *
 * detect() therefore sniffs the well-known magic bytes first and
 * only then falls back to mime_content_type() / the original file
 * extension. normalize() repairs already-stored rows at read time
 * (see Message::getAttachmentTypeAttribute) so old WebP messages
 * display inline without a data migration.
 */
class AttachmentMime
{
    /** Extension => MIME for the media types Flowera renders inline. */
    private const EXTENSION_MIME = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'bmp' => 'image/bmp',
        'avif' => 'image/avif',
        'heic' => 'image/heic',
        'heif' => 'image/heif',
        'mp4' => 'video/mp4',
        'm4v' => 'video/mp4',
        'mov' => 'video/quicktime',
        'webm' => 'video/webm',
        'mkv' => 'video/x-matroska',
        'avi' => 'video/x-msvideo',
        '3gp' => 'video/3gpp',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'oga' => 'audio/ogg',
        'opus' => 'audio/opus',
        'm4a' => 'audio/mp4',
        'aac' => 'audio/aac',
        'flac' => 'audio/flac',
    ];

    /** Non-standard aliases some detectors return for inline media. */
    private const ALIASES = [
        'image/x-webp' => 'image/webp',
        'image/pjpeg' => 'image/jpeg',
        'image/x-png' => 'image/png',
        'audio/x-wav' => 'audio/wav',
        'audio/wave' => 'audio/wav',
        'audio/x-m4a' => 'audio/mp4',
        'video/x-m4v' => 'video/mp4',
    ];

    private const GENERIC = [
        '',
        'application/octet-stream',
        'application/x-empty',
        'binary/octet-stream',
        'application/binary',
    ];

    /**
     * Detect the MIME type of a stored file. Magic bytes win over
     * mime_content_type() so a weak hosting libmagic cannot demote
     * WebP/AVIF/HEIC to a generic download.
     */
    public static function detect(string $path, ?string $originalName = null): string
    {
        $magic = self::sniffMagic($path);
        if ($magic !== null) {
            return $magic;
        }

        $detected = is_file($path) ? (mime_content_type($path) ?: '') : '';

        return self::normalize($detected, $originalName);
    }

    /**
     * Normalize a stored/client MIME value. A specific image/*,
     * video/* or audio/* value is kept (aliases canonicalized);
     * a generic/missing value falls back to the original file
     * extension, which is how pre-fix WebP rows render inline.
     */
    public static function normalize(?string $type, ?string $originalName = null): string
    {
        $type = strtolower(trim(explode(';', (string) $type)[0]));
        $type = self::ALIASES[$type] ?? $type;

        if (! in_array($type, self::GENERIC, true)) {
            return $type;
        }

        $ext = strtolower(pathinfo((string) $originalName, PATHINFO_EXTENSION));

        return self::EXTENSION_MIME[$ext] ?? 'application/octet-stream';
    }

    /** MIME from the file signature, or null when unrecognized. */
    private static function sniffMagic(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        $head = (string) fread($handle, 32);
        fclose($handle);
        if (strlen($head) < 4) {
            return null;
        }

        // RIFF container: WebP image or WAV audio.
        if (str_starts_with($head, 'RIFF') && strlen($head) >= 12) {
            return match (substr($head, 8, 4)) {
                'WEBP' => 'image/webp',
                'WAVE' => 'audio/wav',
                'AVI ' => 'video/x-msvideo',
                default => null,
            };
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
            return 'image/gif';
        }
        if (str_starts_with($head, 'BM')) {
            return 'image/bmp';
        }
        // ISO-BMFF brands: AVIF/HEIC images, MP4/MOV video, M4A audio.
        if (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp') {
            $brand = substr($head, 8, 4);

            return match (true) {
                in_array($brand, ['avif', 'avis'], true) => 'image/avif',
                in_array($brand, ['heic', 'heix', 'hevc', 'heim', 'heis'], true) => 'image/heic',
                in_array($brand, ['mif1', 'mif2', 'msf1', 'heif'], true) => 'image/heif',
                $brand === 'qt  ' => 'video/quicktime',
                str_starts_with($brand, 'M4A') => 'audio/mp4',
                default => 'video/mp4',
            };
        }
        if (str_starts_with($head, "\x1A\x45\xDF\xA3")) {
            return 'video/webm'; // EBML: WebM/Matroska, both play inline
        }
        if (str_starts_with($head, 'OggS')) {
            return 'audio/ogg';
        }
        if (str_starts_with($head, 'fLaC')) {
            return 'audio/flac';
        }
        if (str_starts_with($head, 'ID3')
            || (strlen($head) >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0)) {
            return 'audio/mpeg';
        }

        return null;
    }
}
