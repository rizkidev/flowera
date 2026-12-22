<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    protected $fillable = [
        'workspace_id',
        'type',
        'name',
        'description',
        'avatar_path',
        'created_by',
        'disappearing_timer',
        'members_can_send',
        'is_encrypted',
        'last_message_at',
        'private_pair_key',
    ];

    protected function casts(): array
    {
        return [
            'members_can_send' => 'boolean',
            'is_encrypted' => 'boolean',
            'last_message_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo { return $this->belongsTo(Workspace::class); }
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants')
            ->withPivot(['role', 'is_muted', 'is_archived', 'is_favorite', 'unread_count', 'mention_unread_count', 'last_read_at', 'joined_at'])
            ->withTimestamps();
    }

    public function participantRecords(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('created_at');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public static function privatePairKey(int $a, int $b): string
    {
        return min($a, $b) . ':' . max($a, $b);
    }

    public function isGroup(): bool
    {
        return $this->type === 'group';
    }

    public function otherParticipant(int $currentUserId): ?User
    {
        if ($this->isGroup()) {
            return null;
        }

        return $this->participants->firstWhere('id', '!=', $currentUserId);
    }

    public function displayNameFor(int $currentUserId): string
    {
        if ($this->isGroup()) {
            return $this->name ?? 'Grup Flow Era';
        }

        return $this->otherParticipant($currentUserId)?->name ?? 'Obrolan Pribadi';
    }

    /** Group avatar if set, otherwise the other participant's avatar
     *  for private chats. Null means: render initials. */
    public function displayAvatarUrlFor(int $currentUserId): ?string
    {
        if ($this->isGroup()) {
            return $this->avatar_path ? url('/media/' . ltrim($this->avatar_path, '/')) : null;
        }

        return $this->otherParticipant($currentUserId)?->avatar_url;
    }

    /** Whose avatar a private chat shows (null for groups), so the
     *  frontend can tag it for realtime avatar-state swaps. */
    public function displayAvatarUserIdFor(int $currentUserId): ?int
    {
        return $this->isGroup() ? null : $this->otherParticipant($currentUserId)?->id;
    }

    public function displayAvatarStateFor(int $currentUserId): ?string
    {
        return $this->isGroup() ? null : $this->otherParticipant($currentUserId)?->avatar_state;
    }

    public function displayAvatarAnimationsFor(int $currentUserId): ?array
    {
        return $this->isGroup() ? null : $this->otherParticipant($currentUserId)?->avatar_animation_urls;
    }

    public function displayInitialsFor(int $currentUserId): string
    {
        if ($this->isGroup()) {
            $words = preg_split('/\s+/', trim($this->name ?? 'GP')) ?: [];
            if (count($words) >= 2) {
                return strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1));
            }
            return strtoupper(mb_substr($this->name ?? 'GP', 0, 2));
        }

        return $this->otherParticipant($currentUserId)?->initials ?? 'FL';
    }
}
