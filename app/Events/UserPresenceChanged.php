<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A user/worker came online; sent on every active user's channel. */
class UserPresenceChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var int[] */
    private array $recipientIds;

    public function __construct(
        public User $user,
        public bool $isOnline,
        public ?string $lastSeenAt = null,
    ) {
        $this->recipientIds = User::where('status', 'aktif')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function broadcastOn(): array
    {
        return array_map(
            fn (int $uid) => new PrivateChannel("user.{$uid}"),
            $this->recipientIds
        );
    }

    public function broadcastAs(): string
    {
        return 'user.presence';
    }

    public function broadcastWith(): array
    {
        return [
            'user_id' => (int) $this->user->id,
            'is_online' => $this->isOnline,
            'last_seen_at' => $this->lastSeenAt,
        ];
    }
}
