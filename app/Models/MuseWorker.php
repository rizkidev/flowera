<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Services\WorkerPresence;

class MuseWorker extends Model
{
    protected $fillable = [
        'workspace_id',
        'owner_user_id',
        'name',
        'role',
        'flowera_user_id',
        'account_label',
        'report_token_hash',
        'status',
        'last_seen_at',
    ];

    protected $hidden = [
        'report_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo { return $this->belongsTo(Workspace::class); }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'flowera_user_id');
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'muse_worker_conversations')
            ->withPivot('is_disabled')
            ->wherePivot('is_disabled', false)
            ->withTimestamps();
    }

    public function allConversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'muse_worker_conversations')
            ->withPivot('is_disabled')
            ->withTimestamps();
    }

    /** Online while listener/API activity is within the window. */
    public function getIsOnlineAttribute(): bool
    {
        return WorkerPresence::workerIsOnline($this);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }
}
