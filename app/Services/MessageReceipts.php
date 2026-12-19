<?php

namespace App\Services;

use App\Events\MessagesDelivered;
use App\Events\MessagesRead;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp-style receipt state for a message:
 *   sent      (one grey tick)   stored on the server only
 *   delivered (two grey ticks)  reached a recipient device
 *   read      (two blue ticks)  opened by a recipient
 *
 * Groups use a first-recipient rule: delivered_at/read_at are set
 * when the first other participant's device acknowledges/opens,
 * matching the single read_at column Flowera already had. Private
 * chats (the main Pak Riza <-> Anto case) are exact.
 */
class MessageReceipts
{
    public static function state(Message $message): string
    {
        if ($message->read_at) {
            return 'read';
        }
        if (self::hasDeliveredColumn() && $message->delivered_at) {
            return 'delivered';
        }

        return 'sent';
    }

    public static function payload(Message $message): array
    {
        $deliveredAt = self::hasDeliveredColumn() ? $message->delivered_at : null;

        return [
            'is_delivered' => $deliveredAt !== null || $message->read_at !== null,
            'is_read' => $message->read_at !== null,
            'delivered_at' => $deliveredAt?->toIso8601String(),
            'read_at' => $message->read_at?->toIso8601String(),
            'receipt_state' => self::state($message),
        ];
    }

    /**
     * A recipient who is online when the message is broadcast has a
     * connected device receiving it, so it counts as delivered.
     */
    public static function markDeliveredIfRecipientOnline(Conversation $conversation, Message $message): void
    {
        if (! self::hasDeliveredColumn() || $message->delivered_at || $message->read_at) {
            return;
        }

        $cutoff = WorkerPresence::cutoff();
        $recipientOnline = $conversation->participants()
            ->where('users.id', '!=', $message->sender_id)
            ->where(function ($q) use ($cutoff) {
                $q->where('users.last_seen_at', '>=', $cutoff)
                    ->orWhereExists(function ($sub) use ($cutoff) {
                        $sub->selectRaw('1')->from('muse_workers')
                            ->whereColumn('muse_workers.flowera_user_id', 'users.id')
                            ->where('muse_workers.status', 'approved')
                            ->where('muse_workers.last_seen_at', '>=', $cutoff);
                    });
            })
            ->exists();

        if ($recipientOnline) {
            $message->forceFill(['delivered_at' => now()])->save();
        }
    }

    /**
     * Recipient device acknowledged receiving messages (realtime
     * event, poll, or list/bootstrap load). Fills delivered_at and
     * notifies the senders so their ticks turn into two grey ticks
     * without reload. Returns how many messages changed.
     */
    public static function acknowledgeDelivered(Conversation $conversation, User $recipient, ?int $lastMessageId = null): int
    {
        if (! self::hasDeliveredColumn()) {
            return 0;
        }

        $query = $conversation->messages()
            ->where('sender_id', '!=', $recipient->id)
            ->whereNull('delivered_at');
        if ($lastMessageId) {
            $query->where('id', '<=', $lastMessageId);
        }

        $senderIds = (clone $query)->distinct()->pluck('sender_id')
            ->map(fn ($id) => (int) $id)->all();
        if ($senderIds === []) {
            return 0;
        }

        $now = now();
        $updated = $query->update(['delivered_at' => $now]);

        if ($updated > 0) {
            try {
                broadcast(new MessagesDelivered(
                    $conversation->id,
                    $recipient->id,
                    $now->toIso8601String(),
                    $lastMessageId,
                    $senderIds,
                ))->toOthers();
            } catch (\Throwable $e) {
            }
        }

        return $updated;
    }

    /**
     * Recipient opened the room: clear unread, fill read_at (and
     * delivered_at for anything not yet marked), and notify senders
     * so ticks turn blue realtime, including in the chat list.
     */
    public static function markRead(Conversation $conversation, User $reader): int
    {
        $values = ['unread_count' => 0, 'last_read_at' => now()];
        if (Schema::hasColumn('conversation_participants', 'mention_unread_count')) {
            $values['mention_unread_count'] = 0;
        }
        $conversation->participantRecords()
            ->where('user_id', $reader->id)
            ->update($values);

        $query = $conversation->messages()
            ->where('sender_id', '!=', $reader->id)
            ->whereNull('read_at');

        $now = now();
        $values = ['read_at' => $now];
        $updated = $query->update($values);

        if (self::hasDeliveredColumn()) {
            $conversation->messages()
                ->where('sender_id', '!=', $reader->id)
                ->whereNull('delivered_at')
                ->update(['delivered_at' => $now]);
        }

        if ($updated > 0) {
            $participantIds = $conversation->participants()->pluck('users.id')
                ->map(fn ($id) => (int) $id)->all();
            try {
                broadcast(new MessagesRead(
                    $conversation->id,
                    $reader->id,
                    $now->toIso8601String(),
                    $participantIds,
                ))->toOthers();
            } catch (\Throwable $e) {
            }
        }

        return $updated;
    }

    private static function hasDeliveredColumn(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('messages', 'delivered_at');
    }
}
