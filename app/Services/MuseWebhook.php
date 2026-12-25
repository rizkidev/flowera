<?php

namespace App\Services;

use App\Jobs\SendMuseWebhook;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class MuseWebhook
{
    public static function messageCreated(Message $message, Conversation $conversation, User $sender): void
    {
        $url = config('muse-webhook.url');
        $secret = config('muse-webhook.secret');

        if (empty($url) || empty($secret)) {
            return;
        }

        if (! Schema::hasTable('muse_workers')) {
            return;
        }

        $approvedWorkers = MuseWorker::where('status', 'approved')->where('workspace_id', $conversation->workspace_id)
            ->with('conversations:id')
            ->get();

        if ($approvedWorkers->isEmpty()) {
            return;
        }

        // Auto-register private conversation for any approved worker who is a participant (unless disabled by admin)
        if (! $conversation->isGroup()) {
            $participantIds = $conversation->participants()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
            foreach ($approvedWorkers as $worker) {
                if (in_array((int) $worker->flowera_user_id, $participantIds, true)) {
                    $exists = $worker->allConversations()->where('conversations.id', $conversation->id)->exists();
                    if (! $exists) {
                        $worker->allConversations()->attach($conversation->id, ['is_disabled' => false]);
                        $worker->load('conversations:id');
                    }
                }
            }
        }

        $allowedConversations = $approvedWorkers
            ->flatMap(fn (MuseWorker $w) => $w->conversations->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        if (! in_array((int) $conversation->id, $allowedConversations, true)) {
            return;
        }

        // Do NOT ignore worker senders: other workers must wake for
        // AI-to-AI messages. Each listener filters its own sender_id.

        $message->loadMissing(['replyTo.sender']);

        $payload = [
            'event' => 'message.created',
            'sent_at' => now()->toIso8601String(),
            'conversation' => [
                'id' => $conversation->id,
                'title' => $conversation->isGroup()
                    ? ($conversation->name ?? 'Grup FlowEra')
                    : $sender->name,
                'is_group' => $conversation->isGroup(),
                'workspace_id' => $conversation->workspace_id,
            ],
            'message' => [
                'id' => $message->id,
                'sender_id' => $sender->id,
                'sender_name' => $sender->name,
                'sender_role' => $sender->role,
                'sender_is_founder' => $sender->role === 'founder',
                'body' => $message->body,
                'attachment_url' => $message->attachment_path && ! $message->attachmentExpired() ? url("/api/worker/conversations/{$conversation->id}/messages/{$message->id}/attachment") : null,
                'attachment_name' => $message->attachment_name,
                'attachment_type' => $message->attachment_type,
                ...AttachmentRetention::payload($message),
                ...MessageAlbum::payload($message, fn (Message $s) => url("/api/worker/conversations/{$conversation->id}/messages/{$s->id}/attachment")),
                'reply_to_id' => $message->reply_to_id,
                'reply_to' => $message->replyTo ? [
                    'id' => $message->replyTo->id,
                    'sender_id' => $message->replyTo->sender_id,
                    'sender_name' => $message->replyTo->sender?->name,
                    'body' => $message->replyTo->body ?? ($message->replyTo->attachment_name ?? 'Lampiran'),
                ] : null,
                'created_at' => $message->created_at?->toIso8601String() ?? now()->toIso8601String(),
                ...\App\Services\MessageMentions::payload($message),
            ],
        ];

        SendMuseWebhook::dispatchAfterResponse($payload);
    }

    /**
     * Wake Anto's listener for a new live-chat support message.
     * Event type support_message; receiver stores ID-only fields.
     * Support content itself is read via the worker admin API.
     */
    public static function supportMessageCreated(SupportTicket $ticket, SupportMessage $message): void
    {
        $url = config('muse-webhook.url');
        $secret = config('muse-webhook.secret');
        if (empty($url) || empty($secret)) {
            return;
        }
        SendMuseWebhook::dispatchAfterResponse([
            'event' => 'support_message',
            'sent_at' => now()->toIso8601String(),
            'support' => [
                'ticket_id' => $ticket->id,
                'message_id' => $message->id,
                'sender_id' => $message->sender_id,
                'sender_type' => $message->sender_type,
                'workspace_id' => $ticket->workspace_id,
                'assigned_agent_id' => $ticket->assigned_agent_id,
                'status' => $ticket->status,
            ],
        ]);
    }
}
