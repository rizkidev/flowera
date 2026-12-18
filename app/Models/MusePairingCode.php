<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MusePairingCode extends Model
{
    protected $hidden = ['code_hash'];

    protected $fillable = [
        'code_hash',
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
