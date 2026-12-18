<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationParticipant extends Model
{
    protected $fillable = [
        'conversation_id',
        'user_id',
        'role',
        'is_muted',
        'is_archived',
        'is_favorite',
        'unread_count',
        'mention_unread_count',
        'last_read_at',
        'joined_at',
        'cleared_before_message_id',
    ];

    protected function casts(): array
    {
        return [
            'is_muted' => 'boolean',
            'is_archived' => 'boolean',
            'is_favorite' => 'boolean',
            'last_read_at' => 'datetime',
            'joined_at' => 'datetime',
            'cleared_before_message_id' => 'integer',
            'mention_unread_count' => 'integer',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
