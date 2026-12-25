<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends Model
{
    protected $fillable = [
        'conversation_id',
        'sender_id',
        'reply_to_id',
        'client_message_id',
        'body',
        'mention_all',
        'attachment_path',
        'attachment_name',
        'attachment_type',
        'attachment_size',
        'album_id',
        'album_position',
        'read_at',
        'delivered_at',
        'deleted_for_everyone_at',
    ];

    /**
     * Stored attachment_type, repaired at read time: rows saved
     * before AttachmentMime existed may hold application/octet-stream
     * for a WebP the hosting detector did not know, which rendered
     * as a download-only document. Falling back to the original
     * extension makes those messages display inline again.
     */
    public function getAttachmentTypeAttribute($value): ?string
    {
        if ($value === null && ! $this->attachment_name) {
            return null;
        }

        return \App\Services\AttachmentMime::normalize($value, $this->attachment_name);
    }

    /** Shared chat files expire 7 days after the message was sent. */
    public function attachmentExpired(): bool
    {
        return \App\Services\AttachmentRetention::isExpired($this);
    }

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'delivered_at' => 'datetime',
            'deleted_for_everyone_at' => 'datetime',
            'mention_all' => 'boolean',
        ];
    }

    public static function openAiResultRequestId(?string $body): ?string
    {
        if (! $body || ! preg_match('/^\[FLOWERA-OPENAI-RESULT request_id=([A-Za-z0-9_-]+)\]/', ltrim($body), $m)) {
            return null;
        }
        return $m[1];
    }

    public static function existingOpenAiResult(int $conversationId, int $senderId, ?string $body): ?self
    {
        $requestId = self::openAiResultRequestId($body);
        if (! $requestId) return null;
        return static::where('conversation_id', $conversationId)
            ->where('sender_id', $senderId)
            ->where('body', 'like', "[FLOWERA-OPENAI-RESULT request_id={$requestId}]%")
            ->orderBy('id')->with(['sender','replyTo.sender'])->first();
    }

    protected static function booted(): void
    {
        static::creating(function (self $message) {
            $requestId = self::openAiResultRequestId($message->body);
            if ($requestId && \Illuminate\Support\Facades\Schema::hasColumn('messages','client_message_id')) {
                // Unique sender+client_message_id makes concurrent duplicate
                // listener replies collide instead of both being stored.
                $message->client_message_id = 'flowera-openai-result-' . $requestId;
            }
        });
    }

    /** Existing message for an idempotency key, or null. Safe pre-migration. */
    public static function existingForClientId(int $senderId, ?string $clientMessageId): ?self
    {
        if (! $clientMessageId || ! \Illuminate\Support\Facades\Schema::hasColumn('messages', 'client_message_id')) {
            return null;
        }

        return static::where('sender_id', $senderId)
            ->where('client_message_id', $clientMessageId)
            ->with(['sender', 'replyTo.sender'])
            ->first();
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'reply_to_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Message::class, 'reply_to_id');
    }

    public function mentions(): HasMany
    {
        return $this->hasMany(MessageMention::class);
    }

    public function mentionedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'message_mentions')
            ->withPivot('created_at');
    }

    public function starredBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'message_stars')->withTimestamps();
    }
}
