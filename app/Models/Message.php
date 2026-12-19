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

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'delivered_at' => 'datetime',
            'deleted_for_everyone_at' => 'datetime',
            'mention_all' => 'boolean',
        ];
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
