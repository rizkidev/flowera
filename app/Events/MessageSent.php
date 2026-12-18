<?php

namespace App\Events;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $payload;

    /** @var int[] */
    private array $recipientIds;

    private int $conversationId;

    public function __construct(Conversation $conversation, Message $message, array $formattedMessage)
    {
        $this->conversationId = $conversation->id;
        $this->recipientIds = $conversation->participants()->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        $previewText = $formattedMessage['body']
            ?? ($formattedMessage['attachment_name'] ? '📎 ' . $formattedMessage['attachment_name'] : 'Lampiran');

        $this->payload = [
            'conversation_id' => $conversation->id,
            'is_group' => $conversation->isGroup(),
            'message' => $formattedMessage,
            'conversation_preview' => [
                'last_time' => $formattedMessage['time'],
                'preview' => $conversation->isGroup()
                    ? explode(' ', $formattedMessage['sender_name'])[0] . ': ' . $previewText
                    : $previewText,
                'sender_id' => $formattedMessage['sender_id'],
            ],
        ];
    }

    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel("conversation.{$this->conversationId}"),
        ];

        foreach ($this->recipientIds as $uid) {
            $channels[] = new PrivateChannel("user.{$uid}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
