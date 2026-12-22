<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\TokenUsage;
use App\Models\User;
use App\Services\MessageAlbum;
use App\Services\MessageMentions;
use App\Services\MessageReceipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class BootstrapController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $settings = $user->getOrCreateSettings();

        $conversations = $user->conversations()->when(! $user->isGlobalAdmin(), fn ($q) => $q->where('conversations.workspace_id', $user->workspace_id))
            ->with(['participants', 'latestMessage.sender'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('conversations.updated_at')
            ->take(100)
            ->get();

        foreach ($conversations as $conv) {
            if ((int) $conv->pivot->unread_count > 0) {
                MessageReceipts::acknowledgeDelivered($conv, $user);
            }
        }

        $formattedConversations = $conversations->map(function (Conversation $conv) use ($user) {
            $lastMsg = $conv->latestMessage;
            $lastTime = $lastMsg?->created_at?->isToday()
                ? $lastMsg->created_at->format('H.i')
                : ($lastMsg?->created_at?->isYesterday() ? 'Kemarin' : ($lastMsg?->created_at?->format('d/m') ?? ''));

            $preview = 'Belum ada pesan';
            if ($lastMsg) {
                $prefix = ($conv->isGroup() && $lastMsg->sender_id !== $user->id)
                    ? explode(' ', $lastMsg->sender->name)[0] . ': '
                    : '';
                $preview = $prefix . ($lastMsg->body ?? ($lastMsg->attachment_name ? '📎 ' . $lastMsg->attachment_name : 'Mulai obrolan'));
            }

            return [
                'id' => $conv->id,
                'name' => $conv->displayNameFor($user->id),
                'initials' => $conv->displayInitialsFor($user->id),
                'avatar_url' => $conv->displayAvatarUrlFor($user->id),
                'avatar_user_id' => $conv->displayAvatarUserIdFor($user->id),
                'avatar_state' => $conv->displayAvatarStateFor($user->id),
                'avatar_animations' => $conv->displayAvatarAnimationsFor($user->id),
                'is_group' => $conv->isGroup(),
                'last_time' => $lastTime,
                'preview' => $preview,
                'last_message_id' => $lastMsg?->id,
                'last_sender_id' => $lastMsg?->sender_id,
                'last_receipt_state' => $lastMsg ? MessageReceipts::state($lastMsg) : null,
                'unread_count' => (int) $conv->pivot->unread_count,
                'mention_unread_count' => (int) ($conv->pivot->mention_unread_count ?? 0),
                'is_muted' => (bool) $conv->pivot->is_muted,
                'is_favorite' => (bool) $conv->pivot->is_favorite,
                'is_archived' => (bool) $conv->pivot->is_archived,
            ];
        })->values();

        $latestConv = $conversations->first(fn (Conversation $c) => ! $c->pivot->is_archived);
        $latestMessages = [];
        if ($latestConv) {
            $latestMessages = $latestConv->messages()
                ->with(['sender', 'replyTo.sender', 'mentionedUsers'])
                ->reorder('id', 'desc')
                ->take(50)
                ->get()
                ->reverse()
                ->map(fn (Message $m) => [
                    'id' => $m->id,
                    'sender_id' => $m->sender_id,
                    'sender_name' => $m->sender?->name,
                    'sender_initials' => $m->sender?->initials,
                    'sender_avatar_url' => $m->sender?->avatar_url,
                    'sender_avatar_state' => $m->sender?->avatar_state,
                    'sender_avatar_animations' => $m->sender?->avatar_animation_urls,
                    'is_mine' => $m->sender_id === $user->id,
                    'body' => $m->body,
                    'attachment_url' => $m->attachment_path && ! $m->attachmentExpired() ? url('/media/' . $m->attachment_path) : null,
                    'attachment_name' => $m->attachment_name,
                    'attachment_type' => $m->attachment_type,
                    ...\App\Services\AttachmentRetention::payload($m),
                    ...MessageAlbum::payload($m, fn (Message $s) => url('/media/' . $s->attachment_path)),
                    'reply_to_id' => $m->reply_to_id,
                    'reply_to' => $m->replyTo ? [
                        'id' => $m->replyTo->id,
                        'sender_id' => $m->replyTo->sender_id,
                        'sender_name' => $m->replyTo->sender_id === $user->id ? 'Anda' : $m->replyTo->sender?->name,
                        'body' => $m->replyTo->body ?? ($m->replyTo->attachment_name ?? 'Lampiran'),
                    ] : null,
                    'time' => $m->created_at->format('H.i'),
                    ...MessageReceipts::payload($m),
                    ...MessageMentions::payload($m, $user->id),
                ])->values();
        }

        // Latest report per worker only (SQL), never the full history.
        $tokenSummary = TokenUsage::latestPerWorker($user->isGlobalAdmin() ? null : $user->workspace_id)->map(fn (TokenUsage $u) => [
            'worker_id' => $u->worker_id,
            'worker_name' => $u->worker_name,
            'account_label' => $u->account_label,
            'plan' => $u->plan,
            'weekly_used_percent' => (float) $u->weekly_used_percent,
            'weekly_reset_at' => $u->weekly_reset_at?->toIso8601String(),
            'extra_tokens_used_percent' => $u->extra_tokens_used_percent !== null ? (float) $u->extra_tokens_used_percent : null,
            'extra_tokens_left' => $u->extra_tokens_left,
            'reported_at' => $u->reported_at?->toIso8601String(),
        ])->values();

        $contacts = User::visible()->sameWorkspaceAs($user)->where('id', '!=', $user->id)
            ->where('status', 'aktif')
            ->orderBy('name')
            ->take(200)
            ->get()
            ->map(fn (User $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'initials' => $c->initials,
                'avatar_url' => $c->avatar_url,
                'avatar_state' => $c->avatar_state,
                'avatar_animations' => $c->avatar_animation_urls,
                'division' => $c->division,
                'job_title' => $c->job_title,
                'is_online' => (bool) $c->is_online,
            ])->values();

        // Basic settings only; never ship secrets (PIN hash) to the phone cache.
        $basicSettings = collect($settings->toArray())
            ->except(['two_factor_pin', 'recovery_email'])
            ->all();

        $museWorkers = ($user->isAdmin() && Schema::hasTable('muse_workers'))
            ? MuseWorker::with('conversations:id,name')->when(! $user->isGlobalAdmin(), fn ($q) => $q->where('workspace_id', $user->workspace_id))->orderBy('name')->get()
            : collect();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'division' => $user->division,
                'job_title' => $user->job_title,
                'role' => $user->role,
                'is_admin' => $user->isAdmin(),
                'initials' => $user->initials,
                'avatar_url' => $user->avatar_url,
                'avatar_state' => $user->avatar_state,
                'avatar_animations' => $user->avatar_animation_urls,
            ],
            'settings' => $basicSettings,
            'contacts' => $contacts,
            'generated_at' => now()->toIso8601String(),
            'conversations' => $formattedConversations,
            'latest_conversation' => $latestConv ? [
                'id' => $latestConv->id,
                'messages' => $latestMessages,
            ] : null,
            'groups' => $formattedConversations->where('is_group', true)->values(),
            'token_tracker' => $tokenSummary,
            'muse_workers' => $museWorkers,
        ]);
    }
}
