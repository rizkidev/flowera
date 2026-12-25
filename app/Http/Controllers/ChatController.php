<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Events\MessagesRead;
use App\Events\UserTyping;
use App\Services\MessageAlbum;
use App\Services\MessageMentions;
use App\Services\MessageReceipts;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChatController extends Controller
{
    public function index(Request $request, ?Conversation $conversation = null): View
    {
        $user = $request->user();
        $filter = $request->query('filter', 'all');
        if (! in_array($filter, ['all', 'unread', 'favorite', 'group', 'archived'], true)) {
            $filter = 'all';
        }
        $search = trim((string) $request->query('search', ''));

        $conversationsQuery = $user->conversations()->when(! $user->isGlobalAdmin(), fn ($q) => $q->where('conversations.workspace_id', $user->workspace_id))
            ->with(['participants', 'latestMessage.sender'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('conversations.updated_at');

        // Bounded list for the page; counts come from aggregate queries
        // so they stay correct beyond the page limit.
        $allConversations = $conversationsQuery->take(100)->get();
        $archivedCount = $user->conversations()->wherePivot('is_archived', true)->count();
        // Never trap the user in an empty archive: a stale
        // ?filter=archived URL (SPA cache / PWA history / accidental
        // tap on the archive row) with nothing archived showed
        // "Tidak ada obrolan ditemukan" on every open, so no chat
        // could be opened or sent from. Fall back to all chats.
        if ($filter === 'archived' && $archivedCount === 0) {
            $filter = 'all';
        }
        $totalUnreadCount = (int) \App\Models\ConversationParticipant::where('user_id', $user->id)->sum('unread_count');

        $filteredConversations = $allConversations->filter(function (Conversation $conv) use ($filter, $search, $user) {
            $isArchived = (bool) $conv->pivot->is_archived;

            if ($filter === 'archived') {
                if (! $isArchived) {
                    return false;
                }
            } else {
                if ($isArchived) {
                    return false;
                }
            }

            if ($filter === 'unread' && (int) $conv->pivot->unread_count === 0) {
                return false;
            }
            if ($filter === 'favorite' && ! $conv->pivot->is_favorite) {
                return false;
            }
            if ($filter === 'group' && ! $conv->isGroup()) {
                return false;
            }

            if ($search !== '') {
                $name = mb_strtolower($conv->displayNameFor($user->id));
                $lastBody = mb_strtolower($conv->latestMessage?->body ?? '');
                if (! str_contains($name, mb_strtolower($search)) && ! str_contains($lastBody, mb_strtolower($search))) {
                    return false;
                }
            }

            return true;
        })->values();

        // Active conversation
        $activeConversation = $conversation;
        if ($activeConversation) {
            abort_unless(
                $activeConversation->participants()->where('users.id', $user->id)->exists(),
                403
            );
        } elseif ($filteredConversations->isNotEmpty()) {
            $activeConversation = $filteredConversations->first();
        }

        $messages = collect();
        $activeParticipant = null;
        $isBlocked = false;

        if ($activeConversation) {
            $activeConversation->load(['participants', 'creator']);
            $activeParticipant = $activeConversation->participantRecords()
                ->where('user_id', $user->id)
                ->first();

            // Only the room route (/chat/{id}) means the user actually
            // opened this conversation. On the list route (/chat) the
            // first conversation is merely previewed in the desktop
            // pane / hidden on mobile, so its unread badge must stay.
            // A background prefetch of the room page (hover/touch/SPA
            // idle prefetch) is not the user opening the chat: it must
            // never clear the private/group unread badge or bold text.
            $isPrefetch = $request->boolean('peek')
                || $request->headers->has('X-Flowera-Prefetch')
                || str_contains(strtolower((string) $request->header('Sec-Purpose', '')), 'prefetch')
                || str_contains(strtolower((string) $request->header('Purpose', '')), 'prefetch');
            if ($conversation !== null && ! $isPrefetch && $activeParticipant && $activeParticipant->unread_count > 0) {
                MessageReceipts::markRead($activeConversation, $user);
                // Keep the already-loaded list item + nav total in sync.
                foreach ($filteredConversations as $listedConv) {
                    if ($listedConv->id === $activeConversation->id) {
                        $listedConv->pivot->unread_count = 0;
                        $listedConv->pivot->mention_unread_count = 0;
                    }
                }
                $totalUnreadCount = (int) \App\Models\ConversationParticipant::where('user_id', $user->id)->sum('unread_count');
            }

            $msgQuery = $activeConversation->messages()
                ->where('id', '>', $this->clearedBeforeId($activeParticipant))
                ->with(['sender', 'replyTo.sender', 'starredBy', 'mentionedUsers']);
            $chatSearch = trim((string) $request->query('chat_search', ''));
            if ($chatSearch !== '') {
                $msgQuery->where('body', 'like', '%' . $chatSearch . '%');
            }
            $messages = $msgQuery->reorder('id', 'desc')->take(40)->get()->reverse()->values();

            if (! $activeConversation->isGroup()) {
                $other = $activeConversation->otherParticipant($user->id);
                if ($other) {
                    $isBlocked = $user->hasBlocked($other->id) || $other->hasBlocked($user->id);
                }
            }
        }

        // Loading the chat list proves this device received the
        // previews: senders get two grey ticks, badges stay.
        foreach ($filteredConversations as $listedConv) {
            if ((int) $listedConv->pivot->unread_count > 0) {
                MessageReceipts::acknowledgeDelivered($listedConv, $user);
            }
        }

        $starredMessages = $user->starredMessages()
            ->with(['sender', 'conversation.participants'])
            ->latest('message_stars.created_at')
            ->take(20)
            ->get();

        $availableContacts = User::visible()->sameWorkspaceAs($user)->where('id', '!=', $user->id)
            ->where('status', 'aktif')
            ->orderBy('name')
            ->take(200)
            ->get();

        return view('chat.index', [
            'user' => $user,
            'settings' => $user->getOrCreateSettings(),
            'conversations' => $filteredConversations,
            'activeConversation' => $activeConversation,
            'activeParticipant' => $activeParticipant,
            'messages' => $messages,
            'filter' => $filter,
            'search' => $search,
            'archivedCount' => $archivedCount,
            'totalUnreadCount' => $totalUnreadCount,
            'availableContacts' => $availableContacts,
            'starredMessages' => $starredMessages,
            'isBlocked' => $isBlocked,
            'isRoomRoute' => $conversation !== null,
        ]);
    }

    public function showJson(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        abort_unless($participant !== null, 403);

        $conversation->load(['participants', 'creator']);

        // Prefetch (hover/touch) passes ?peek=1 and must not clear the
        // unread badge before the user actually opens the chat.
        if ($request->boolean('peek')) {
            // Prefetch still proves the device received the messages:
            // two grey ticks for the sender, badge stays for receiver.
            MessageReceipts::acknowledgeDelivered($conversation, $user);
        } elseif ($participant->unread_count > 0) {
            MessageReceipts::markRead($conversation, $user);
        }

        $messages = $conversation->messages()
            ->where('id', '>', $this->clearedBeforeId($participant))
            ->with(['sender', 'replyTo.sender', 'starredBy', 'mentionedUsers'])
            ->reorder('id', 'desc')
            ->take(40)
            ->get()
            ->reverse()
            ->values();

        $otherUser = $conversation->otherParticipant($user->id);
        $isBlocked = false;
        if (! $conversation->isGroup() && $otherUser) {
            $isBlocked = $user->hasBlocked($otherUser->id) || $otherUser->hasBlocked($user->id);
        }

        $onlineCount = $conversation->participants->where('is_online', true)->count();
        $subtitle = $conversation->isGroup()
            ? "{$conversation->participants->count()} anggota • {$onlineCount} online • klik info grup"
            : ($otherUser?->is_online
                ? 'online • klik info kontak'
                : 'terakhir dilihat ' . ($otherUser?->last_seen_at?->diffForHumans() ?? 'baru saja'));

        $headerLink = $conversation->isGroup()
            ? route('groups.show', $conversation)
            : ($otherUser ? route('contacts.show', $otherUser) : '#');

        return response()->json([
            'id' => $conversation->id,
            'is_group' => $conversation->isGroup(),
            'group_members' => $conversation->isGroup()
                ? $conversation->participants->where('id', '!=', $user->id)->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'initials' => $p->initials,
                    'avatar_url' => $p->avatar_url,
                    'avatar_state' => $p->avatar_state,
                    'avatar_animations' => $p->avatar_animation_urls,
                    'division' => $p->division,
                    'job_title' => $p->job_title,
                    'group_role' => $p->pivot->role ?? 'member',
                    'is_online' => (bool) $p->is_online,
                    'last_seen_label' => $p->last_seen_at?->diffForHumans(),
                ])->values()
                : [],
            'name' => $conversation->displayNameFor($user->id),
            'initials' => $conversation->displayInitialsFor($user->id),
            'avatar_url' => $conversation->displayAvatarUrlFor($user->id),
            'avatar_user_id' => $conversation->displayAvatarUserIdFor($user->id),
            'avatar_state' => $conversation->displayAvatarStateFor($user->id),
            'avatar_animations' => $conversation->displayAvatarAnimationsFor($user->id),
            'subtitle' => $subtitle,
            'is_online' => ! $conversation->isGroup() && ($otherUser?->is_online ?? false),
            'header_link' => $headerLink,
            'is_blocked' => $isBlocked,
            'can_send' => ! $isBlocked && (! $conversation->isGroup() || $conversation->members_can_send || $participant->role === 'admin'),
            'participant' => [
                'is_muted' => (bool) $participant->is_muted,
                'is_favorite' => (bool) $participant->is_favorite,
                'is_archived' => (bool) $participant->is_archived,
            ],
            'messages' => $messages->map(fn (Message $m) => $this->formatMessage($m, $user->id))->values(),
        ]);
    }

    public function startPrivate(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $currentUser = $request->user();
        $targetUser = User::findOrFail($data['user_id']);

        if (! $currentUser->canAccessUser($targetUser)) {
            abort(403, 'Pengguna berada di workspace lain.');
        }
        if ($targetUser->id === $currentUser->id) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Tidak bisa chat private dengan diri sendiri.'], 422);
            }
            return redirect()->route('chat.index');
        }

        $pairKey = Conversation::privatePairKey($currentUser->id, $targetUser->id);
        $existing = Conversation::where('type', 'private')
            ->where(function ($q) use ($pairKey, $currentUser, $targetUser) {
                $q->where('private_pair_key', $pairKey)
                    ->orWhere(function ($legacy) use ($currentUser, $targetUser) {
                        $legacy->whereNull('private_pair_key')
                            ->whereHas('participants', fn ($p) => $p->where('users.id', $currentUser->id))
                            ->whereHas('participants', fn ($p) => $p->where('users.id', $targetUser->id));
                    });
            })
            ->orderBy('id')
            ->first();

        if ($existing) {
            $existing->participantRecords()
                ->where('user_id', $currentUser->id)
                ->update(['is_archived' => false]);
            $this->registerWorkerParticipants($existing, [$currentUser->id, $targetUser->id]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true, 'created' => false,
                    'conversation_id' => $existing->id,
                    'url' => route('chat.show', $existing),
                ]);
            }
            return redirect()->route('chat.show', $existing);
        }

        $conversation = Conversation::create([
            'workspace_id' => $currentUser->workspace_id,
            'type' => 'private',
            'private_pair_key' => $pairKey,
            'created_by' => $currentUser->id,
            'disappearing_timer' => $currentUser->getOrCreateSettings()->default_disappearing_timer ?? 'off',
            'last_message_at' => now(),
        ]);

        $conversation->participants()->attach([
            $currentUser->id => ['role' => 'member', 'joined_at' => now()],
            $targetUser->id => ['role' => 'member', 'joined_at' => now()],
        ]);

        $this->registerWorkerParticipants($conversation, [$currentUser->id, $targetUser->id]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true, 'created' => true,
                'conversation_id' => $conversation->id,
                'url' => route('chat.show', $conversation),
            ], 201);
        }
        return redirect()->route('chat.show', $conversation);
    }

    /** Auto-register a private conversation as a task for any approved
     *  Muse worker taking part, so the worker can reply right away. */
    private function registerWorkerParticipants(Conversation $conversation, array $userIds): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('muse_workers')) {
            return;
        }
        $workers = \App\Models\MuseWorker::where('status', 'approved')->where('workspace_id', $conversation->workspace_id)
            ->whereIn('flowera_user_id', $userIds)
            ->get();
        foreach ($workers as $worker) {
            if (! $worker->allConversations()->where('conversations.id', $conversation->id)->exists()) {
                $worker->allConversations()->attach($conversation->id, ['is_disabled' => false]);
            }
        }
    }

    public function sendMessage(Request $request, Conversation $conversation): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        abort_unless($participant !== null, 403);

        if ($conversation->isGroup() && ! $conversation->members_can_send && $participant->role !== 'admin') {
            return $this->errorResponse($request, 'Hanya admin grup yang diizinkan mengirim pesan.');
        }

        if (! $conversation->isGroup()) {
            $other = $conversation->otherParticipant($user->id);
            if ($other && ($user->hasBlocked($other->id) || $other->hasBlocked($user->id))) {
                return $this->errorResponse($request, 'Tidak dapat mengirim pesan karena kontak diblokir.');
            }
        }

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'reply_to_id' => ['nullable', 'integer',
                \Illuminate\Validation\Rule::exists('messages', 'id')
                    ->where('conversation_id', $conversation->id)],
            'attachment' => ['nullable', 'file', 'max:512'], // >512 KB must use chunked upload (hosting 413)
            // Multi-media send: up to 100 files in one request, each
            // becomes its own message (caption/reply on the first).
            'attachments' => ['nullable', 'array', 'max:100'],
            'attachments.*' => ['file', 'max:512'],
            'client_message_id' => ['nullable', 'string', 'max:128'],
            // WhatsApp album: parallel per-file sends share one
            // album_id; position keeps the picked order.
            'album_id' => ['nullable', 'string', 'max:64'],
            'album_position' => ['nullable', 'integer', 'min:0', 'max:99'],
            'album_total' => ['nullable', 'integer', 'min:1', 'max:100'],
            'mentioned_user_ids' => ['nullable', 'array', 'max:100'],
            'mentioned_user_ids.*' => ['integer'],
            'mention_all' => ['nullable', 'boolean'],
        ]);

        // Idempotent retry: same sender + client_message_id returns the
        // original message instead of creating a duplicate.
        $existing = Message::existingForClientId($user->id, $data['client_message_id'] ?? null);
        if ($existing) {
            if ((int) $existing->conversation_id !== (int) $conversation->id) {
                return $this->errorResponse($request, 'client_message_id sudah dipakai untuk obrolan lain.');
            }
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'duplicate' => true,
                    'message' => $this->formatMessage($existing, $user->id)]);
            }

            return redirect()->route('chat.show', $conversation);
        }

        $existingResult = Message::existingOpenAiResult($conversation->id, $user->id, $data['body'] ?? null);
        if ($existingResult) {
            if ($request->expectsJson()) {
                return response()->json(['ok'=>true,'duplicate'=>true,'message'=>$this->formatMessage($existingResult,$user->id)]);
            }
            return redirect()->route('chat.show', $conversation);
        }

        $files = collect($request->file('attachments') ?: [])
            ->when($request->hasFile('attachment'), fn ($c) => $c->push($request->file('attachment')))
            ->values();

        // Same upload gate as the worker/chunked paths: dangerous
        // names (shell.php.jpg) and dangerous bytes (PHP named
        // .jpg) are rejected before anything is stored.
        foreach ($files as $file) {
            if ($err = \App\Services\UploadGuard::fileError(
                $file->getRealPath() ?: '',
                $file->getClientOriginalName()
            )) {
                return $this->errorResponse($request, $err);
            }
        }

        if (empty(trim((string) ($data['body'] ?? ''))) && $files->isEmpty()) {
            return $this->errorResponse($request, 'Pesan atau lampiran tidak boleh kosong.');
        }

        // Several files together form one WhatsApp-style album:
        // sibling messages share album_id and render as a single
        // grid bubble. Caption, reply quote and mentions ride on
        // the first message only.
        $albumId = $data['album_id'] ?? null;
        if (! $albumId && $files->count() > 1) {
            $albumId = (string) \Illuminate\Support\Str::uuid();
        }
        if ($files->count() <= 1 && empty($data['album_total'])) {
            $albumId = $files->count() === 1 ? $albumId : null;
        }
        $formattedMessages = [];
        foreach (($files->isEmpty() ? [null] : $files->all()) as $index => $file) {
            $attachmentData = [];
            if ($file) {
                // Detect before storing: storeAs() moves the temp
                // file, after which getRealPath() no longer exists.
                $attachmentType = \App\Services\AttachmentMime::detect(
                    $file->getRealPath() ?: '', $file->getClientOriginalName());
                $attachmentData = [
                    'attachment_path' => $file->storeAs('attachments', \Illuminate\Support\Str::uuid() . '.bin', 'public'),
                    'attachment_name' => $file->getClientOriginalName(),
                    'attachment_type' => $attachmentType,
                    'attachment_size' => $file->getSize(),
                ];
            }
            $clientId = $data['client_message_id'] ?? null;
            if ($clientId && $index > 0) {
                $clientId .= '-' . ($index + 1);
            }
            try {
                $message = Message::create(array_merge([
                    'conversation_id' => $conversation->id,
                    'sender_id' => $user->id,
                    'reply_to_id' => $index === 0 ? ($data['reply_to_id'] ?? null) : null,
                    'client_message_id' => $clientId,
                    'body' => $index === 0 ? (trim((string) ($data['body'] ?? '')) ?: null) : null,
                    'album_id' => $file ? $albumId : null,
                    'album_position' => $file && $albumId
                        ? (int) ($data['album_position'] ?? $index) : null,
                ], $attachmentData));
            } catch (\Illuminate\Database\QueryException $e) {
                $existing = Message::existingForClientId($user->id, $clientId)
                    ?: Message::existingOpenAiResult($conversation->id, $user->id, $data['body'] ?? null);
                if (! $existing) {
                    throw $e;
                }
                $message = $existing;
            }

            // One unread bump per album, not per file.
            if (! $albumId || (int) ($data['album_position'] ?? $index) === 0) {
                $conversation->participantRecords()
                    ->where('user_id', '!=', $user->id)
                    ->increment('unread_count');
            }
            MessageMentions::record(
                $message,
                $conversation,
                $index === 0 ? ($data['mentioned_user_ids'] ?? null) : null,
                $index === 0 && isset($data['mention_all']) ? (bool) $data['mention_all'] : null,
            );
            MessageReceipts::markDeliveredIfRecipientOnline($conversation, $message);
            $message->load(['sender', 'replyTo.sender']);
            $formatted = $this->formatMessage($message, $user->id);
            $formattedMessages[] = $formatted;
            try {
                broadcast(new MessageSent($conversation, $message, $formatted))->toOthers();
            } catch (\Throwable $e) {
            }
            if (! $albumId || (int) ($data['album_position'] ?? $index) === 0) {
                app()->terminating(function () use ($message, $conversation, $user) {
                    \App\Services\MuseWebhook::messageCreated($message, $conversation, $user);
                    app(\App\Services\WebPushService::class)
                        ->sendNewMessageNotification($conversation, $message, $user);
                });
            }
        }
        $conversation->update(['last_message_at' => now()]);
        $formatted = $formattedMessages[0];

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $formatted,
                'messages' => $formattedMessages,
            ]);
        }

        return redirect()->route('chat.show', $conversation);
    }

    public function loadOlderMessages(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        abort_unless($participant !== null, 403);

        $beforeId = (int) $request->query('before_id', 0);
        $limit = min(50, max(10, (int) $request->query('limit', 30)));

        $messages = $conversation->messages()
            ->where('id', '>', $this->clearedBeforeId($participant))
            ->where('id', '<', $beforeId)
            ->with(['sender', 'replyTo.sender', 'starredBy', 'mentionedUsers'])
            ->reorder('id', 'desc')
            ->take($limit)
            ->get()
            ->reverse()
            ->values();

        return response()->json([
            'messages' => $messages->map(fn (Message $m) => $this->formatMessage($m, $user->id))->values(),
            'has_more' => $messages->count() === $limit,
        ]);
    }

    public function markAsRead(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        abort_unless($participant !== null, 403);

        MessageReceipts::markRead($conversation, $user);

        return response()->json(['ok' => true]);
    }

    /**
     * Recipient device acknowledgement: the frontend calls this when
     * a message.sent event, poll, or list load reaches the device, so
     * the sender's ticks become two grey ticks (delivered).
     */
    public function markDelivered(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        abort_unless($participant !== null, 403);

        $data = $request->validate([
            'last_message_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $updated = MessageReceipts::acknowledgeDelivered(
            $conversation,
            $user,
            isset($data['last_message_id']) ? (int) $data['last_message_id'] : null,
        );

        return response()->json(['ok' => true, 'delivered' => $updated]);
    }

    /** Typing indicator from the web composer (server broadcast). */
    public function typing(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        abort_unless($participant !== null, 403);

        $data = $request->validate([
            'typing' => ['required', 'boolean'],
        ]);

        $recipientIds = $conversation->participants()
            ->where('users.id', '!=', $user->id)
            ->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        try {
            broadcast(new UserTyping(
                $conversation->id,
                $user->id,
                $user->name,
                (bool) $data['typing'],
                $recipientIds,
            ))->toOthers();
        } catch (\Throwable $e) {
        }

        return response()->json(['ok' => true]);
    }

    public function pollMessages(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->participantRecords()->where('user_id', $user->id)->first();
        abort_unless($participant !== null, 403);

        $afterId = (int) $request->query('after_id', 0);

        $pollLimit = min(100, max(1, (int) $request->query('limit', 100)));
        $newMessages = $conversation->messages()
            ->where('id', '>', max($afterId, $this->clearedBeforeId($participant)))
            ->with(['sender', 'replyTo.sender', 'starredBy', 'mentionedUsers'])
            ->orderBy('id')
            ->take($pollLimit + 1)
            ->get();
        $pollHasMore = $newMessages->count() > $pollLimit;
        $newMessages = $newMessages->take($pollLimit);

        // The room poll also runs while the user sits on the chat list
        // (room hidden on mobile / tab in background); only a poll that
        // explicitly reports the room visible may clear unread.
        if ($newMessages->where('sender_id', '!=', $user->id)->isNotEmpty()) {
            if ($request->boolean('visible')) {
                MessageReceipts::markRead($conversation, $user);
            } else {
                MessageReceipts::acknowledgeDelivered(
                    $conversation,
                    $user,
                    (int) $newMessages->max('id'),
                );
            }
        }

        // Latest unread message from OTHER conversations for popup toast
        $otherUnread = ConversationParticipant::where('user_id', $user->id)
            ->where('conversation_id', '!=', $conversation->id)
            ->where('unread_count', '>', 0)
            ->where('is_muted', false)
            ->with(['conversation.latestMessage.sender'])
            ->orderByDesc('updated_at')
            ->first();

        $toast = null;
        if ($otherUnread && $otherUnread->conversation?->latestMessage) {
            $latest = $otherUnread->conversation->latestMessage;
            if ($latest->sender_id !== $user->id) {
                $toast = [
                    'conversation_id' => $otherUnread->conversation_id,
                    'sender_name' => $latest->sender->name,
                    'sender_initials' => $latest->sender->initials,
                    'sender_avatar_url' => $latest->sender->avatar_url,
                    'sender_avatar_state' => $latest->sender->avatar_state,
                    'sender_avatar_animations' => $latest->sender->avatar_animation_urls,
                    'body' => $latest->body ?? 'Mengirim lampiran',
                    'time' => $latest->created_at->format('H.i'),
                ];
            }
        }

        return response()->json([
            'messages' => $newMessages->map(fn (Message $m) => $this->formatMessage($m, $user->id))->values(),
            'has_more' => $pollHasMore,
            'toast' => $toast,
        ]);
    }

    public function pollList(Request $request): JsonResponse
    {
        $user = $request->user();
        // Respect the list filter the user is looking at, so the
        // realtime refresh repopulates an empty list with the right
        // chats instead of mixing archived/non-archived together.
        $filter = $request->query('filter', 'all');
        if (! in_array($filter, ['all', 'unread', 'favorite', 'group', 'archived'], true)) {
            $filter = 'all';
        }
        $conversations = $user->conversations()->when(! $user->isGlobalAdmin(), fn ($q) => $q->where('conversations.workspace_id', $user->workspace_id))
            ->with(['participants', 'latestMessage.sender'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('conversations.updated_at')
            ->take(100)
            ->get()
            ->filter(function (Conversation $c) use ($filter) {
                $isArchived = (bool) $c->pivot->is_archived;
                if ($filter === 'archived') {
                    return $isArchived;
                }
                if ($isArchived) {
                    return false;
                }
                if ($filter === 'unread' && (int) $c->pivot->unread_count === 0) {
                    return false;
                }
                if ($filter === 'favorite' && ! $c->pivot->is_favorite) {
                    return false;
                }
                if ($filter === 'group' && ! $c->isGroup()) {
                    return false;
                }

                return true;
            })
            ->values();

        foreach ($conversations as $conv) {
            if ((int) $conv->pivot->unread_count > 0) {
                MessageReceipts::acknowledgeDelivered($conv, $user);
            }
        }

        return response()->json([
            'conversations' => $conversations->map(function (Conversation $conv) use ($user) {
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
                    'last_time' => $lastTime,
                    'preview' => $preview,
                    'last_message_id' => $lastMsg?->id,
                    'last_sender_id' => $lastMsg?->sender_id,
                    'last_receipt_state' => $lastMsg ? MessageReceipts::state($lastMsg) : null,
                    'unread_count' => (int) $conv->pivot->unread_count,
                    'mention_unread_count' => (int) ($conv->pivot->mention_unread_count ?? 0),
                    'is_group' => $conv->isGroup(),
                    'is_muted' => (bool) $conv->pivot->is_muted,
                ];
            }),
        ]);
    }

    public function toggleMute(Request $request, Conversation $conversation): RedirectResponse
    {
        $participant = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();
        $participant->update(['is_muted' => ! $participant->is_muted]);

        return back()->with('status', $participant->is_muted ? 'Notifikasi obrolan dibisukan.' : 'Notifikasi obrolan diaktifkan.');
    }

    public function toggleArchive(Request $request, Conversation $conversation): RedirectResponse
    {
        $participant = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();
        $participant->update(['is_archived' => ! $participant->is_archived]);

        return redirect()->route('chat.index')->with('status', $participant->is_archived ? 'Obrolan diarsipkan.' : 'Obrolan dikeluarkan dari arsip.');
    }

    public function toggleFavorite(Request $request, Conversation $conversation): RedirectResponse
    {
        $participant = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();
        $participant->update(['is_favorite' => ! $participant->is_favorite]);

        return back()->with('status', $participant->is_favorite ? 'Ditambahkan ke favorit.' : 'Dihapus dari favorit.');
    }

    public function markUnread(Request $request, Conversation $conversation): RedirectResponse
    {
        $participant = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();
        $participant->update(['unread_count' => max(1, $participant->unread_count)]);

        return redirect()->route('chat.index')->with('status', 'Obrolan ditandai belum dibaca.');
    }

    public function clearChat(Request $request, Conversation $conversation): RedirectResponse
    {
        $participant = $conversation->participantRecords()->where('user_id', $request->user()->id)->firstOrFail();

        // Clear only for this user: remember the newest message id and
        // hide everything up to it for this participant. Other
        // participants keep the full history.
        if (! \Illuminate\Support\Facades\Schema::hasColumn('conversation_participants', 'cleared_before_message_id')) {
            return back()->withErrors(['body' => 'Fitur bersihkan chat menunggu migrasi database (php artisan migrate).']);
        }
        $participant->update([
            'cleared_before_message_id' => (int) ($conversation->messages()->max('id') ?? 0),
            'unread_count' => 0,
            'mention_unread_count' => 0,
        ]);

        return redirect()->route('chat.show', $conversation)->with('status', 'Riwayat pesan dibersihkan untuk Anda saja.');
    }

    private function clearedBeforeId($participant): int
    {
        return (int) ($participant?->cleared_before_message_id ?? 0);
    }

    public function deleteChat(Request $request, Conversation $conversation): RedirectResponse
    {
        $user = $request->user();
        $conversation->participantRecords()->where('user_id', $user->id)->firstOrFail();
        $conversation->participants()->detach($user->id);

        if ($conversation->participants()->count() === 0) {
            $conversation->messages()->delete();
            $conversation->delete();
        }

        return redirect()->route('chat.index')->with('status', 'Obrolan berhasil dihapus.');
    }

    public function toggleStar(Request $request, Message $message): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($message->conversation->participants()->where('users.id', $user->id)->exists(), 403);

        $starred = $user->starredMessages()->where('message_id', $message->id)->exists();
        if ($starred) {
            $user->starredMessages()->detach($message->id);
        } else {
            $user->starredMessages()->attach($message->id);
        }

        if ($request->expectsJson()) {
            return response()->json(['starred' => ! $starred]);
        }

        return back()->with('status', ! $starred ? 'Pesan dibintangi.' : 'Bintang pesan dihapus.');
    }

    private function formatMessage(Message $m, int $currentUserId): array
    {
        return [
            'id' => $m->id,
            'sender_id' => $m->sender_id,
            'sender_name' => $m->sender->name,
            'sender_initials' => $m->sender->initials,
            'sender_avatar_url' => $m->sender->avatar_url,
            'sender_avatar_state' => $m->sender->avatar_state,
            'sender_avatar_animations' => $m->sender->avatar_animation_urls,
            'is_mine' => $m->sender_id === $currentUserId,
            'body' => $m->body,
            'attachment_url' => $m->attachment_path && ! $m->attachmentExpired() ? url('/media/' . $m->attachment_path) : null,
            'attachment_name' => $m->attachment_name,
            'attachment_type' => $m->attachment_type,
            ...\App\Services\AttachmentRetention::payload($m),
            ...MessageAlbum::payload($m, fn (Message $s) => url('/media/' . $s->attachment_path)),
            'reply_to' => $m->replyTo ? [
                'id' => $m->replyTo->id,
                'sender_id' => $m->replyTo->sender_id,
                'sender_name' => $m->replyTo->sender_id === $currentUserId ? 'Anda' : $m->replyTo->sender->name,
                'body' => $m->replyTo->body ?? ($m->replyTo->attachment_name ?? 'Lampiran'),
            ] : null,
            'time' => $m->created_at->format('H.i'),
            ...MessageReceipts::payload($m),
            ...MessageMentions::payload($m, $currentUserId),
            'is_starred' => $m->starredBy->contains('id', $currentUserId),
        ];
    }

    private function errorResponse(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'error' => $message], 422);
        }

        return back()->withErrors(['body' => $message]);
    }
}
