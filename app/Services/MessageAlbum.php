<?php

namespace App\Services;

use App\Models\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp-style media albums. Messages sent together share an
 * album_id; every payload carries the full ordered attachment list
 * so clients render one grid bubble and merge later siblings into
 * it instead of appending separate bubbles.
 */
class MessageAlbum
{
    /** @var array<string, Collection> per-request sibling cache */
    private static array $cache = [];

    public static function hasAlbumColumns(): bool
    {
        return Schema::hasColumn('messages', 'album_id');
    }

    /** All messages of the album this message belongs to, in order. */
    public static function siblings(Message $message): Collection
    {
        if (! $message->album_id || ! static::hasAlbumColumns()) {
            return collect([$message]);
        }
        $key = $message->conversation_id . ':' . $message->album_id;
        // Refresh when a sibling created later in this same request
        // (multi-file send loop) is not in the cached set yet.
        if (! isset(static::$cache[$key])
            || ! static::$cache[$key]->contains('id', $message->id)) {
            static::$cache[$key] = Message::where('conversation_id', $message->conversation_id)
                ->where('album_id', $message->album_id)
                ->orderByRaw('COALESCE(album_position, 0)')
                ->orderBy('id')
                ->get();
        }

        return static::$cache[$key];
    }

    /**
     * Album fields for a message payload. $urlFor resolves the
     * download URL for a sibling (web /media vs worker API route).
     */
    public static function payload(Message $message, callable $urlFor): array
    {
        $all = static::siblings($message);
        $siblings = $all
            ->filter(fn (Message $m) => $m->attachment_path && ! $m->deleted_for_everyone_at
                && ! AttachmentRetention::isExpired($m))
            ->values();

        return [
            'album_id' => $message->album_id,
            'album_position' => $message->album_position !== null ? (int) $message->album_position : null,
            'album_count' => $siblings->count(),
            'album_expired_count' => $all
                ->filter(fn (Message $m) => AttachmentRetention::isExpired($m))
                ->count(),
            'album_attachments' => $siblings->map(fn (Message $m) => [
                'id' => $m->id,
                'url' => $urlFor($m),
                'name' => $m->attachment_name,
                'type' => $m->attachment_type,
                'size' => $m->attachment_size !== null ? (int) $m->attachment_size : null,
                'position' => $m->album_position !== null ? (int) $m->album_position : null,
            ])->all(),
        ];
    }
}
