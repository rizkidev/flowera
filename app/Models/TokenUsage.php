<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TokenUsage extends Model
{
    protected $fillable = [
        'worker_name',
        'account_label',
        'plan',
        'weekly_used_percent',
        'weekly_reset_at',
        'extra_tokens_used_percent',
        'extra_tokens_left',
        'note',
        'reported_at',
    ];

    protected function casts(): array
    {
        return [
            'weekly_used_percent' => 'float',
            'weekly_reset_at' => 'datetime',
            'extra_tokens_used_percent' => 'float',
            'extra_tokens_left' => 'integer',
            'reported_at' => 'datetime',
        ];
    }
}
