<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A user's animated-avatar state changed (idle/working/building/
 * waking/milestone). Sent on each active user's private channel —
 * the same channel message.sent uses — so open chat pages swap
 * every avatar image of that user without a reload.
 */
class AvatarStateChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $payload;

    /** @var int[] */
    private array $recipientIds;

    public function __construct(User $user)
    {
        $this->recipientIds = User::where('status', 'aktif')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! in_array((int) $user->id, $this->recipientIds, true)) {
            $this->recipientIds[] = (int) $user->id;
        }

        $this->payload = [
            'user_id' => (int) $user->id,
            'avatar_state' => $user->avatar_state,
            'avatar_state_label' => $user->avatar_state_label,
            'avatar_url' => $user->avatar_url,
            'avatar_animations' => $user->avatar_animation_urls,
        ];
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
        return 'avatar.state';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
