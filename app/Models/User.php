<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'division',
        'job_title',
        'bio',
        'avatar_path',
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
        ];
    }

    /** Avatar served through the authenticated /media route; the
     *  original file is used as-is so animated WebP/GIF keep moving. */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? url('/media/' . ltrim($this->avatar_path, '/')) : null;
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

    public function getOrCreateSettings(): UserSetting
    {
        return $this->settings()->firstOrCreate(['user_id' => $this->id]);
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot(['role', 'is_muted', 'is_archived', 'is_favorite', 'unread_count', 'last_read_at', 'joined_at'])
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
