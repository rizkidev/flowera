<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessagesDelivered implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  int[]  $recipientIds  user channels to notify (the senders)
     */
    public function __construct(
        public int $conversationId,
        public int $recipientId,
        public string $deliveredAt,
        public ?int $lastMessageId = null,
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
        return 'messages.delivered';
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'recipient_id' => $this->recipientId,
            'delivered_at' => $this->deliveredAt,
            'last_message_id' => $this->lastMessageId,
        ];
    }
}
