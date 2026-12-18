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
        'reply_to_id',
        'is_worker',
        'expires_at',
        'status',
        'message_id',
    ];

    protected function casts(): array
    {
        return [
            'received_chunks' => 'array',
            'is_worker' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }
}
