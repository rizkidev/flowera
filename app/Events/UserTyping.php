<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserTyping implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  int[]  $recipientIds  other participants' user channels
     */
    public function __construct(
        public int $conversationId,
        public int $userId,
        public string $name,
        public bool $typing,
        private array $recipientIds = [],
    ) {}

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("conversation.{$this->conversationId}")];
        foreach (array_unique($this->recipientIds) as $uid) {
            $channels[] = new PrivateChannel("user.{$uid}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'user.typing';
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'user_id' => $this->userId,
            'name' => $this->name,
            'typing' => $this->typing,
        ];
    }
}
