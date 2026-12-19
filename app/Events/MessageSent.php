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
                'message_id' => $formattedMessage['id'],
                'receipt_state' => $formattedMessage['receipt_state'] ?? 'sent',
                'mentioned_user_ids' => $formattedMessage['mentioned_user_ids'] ?? [],
                'mention_all' => (bool) ($formattedMessage['mention_all'] ?? false),
                'reply_to_sender_id' => $formattedMessage['reply_to_sender_id'] ?? null,
                'album_id' => $formattedMessage['album_id'] ?? null,
                'album_position' => $formattedMessage['album_position'] ?? null,
            ],
        ];
    }

    public function broadcastOn(): array
    {
        // One channel per recipient user only. The payload carries the
        // full message + list preview, so clients update both the open
        // room and the chat list from this single event (previously the
        // same payload was sent twice: conversation + every user).
        return array_map(
            fn (int $uid) => new PrivateChannel("user.{$uid}"),
            $this->recipientIds
        );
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
