<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Services\WorkerPresence;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Tombstone sender that inherits group messages of deleted
     *  users. Kept in the database so group history survives, but
     *  hidden from every user list, count, contact and picker. */
    public const DELETED_USER_EMAIL = 'deleted-user@flowera.invalid';

    /** Animated-avatar states, mirroring Muse's avatar variants. */
    public const AVATAR_STATES = ['idle', 'working', 'building', 'waking', 'milestone'];

    public const AVATAR_STATE_LABELS = [
        'idle' => 'Diam',
        'working' => 'Bekerja',
        'building' => 'Membuat sesuatu',
        'waking' => 'Bangun',
        'milestone' => 'Merayakan pencapaian',
    ];

    protected $fillable = [
        'workspace_id',
        'google_id',
        'name',
        'email',
        'password',
        'division',
        'job_title',
        'bio',
        'avatar_path',
        'avatar_animations',
        'avatar_state',
        'role',
        'status',
        'is_online',
        'last_seen_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_online' => 'boolean',
            'last_seen_at' => 'datetime',
            'avatar_animations' => 'array',
        ];
    }

    /** Exclude the Pengguna Terhapus tombstone from lists/counts. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('email', '!=', self::DELETED_USER_EMAIL);
    }

    public function isDeletedTombstone(): bool
    {
        return $this->email === self::DELETED_USER_EMAIL;
    }

    /** Current animated-avatar state; unknown/missing values read as idle. */
    public function getAvatarStateAttribute(): string
    {
        $state = $this->attributes['avatar_state'] ?? null;

        return in_array($state, self::AVATAR_STATES, true) ? $state : 'idle';
    }

    public function getAvatarStateLabelAttribute(): string
    {
        return self::AVATAR_STATE_LABELS[$this->avatar_state] ?? 'Diam';
    }

    /** Stored animation path for one state, or null when not uploaded. */
    public function avatarAnimationPath(string $state): ?string
    {
        $animations = is_array($this->avatar_animations) ? $this->avatar_animations : [];
        $path = $animations[$state] ?? null;

        return is_string($path) && $path !== '' ? $path : null;
    }

    /** Public URL of one state's animation, or null when not uploaded. */
    public function avatarAnimationUrl(string $state): ?string
    {
        $path = $this->avatarAnimationPath($state);

        return $path ? url('/media/' . ltrim($path, '/')) : null;
    }

    /** Map of every state to its animation URL (null when missing). */
    public function getAvatarAnimationUrlsAttribute(): array
    {
        $urls = [];
        foreach (self::AVATAR_STATES as $state) {
            $urls[$state] = $this->avatarAnimationUrl($state);
        }

        return $urls;
    }

    /** Avatar served through the authenticated /media route; the
     *  original file is used as-is so animated WebP/GIF keep moving.
     *  Returns the animation for the current avatar_state when one
     *  is uploaded, else the idle animation, else avatar_path. */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatarAnimationUrl($this->avatar_state)
            ?? $this->avatarAnimationUrl('idle')
            ?? ($this->avatar_path ? url('/media/' . ltrim($this->avatar_path, '/')) : null);
    }

    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        if (count($parts) >= 2) {
            return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
        }

        return strtoupper(mb_substr($this->name, 0, 2));
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'super_admin' => 'Super Admin',
            'co_admin' => 'Co-Admin',
            'founder' => 'Founder',
            'admin_divisi' => 'Admin Divisi',
            'tamu' => 'Tamu',
            'staff' => 'Staff',
            default => Role::where('slug', $this->role)->value('name') ?? ucwords(str_replace('_', ' ', $this->role)),
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'aktif' => 'Aktif',
            'suspended' => 'Suspended',
            default => 'Pending',
        };
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** Founder/super/co-admin keep global access (Anto must not break). */
    public function isGlobalAdmin(): bool
    {
        return in_array(strtolower((string) $this->role), ['founder', 'super_admin', 'co_admin'], true);
    }

    public function scopeSameWorkspaceAs(Builder $query, User $viewer): Builder
    {
        return $viewer->isGlobalAdmin() ? $query : $query->where('workspace_id', $viewer->workspace_id);
    }

    public function canAccessUser(User $target): bool
    {
        return $this->isGlobalAdmin() || ($this->workspace_id && (int) $this->workspace_id === (int) $target->workspace_id);
    }

    public function ensureWorkspace(): Workspace
    {
        if ($this->workspace_id && $this->workspace) return $this->workspace;
        $workspace = Workspace::create([
            'name' => 'Workspace ' . $this->name,
            'slug' => 'ws-' . $this->id . '-' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)),
            'owner_user_id' => $this->id,
        ]);
        $this->forceFill(['workspace_id' => $workspace->id])->save();
        return $workspace;
    }

    public function isAdmin(): bool
    {
        $role = strtolower((string) $this->role);

        // co_admin = full admin access (granted to Anto General
        // Manager by Pak Riza) so he can help via chat.
        return in_array($role, ['founder', 'super_admin', 'co_admin', 'admin_divisi', 'admin'], true);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class);
    }

    public function museWorker(): HasOne
    {
        return $this->hasOne(MuseWorker::class, 'flowera_user_id');
    }

    /** Newest presence across web activity and worker API activity. */
    public function getPresenceLastSeenAtAttribute(): ?CarbonInterface
    {
        return WorkerPresence::latestSeenAt($this);
    }

    /**
     * Online means seen within the presence window, from either a
     * web session or the worker API/listener heartbeat. The stored
     * is_online flag alone goes stale for AI workers who never open
     * a browser, so it is not trusted by itself.
     */
    public function getIsOnlineAttribute(): bool
    {
        return WorkerPresence::userIsOnline($this);
    }

    /** Last seen shown in UI/payloads: newest user/worker activity. */
    public function getLastSeenAtAttribute(): ?CarbonInterface
    {
        return WorkerPresence::latestSeenAt($this);
    }

    public function getOrCreateSettings(): UserSetting
    {
        return $this->settings()->firstOrCreate(['user_id' => $this->id]);
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot(['role', 'is_muted', 'is_archived', 'is_favorite', 'unread_count', 'mention_unread_count', 'last_read_at', 'joined_at'])
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function linkedDevices(): HasMany
    {
        return $this->hasMany(LinkedDevice::class);
    }

    public function blockedUsers(): HasMany
    {
        return $this->hasMany(BlockedUser::class, 'user_id');
    }

    public function hasBlocked(int $targetUserId): bool
    {
        return $this->blockedUsers()->where('blocked_user_id', $targetUserId)->exists();
    }

    public function starredMessages(): BelongsToMany
    {
        return $this->belongsToMany(Message::class, 'message_stars')->withTimestamps();
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }
}
