<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'actor_name',
        'action',
        'meta',
        'ip_address',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(?User $user, string $action, ?string $meta = null, ?string $ip = null): self
    {
        return self::create([
            'workspace_id' => $user?->workspace_id,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'action' => $action,
            'meta' => $meta,
            'ip_address' => $ip ?? request()?->ip(),
        ]);
    }
}
