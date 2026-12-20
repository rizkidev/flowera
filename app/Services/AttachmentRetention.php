<?php

namespace App\Services;

use App\Models\ChunkedUpload;
use App\Models\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Chat attachments live for 7 days (Pak Riza, 2026-12-20).
 *
 * Only files shared in chat messages expire. Avatars/animations and
 * system files are never touched: pruning only follows
 * messages.attachment_path values inside attachments/, and payloads
 * stop handing out download URLs once a message is older than the
 * retention window even before the daily prune has run.
 */
class AttachmentRetention
{
    public const DAYS = 7;

    public static function cutoff(): Carbon
    {
        return now()->subDays(self::DAYS);
    }

    public static function expiresAt(Message $message): ?Carbon
    {
        return $message->created_at?->copy()->addDays(self::DAYS);
    }

    /** True once the shared file is past its 7 days, pruned or not. */
    public static function isExpired(Message $message): bool
    {
        if (! $message->attachment_name && ! $message->attachment_path) {
            return false;
        }

        return $message->created_at !== null
            && $message->created_at->lte(self::cutoff());
    }

    /** Payload fields every message format carries for the UI/workers. */
    public static function payload(Message $message): array
    {
        return [
            'attachment_expired' => self::isExpired($message),
            'attachment_expires_at' => ($message->attachment_path || $message->attachment_name)
                ? self::expiresAt($message)?->toIso8601String()
                : null,
        ];
    }

    /**
     * Delete expired attachment files and clear their DB paths.
     * Message text/caption and attachment_name stay, so the bubble
     * can show "file kedaluwarsa" instead of vanishing. Idempotent:
     * a second run finds nothing left to do.
     *
     * @return array{files: int, bytes: int, messages: int, failed: int, chunk_uploads: int, chunk_bytes: int}
     */
    public static function prune(): array
    {
        $stats = ['files' => 0, 'bytes' => 0, 'messages' => 0, 'failed' => 0, 'chunk_uploads' => 0, 'chunk_bytes' => 0];
        $cutoff = self::cutoff();

        Message::query()
            ->whereNotNull('attachment_path')
            ->where('created_at', '<=', $cutoff)
            ->chunkById(200, function ($messages) use (&$stats, $cutoff) {
                foreach ($messages as $message) {
                    $path = $message->attachment_path;

                    // A path still referenced by a younger message
                    // keeps its file; only this row expires.
                    $stillFresh = Message::where('attachment_path', $path)
                        ->where('created_at', '>', $cutoff)
                        ->exists();
                    if (! $stillFresh) {
                        $result = self::deleteStoredFile($path);
                        if ($result['deleted']) {
                            $stats['files']++;
                            $stats['bytes'] += $result['bytes'];
                        } elseif (! $result['missing']) {
                            // Keep the columns so the next run retries
                            // instead of orphaning the file.
                            $stats['failed']++;
                            continue;
                        }
                    }

                    // Physical file first, DB second (same order as
                    // WorkerAdminController::destroyMessage).
                    $message->update([
                        'attachment_path' => null,
                        'attachment_size' => null,
                    ]);
                    $stats['messages']++;
                }
            });

        // Unfinished chunked uploads older than the window: their
        // .part files under storage/app/chunks are dead weight.
        if (Schema::hasTable('chunked_uploads')) {
            ChunkedUpload::query()
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'completed'))
                ->where('created_at', '<=', $cutoff)
                ->chunkById(200, function ($uploads) use (&$stats) {
                    foreach ($uploads as $upload) {
                        $stats['chunk_bytes'] += self::deleteChunkDirectory($upload->upload_id);
                        $upload->delete();
                        $stats['chunk_uploads']++;
                    }
                });
        }

        return $stats;
    }

    /**
     * Physically delete one attachment from the public disk. Only
     * paths inside attachments/ are ever unlinked and the resolved
     * real path must stay under that folder, so a crafted
     * attachment_path (../, absolute, symlink) can never delete
     * avatars or files outside the attachment store.
     *
     * @return array{deleted: bool, missing: bool, bytes: int}
     */
    public static function deleteStoredFile(string $path): array
    {
        $relative = ltrim(str_replace('\\', '/', $path), '/');
        if (! str_starts_with($relative, 'attachments/')
            || str_contains($relative, '..')
            || str_contains($relative, "\0")) {
            return ['deleted' => false, 'missing' => false, 'bytes' => 0];
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($relative)) {
            // Already gone from disk: nothing to free, DB may null.
            return ['deleted' => false, 'missing' => true, 'bytes' => 0];
        }

        $base = realpath($disk->path('attachments'));
        $fullPath = realpath($disk->path($relative));
        if ($base === false || $fullPath === false
            || ! is_file($fullPath)
            || ! str_starts_with($fullPath, $base . DIRECTORY_SEPARATOR)) {
            return ['deleted' => false, 'missing' => false, 'bytes' => 0];
        }

        $bytes = (int) (filesize($fullPath) ?: 0);
        if (! @unlink($fullPath)) {
            return ['deleted' => false, 'missing' => false, 'bytes' => 0];
        }

        return ['deleted' => true, 'missing' => false, 'bytes' => $bytes];
    }

    /** Delete one unfinished upload's chunk folder; returns bytes freed. */
    private static function deleteChunkDirectory(?string $uploadId): int
    {
        // upload_id is server-generated; refuse anything path-like.
        if (! $uploadId || ! preg_match('/^[A-Za-z0-9_-]+$/', $uploadId)) {
            return 0;
        }

        $dir = storage_path('app/chunks/' . $uploadId);
        if (! is_dir($dir)) {
            return 0;
        }

        $bytes = 0;
        foreach (File::allFiles($dir) as $file) {
            $bytes += (int) $file->getSize();
        }
        File::deleteDirectory($dir);

        return $bytes;
    }
}
