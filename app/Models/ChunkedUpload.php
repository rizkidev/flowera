<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChunkedUpload extends Model
{
    protected $fillable = [
        'upload_id',
        'user_id',
        'conversation_id',
        'original_name',
        'mime_type',
        'total_size',
        'total_chunks',
        'received_chunks',
        'caption',
        'mentioned_user_ids',
        'mention_all',
        'reply_to_id',
        'album_id',
        'album_position',
        'album_total',
        'is_worker',
        'expires_at',
        'status',
        'message_id',
    ];

    protected function casts(): array
    {
        return [
            'received_chunks' => 'array',
            'mentioned_user_ids' => 'array',
            'mention_all' => 'boolean',
            'is_worker' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }
}
