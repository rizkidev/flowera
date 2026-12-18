<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\PushSubscription;
use App\Models\User;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushService
{
    public function sendNewMessageNotification(Conversation $conversation, Message $message, User $sender): void
    {
        $publicKey = config('webpush.vapid.public_key');
        $privateKey = config('webpush.vapid.private_key');

        if (empty($publicKey) || empty($privateKey)) {
            return;
        }

        // Recipient user IDs: in conversation, not sender, not muted
        $recipientIds = $conversation->participantRecords()
            ->where('user_id', '!=', $sender->id)
            ->where('is_muted', false)
            ->pluck('user_id');

        if ($recipientIds->isEmpty()) {
            return;
        }

        $subscriptions = PushSubscription::whereIn('user_id', $recipientIds)
            ->whereHas('user.settings', fn ($q) => $q->where('popup_notifications', true))
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('webpush.vapid.subject', 'mailto:admin@flowera.id'),
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ]);

            $title = $conversation->isGroup()
                ? "{$sender->name} • {$conversation->name}"
                : $sender->name;

            $body = $message->body ?: ($message->attachment_name ? "📎 {$message->attachment_name}" : 'Pesan baru');

            $payload = json_encode([
                'title' => $title,
                'body' => mb_strimwidth($body, 0, 140, '...'),
                'icon' => '/images/icon.png',
                'badge' => '/images/icon.png',
                'url' => "/chat/{$conversation->id}",
                'conversation_id' => $conversation->id,
            ]);

            foreach ($subscriptions as $sub) {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $sub->endpoint,
                        'publicKey' => $sub->public_key,
                        'authToken' => $sub->auth_token,
                        'contentEncoding' => $sub->content_encoding ?: 'aesgcm',
                    ]),
                    $payload
                );
            }

            foreach ($webPush->flush() as $report) {
                if (! $report->isSuccess() && $report->isSubscriptionExpired()) {
                    PushSubscription::where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
