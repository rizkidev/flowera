<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MusePairingCode extends Model
{
    protected $fillable = [
        'code',
        'name',
        'role',
        'account_label',
        'conversation_ids',
        'created_by',
        'expires_at',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'conversation_ids' => 'array',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
