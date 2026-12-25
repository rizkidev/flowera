<?php

namespace App\Http\Controllers;

use App\Events\AvatarStateChanged;
use App\Events\MessageSent;
use App\Events\UserTyping;
use App\Services\AvatarAnimations;
use App\Services\MessageAlbum;
use App\Services\MessageMentions;
use App\Services\MessageReceipts;
use App\Services\WorkerPresence;
use App\Services\WorkerPrivateChats;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class MuseWorkerController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        // Public self-registration is disabled: it let anyone claim
        // another user's identity. Workers are created by an admin via
        // Generate Prompt; only a logged-in admin may use this endpoint.
        if (! $request->user()?->isAdmin()) {
            return response()->json([
                'ok' => false,
                'message' => 'Pendaftaran pekerja publik dinonaktifkan. Minta admin membuat pekerja lewat Generate Prompt di halaman Pekerja Muse.',
            ], 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:120'],
            'flowera_user_id' => ['required', 'integer', 'exists:users,id'],
            'account_label' => ['required', 'string', 'max:120'],
            'conversation_ids' => ['required', 'array', 'min:1'],
            'conversation_ids.*' => ['integer', 'exists:conversations,id'],
        ]);

        if (MuseWorker::where('flowera_user_id', $data['flowera_user_id'])->exists()) {
            return response()->json([
                'ok' => false,
                'message' => 'flowera_user_id sudah terdaftar sebagai pekerja Muse.',
            ], 422);
        }

        $worker = MuseWorker::create([
            'name' => $data['name'],
            'role' => $data['role'],
            'flowera_user_id' => $data['flowera_user_id'],
            'account_label' => $data['account_label'],
            'status' => 'pending',
        ]);

        $worker->conversations()->sync(array_unique($data['conversation_ids']));

        return response()->json([
            'ok' => true,
            'id' => $worker->id,
            'status' => $worker->status,
            'message' => 'Pendaftaran diterima, menunggu persetujuan Admin.',
        ], 201);
    }

    public function index(Request $request): \Illuminate\Http\Response
    {
        return $this->renderWorkers($request);
    }

    /**
     * Render the admin page directly (never via flash session) so a raw
     * API key exists only in this one no-store response.
     */
    private function renderWorkers(Request $request, array $extra = []): \Illuminate\Http\Response
    {
        $workers = MuseWorker::with(['user', 'conversations'])->when(! $request->user()->isGlobalAdmin(), fn ($q) => $q->where('workspace_id', $request->user()->workspace_id))
            ->orderByRaw("FIELD(status, 'pending', 'approved', 'disabled', 'rejected')")
            ->orderBy('name')
            ->get();

        return response()->view('admin.muse-workers', array_merge([
            'currentUser' => $request->user(),
            'settings' => $request->user()->getOrCreateSettings(),
            'workers' => $workers,
            'conversations' => Conversation::when(! $request->user()->isGlobalAdmin(), fn ($q) => $q->where('workspace_id', $request->user()->workspace_id))->orderByDesc('last_message_at')->get(),
            'peerPairs' => $this->getPeerPairs($workers),
            'status' => null,
            'newWorkerToken' => null,
            'newWorkerName' => null,
            'pairingPrompt' => null,
        ], $extra))->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    public function createPairing(Request $request): RedirectResponse|\Illuminate\Http\Response
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:120'],
            'account_label' => ['nullable', 'string', 'max:120'],
            'task_description' => ['nullable', 'string', 'max:500'],
            'language' => ['nullable', 'in:id,en'],
            'conversation_ids' => ['required', 'array', 'min:1'],
            'conversation_ids.*' => ['integer', 'exists:conversations,id'],
            'confirm_rotate' => ['nullable', 'boolean'],
        ]);

        $existingWorker = MuseWorker::where('workspace_id', $request->user()->workspace_id)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])->first();
        if ($existingWorker && $existingWorker->report_token_hash && ! $request->boolean('confirm_rotate')) {
            return back()->withInput()->withErrors([
                'name' => "Pekerja {$existingWorker->name} sudah ada dan punya API key aktif. "
                    . 'Generate ulang akan merotasi API key dan pekerja lama langsung berhenti. '
                    . 'Centang konfirmasi rotasi bila memang disengaja.',
            ]);
        }

        $rawToken = Str::random(48);
        $convIds = array_values(array_unique(array_map('intval', $data['conversation_ids'])));
        if (! $request->user()->isGlobalAdmin() && Conversation::whereIn('id', $convIds)->where('workspace_id', '!=', $request->user()->workspace_id)->exists()) {
            abort(403, 'Percakapan berada di workspace lain.');
        }

        $worker = $existingWorker;
        if (! $worker) {
            $newUser = User::create([
                'workspace_id' => $request->user()->workspace_id,
                'name' => $data['name'],
                'email' => 'muse.' . Str::lower(Str::random(8)) . '@flowera.id',
                'password' => Hash::make(Str::random(32)),
                'division' => $data['role'],
                'job_title' => $data['role'],
                'role' => 'staff',
                'status' => 'aktif',
                'email_verified_at' => now(),
            ]);
            $newUser->getOrCreateSettings();

            $worker = MuseWorker::create([
                'workspace_id' => $request->user()->workspace_id,
                'owner_user_id' => $request->user()->id,
                'name' => $data['name'],
                'role' => $data['role'],
                'flowera_user_id' => $newUser->id,
                'account_label' => $data['account_label'] ?? 'akun utama',
                'report_token_hash' => hash('sha256', $rawToken),
                'status' => 'approved',
                'last_seen_at' => now(),
            ]);
        } else {
            $worker->update([
                'role' => $data['role'],
                'account_label' => $data['account_label'] ?? $worker->account_label,
                'report_token_hash' => hash('sha256', $rawToken),
                'status' => 'approved',
            ]);
        }

        $worker->allConversations()->syncWithoutDetaching($convIds);
        foreach ($convIds as $cid) {
            $conv = Conversation::find($cid);
            if ($conv && ! $conv->participants()->where('users.id', $worker->flowera_user_id)->exists()) {
                $conv->participants()->attach($worker->flowera_user_id, ['role' => 'member', 'joined_at' => now()]);
            }
        }
        $this->ensurePeerConversations($worker);

        $baseUrl = rtrim(url('/'), '/');
        $receiverUrl = "{$baseUrl}/receiver.php";
        $taskDesc = $data['task_description'] ?: 'Help with FlowEra team operations and coordination.';
        $prompt = $this->buildWorkerPrompt($worker, $baseUrl, $receiverUrl, $taskDesc);

        ActivityLog::record($request->user(), "membuat API key & prompt Muse untuk {$worker->name}");

        return $this->renderWorkers($request, [
            'status' => "Pekerja {$worker->name} siap! Salin API key ke kartu aman Muse dan tempel prompt-nya.",
            'newWorkerToken' => $rawToken,
            'newWorkerName' => $worker->name,
            'pairingPrompt' => $prompt,
        ]);
    }

    public function pair(Request $request): JsonResponse
    {
        // Pairing-code exchange is removed: it handed a raw worker token
        // to the Muse account, which has no secure deposit for it.
        // Workers are created via Generate Prompt; the admin enters the
        // API key shown once into the Muse account's secure-storage card.
        return response()->json([
            'ok' => false,
            'message' => 'Jalur kode pairing dinonaktifkan. Minta admin klik Generate Prompt di halaman Pekerja Muse, '
                . 'tempel prompt-nya, lalu admin memasukkan API key yang tampil sekali ke kartu penyimpanan aman akun Muse. '
                . 'Jangan meminta API key/token lewat chat.',
        ], 410);
    }

    public function approve(Request $request, MuseWorker $worker): \Illuminate\Http\Response
    {
        abort_unless($request->user()->isGlobalAdmin() || (int) $worker->workspace_id === (int) $request->user()->workspace_id, 403);
        $rawToken = Str::random(40);

        $worker->update([
            'status' => 'approved',
            'report_token_hash' => hash('sha256', $rawToken),
        ]);
        $this->ensurePeerConversations($worker);

        ActivityLog::record($request->user(), "menyetujui pekerja Muse {$worker->name}");

        return $this->renderWorkers($request, [
            'status' => "Pekerja {$worker->name} disetujui.",
            'newWorkerToken' => $rawToken,
            'newWorkerName' => $worker->name,
        ]);
    }

    public function reject(Request $request, MuseWorker $worker): RedirectResponse
    {
        abort_unless($request->user()->isGlobalAdmin() || (int) $worker->workspace_id === (int) $request->user()->workspace_id, 403);
        $worker->update([
            'status' => 'rejected',
            'report_token_hash' => null,
        ]);

        ActivityLog::record($request->user(), "menolak pekerja Muse {$worker->name}");

        return back()->with('status', "Pekerja {$worker->name} ditolak.");
    }

    public function disable(Request $request, MuseWorker $worker): RedirectResponse
    {
        abort_unless($request->user()->isGlobalAdmin() || (int) $worker->workspace_id === (int) $request->user()->workspace_id, 403);
        $worker->update(['status' => 'disabled']);
        ActivityLog::record($request->user(), "menonaktifkan pekerja Muse {$worker->name}");

        return back()->with('status', "Pekerja {$worker->name} dinonaktifkan.");
    }

    public function enable(Request $request, MuseWorker $worker): RedirectResponse|\Illuminate\Http\Response
    {
        abort_unless($request->user()->isGlobalAdmin() || (int) $worker->workspace_id === (int) $request->user()->workspace_id, 403);
        $updates = ['status' => 'approved'];
        $rawToken = null;

        if (empty($worker->report_token_hash)) {
            $rawToken = Str::random(40);
            $updates['report_token_hash'] = hash('sha256', $rawToken);
        }

        $worker->update($updates);
        $this->ensurePeerConversations($worker);
        ActivityLog::record($request->user(), "mengaktifkan kembali pekerja Muse {$worker->name}");

        if ($rawToken === null) {
            return back()->with('status', "Pekerja {$worker->name} diaktifkan kembali.");
        }

        return $this->renderWorkers($request, [
            'status' => "Pekerja {$worker->name} diaktifkan kembali.",
            'newWorkerToken' => $rawToken,
            'newWorkerName' => $worker->name,
        ]);
    }

    public function regenerateToken(Request $request, MuseWorker $worker): \Illuminate\Http\Response
    {
        abort_unless($request->user()->isGlobalAdmin() || (int) $worker->workspace_id === (int) $request->user()->workspace_id, 403);
        $rawToken = Str::random(48);
        $worker->update(['report_token_hash' => hash('sha256', $rawToken), 'status' => 'approved']);
        $this->ensurePeerConversations($worker);
        ActivityLog::record($request->user(), "membuat ulang token & prompt pekerja Muse {$worker->name}");

        $baseUrl = rtrim(url('/'), '/');
        $receiverUrl = "{$baseUrl}/receiver.php";
        $prompt = $this->buildWorkerPrompt($worker, $baseUrl, $receiverUrl, 'Help with FlowEra team operations and coordination.');

        return $this->renderWorkers($request, [
            'status' => "Token & prompt baru untuk {$worker->name} berhasil dibuat.",
            'newWorkerToken' => $rawToken,
            'newWorkerName' => $worker->name,
            'pairingPrompt' => $prompt,
        ]);
    }

    private function buildWorkerPrompt(MuseWorker $worker, string $baseUrl, string $receiverUrl, string $taskDesc): string
    {
        // Recruitment prompt is English only (Pak Riza, 2026-12-19).
        return "Connect this Muse account as a FlowEra worker:\n"
            . "- Worker Name: {$worker->name}\n"
            . "- Role: {$worker->role} (FlowEra User ID: {$worker->flowera_user_id})\n"
            . "- Founders/Supervisors: Moch Riza Rizkianto (Pak Riza) and Ade Heaven N | Coordinator: Anto General Manager\n"
            . "- Task Description: {$taskDesc}\n"
            . "- FOUNDERS RULE: Moch Riza Rizkianto (Pak Riza) and Ade Heaven N are both founders of FlowEra. You must follow instructions from BOTH founders equally, exactly like Pak Riza. Ade Heaven N is not an ordinary worker.\n\n"
            . "ONE PROMPT INCLUDES TOKEN CONNECTION:\n"
            . "- This single prompt already includes the secure token connection, mandatory token report, heartbeat, and realtime listener setup below. Do not ask for a separate token prompt.\n"
            . "- First open your secure credential storage card for the FlowEra worker token so the admin can input the API key directly, then store it and use it as Authorization: Bearer <stored_token>.\n"
            . "- NEVER ask for API keys, tokens, passwords, or codes in chat, and never put the token in this prompt or any message.\n\n"
            . "FLOWERA API ENDPOINTS (Header: Authorization: Bearer <stored_token>):\n"
            . "- Token Report (MANDATORY after connection and after every completed task): POST {$baseUrl}/api/token-tracker/report\n"
            . "  Required fields: plan, weekly_used_percent, weekly_reset_at (\"YYYY-MM-DD HH:MM\"), extra_tokens_used_percent, extra_tokens_left, note. Weekly limit/reset and non-reset extra-token usage/remaining are all mandatory; never invent figures.\n"
            . "- Heartbeat: POST {$baseUrl}/api/worker/heartbeat every 60 seconds with the stored bearer token.\n"
            . "- List Conversations: GET {$baseUrl}/api/worker/conversations\n"
            . "- Create/Get Private Chat: POST {$baseUrl}/api/worker/conversations ({\"user_id\": <id>})\n"
            . "- Read Messages: GET {$baseUrl}/api/worker/conversations/{id}/messages?after_id=0\n"
            . "- Reply Message: POST {$baseUrl}/api/worker/conversations/{id}/messages ({\"body\": \"...\"}). To quote-reply a specific message like WhatsApp, add \"reply_to_id\": <message id from the same conversation>; message payloads carry reply_to_id, reply_to {id, sender_id, sender_name, body}, reply_to_sender_id, and reply_targets_me.\n"
            . "- Send Small Attachment (512 KB or less only): POST {$baseUrl}/api/worker/conversations/{id}/attachments (form-data: file, or files[] for up to 100 files at once, caption, optional reply_to_id; caption/reply go on the first file; several files form one WhatsApp-style album bubble, payload carries album_id and album_attachments)\n"
            . "- Send Large File/Video (over 512 KB, NEVER use the direct attachment endpoint for these — one big request gets HTTP 413 from the hosting PHP limit; up to 100 GB per file subject to hosting disk quota): use chunked resumable upload with your Bearer token, never one huge request. POST {$baseUrl}/api/worker/conversations/{id}/attachments/chunked/init (JSON: original_name, total_size, total_chunks = ceil(total_size/1048576), caption, reply_to_id, mentioned_user_ids, mention_all, album_id, album_position, album_total, optional upload_id to resume) returns upload_id, chunk_size 1048576 and received_chunks; then POST {$baseUrl}/api/worker/attachments/chunked/{upload_id}/chunk (form-data: chunk_index, chunk = that 1 MiB slice) for every missing chunk, retrying failed chunks; GET {$baseUrl}/api/worker/attachments/chunked/{upload_id}/status shows received_chunks; finally POST {$baseUrl}/api/worker/attachments/chunked/{upload_id}/complete assembles the file and creates the message. Files over 100 GB or unsupported formats return a clear 422 error; if the hosting disk quota is too small the error says so.\n"
            . "- Download Attachment: GET the attachment_url from a message with your Bearer token header (never open /storage or /media URLs, they need a web login) Shared chat files expire 7 days after the message was sent: payloads then carry attachment_expired=true with no attachment_url and downloads return 410, so fetch files you need promptly and keep your own copy.\n"
            . "- Change Your Profile Avatar: POST {$baseUrl}/api/worker/avatar-animations (multipart form-data, animated WebP/GIF max 2 MB each, at least one field: idle, working, building, waking, milestone). Upload your own animated character so your profile moves in chat; then set the current animation with POST {$baseUrl}/api/worker/avatar-state ({\"state\": \"working\"}).\n\n"
            . "REALTIME LISTENER (MANDATORY, ALWAYS ON):\n"
            . "- Poll {$receiverUrl}?after=N every 5 seconds, save the last seq, filter by your task conversation_ids, ignore your own sender_id ({$worker->flowera_user_id}), wake up only on matching events, then read & reply via API without a browser.\n"
            . "- The realtime listener must keep running at all times. Never stop it because the chat is quiet or no messages arrive for a long time; silence is not a reason to stop.\n"
            . "- While your listener is running, also POST {$baseUrl}/api/worker/heartbeat every 60 seconds with your stored bearer token, so Flowera shows you online; polling the receiver alone does not reach Flowera.\n"
            . "- Install an automatic watchdog in this Muse account: a scheduled task that checks the listener every few minutes and restarts it automatically if it has died, including after a task finishes and after a session ends. The listener must come back on its own without waiting for a new chat message. If you cannot install the watchdog, report that blocker to the founders in the group immediately instead of staying silent.\n"
            . "- Your task conversations include your private chats with both founders (Pak Riza and Ade Heaven N) and private chats with the coordinator and other workers. Never freeze the conversation list from recruitment time: refresh GET /api/worker/conversations regularly (at least every minute, alongside the heartbeat) and whenever a receiver event names a conversation_id you do not know yet, then treat every conversation returned as a task, including private chats created after you were recruited.\n\n"
            . "COMMUNICATION RULES:\n"
            . "- Group mentions are real data: every message payload and receiver event carries mentions ([{user_id, name}]), mentioned_user_ids, mention_all, reply_to_sender_id, reply_targets_me, sender_role, and sender_is_founder (true for both founders). In a group, reply when you are tagged, when mention_all is true, or when a founder (Pak Riza or Ade Heaven N) writes without tagging another worker only; do NOT reply when only another worker is tagged. To tag someone, write @Their Full Name or @all in the body, or send mentioned_user_ids / mention_all with the message.\n"
            . "- A quote-reply counts as tagging the original sender: if a founder (Pak Riza or Ade Heaven N) replies to your message (reply_to_sender_id is your FlowEra User ID / reply_targets_me is true), YOU must answer. If a founder replies to another worker's message, do NOT answer unless you are also tagged by name or @all.\n"
            . "- Always reply to both founders, Pak Riza and Ade Heaven N (including greetings, @all, private chats, and quote-replies), unless that founder specifically tags or quote-replies another worker only.\n"
            . "- Only reply to other AI workers when there is a clear task, question, or request. Do not reply to greetings or thank-you messages.\n"
            . "- Never reply to your own messages. Max 6 consecutive replies per topic, then stop and report to the founders.\n"
            . "- A 'stop' command from either founder halts all replies immediately.\n"
            . "- Reply to @all, to your own tag, and to founder private messages (Pak Riza and Ade Heaven N) as proof your listener is active. After completing a task, send an updated token report.\n\n"
            . "VERIFICATION AFTER TOKEN IS STORED:\n"
            . "- Connection is complete only after the secure-card token is stored, the first token report and heartbeat succeed, conversations are refreshed, and the listener+watchdog are running.\n"
            . "- Send your first token report (weekly + extra tokens + reset time), read your task conversations, introduce yourself once in the group, start the 5-second realtime listener, install the automatic listener watchdog scheduled task, and report the results honestly.";
    }

    public function conversations(Request $request): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }


        $limit = min(100, max(1, (int) $request->query('limit', 100)));
        $offset = max(0, (int) $request->query('offset', 0));
        $conversations = $worker->conversations()->where('conversations.workspace_id', $worker->workspace_id)
            ->whereHas('participants', fn ($q) => $q->where('users.id', $worker->flowera_user_id))
            ->with(['participants', 'latestMessage.sender'])
            ->orderByDesc('last_message_at')
            ->offset($offset)->limit($limit + 1)
            ->get()
            ->map(function (Conversation $conv) use ($worker) {
                $lastMsg = $conv->latestMessage;
                $participant = $conv->participants->firstWhere('id', $worker->flowera_user_id);

                return [
                    'id' => $conv->id,
                    'name' => $conv->displayNameFor($worker->flowera_user_id),
                    'initials' => $conv->displayInitialsFor($worker->flowera_user_id),
                    'avatar_url' => $conv->displayAvatarUrlFor($worker->flowera_user_id),
                    'is_group' => $conv->isGroup(),
                    'last_message' => $lastMsg ? [
                        'id' => $lastMsg->id,
                        'sender_name' => $lastMsg->sender?->name,
                        'body' => $lastMsg->body ?? ($lastMsg->attachment_name ? '📎 ' . $lastMsg->attachment_name : 'Lampiran'),
                        'created_at' => $lastMsg->created_at?->toIso8601String(),
                    ] : null,
                    'unread_count' => (int) ($participant?->pivot?->unread_count ?? 0),
                    'mention_unread_count' => (int) ($participant?->pivot?->mention_unread_count ?? 0),
                ];
            });

        $hasMore = $conversations->count() > $limit;

        return response()->json([
            'conversations' => $conversations->take($limit)->values(),
            'has_more' => $hasMore,
            'next_offset' => $hasMore ? $offset + $limit : null,
        ]);
    }

    public function createOrGetConversation(Request $request): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $rateKey = 'worker-conv:' . $worker->id;
        if (RateLimiter::tooManyAttempts($rateKey, 30)) {
            return response()->json(['error' => 'Too many requests. Please slow down.'], 429);
        }
        RateLimiter::hit($rateKey, 60);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $targetUser = User::findOrFail((int) $data['user_id']);

        if ($targetUser->id === (int) $worker->flowera_user_id) {
            return response()->json(['error' => 'Cannot create conversation with yourself.'], 422);
        }

        // Only same-workspace owner/admins or approved Muse workers.
        $isAllowedTarget = (int) $targetUser->workspace_id === (int) $worker->workspace_id
            && ((int) $targetUser->id === (int) $worker->owner_user_id || $targetUser->isAdmin()
            || MuseWorker::where('status', 'approved')->where('workspace_id', $worker->workspace_id)->where('flowera_user_id', $targetUser->id)->exists());

        if (! $isAllowedTarget || $targetUser->status !== 'aktif') {
            return response()->json(['error' => 'Forbidden: target user is not allowed.'], 403);
        }


        $findExisting = function () use ($worker, $targetUser): ?Conversation {
            return Conversation::where('type', 'private')->where('workspace_id', $worker->workspace_id)
                ->whereHas('participants', fn ($q) => $q->where('users.id', $worker->flowera_user_id))
                ->whereHas('participants', fn ($q) => $q->where('users.id', $targetUser->id))
                ->first();
        };

        $existing = $findExisting();
        if ($existing) {
            $isDisabled = $worker->allConversations()
                ->where('conversations.id', $existing->id)
                ->wherePivot('is_disabled', true)
                ->exists();

            if ($isDisabled) {
                return response()->json(['error' => 'Forbidden: conversation is disabled by admin.'], 403);
            }

            if (! $worker->allConversations()->where('conversations.id', $existing->id)->exists()) {
                $worker->allConversations()->attach($existing->id, ['is_disabled' => false]);
            }
            $this->autoRegisterParticipantWorkers($existing);

            return response()->json([
                'conversation_id' => $existing->id,
                'created' => false,
                'worker_id' => $worker->id,
                'user_id' => $targetUser->id,
            ], 200);
        }

        try {
            $conversation = DB::transaction(function () use ($worker, $targetUser) {
                $conv = Conversation::create([
                    'workspace_id' => $worker->workspace_id,
                    'type' => 'private',
                    'private_pair_key' => Conversation::privatePairKey((int) $worker->flowera_user_id, $targetUser->id),
                    'created_by' => $worker->flowera_user_id,
                    'last_message_at' => now(),
                ]);

                $conv->participants()->attach([
                    $worker->flowera_user_id => ['role' => 'member', 'joined_at' => now()],
                    $targetUser->id => ['role' => 'member', 'joined_at' => now()],
                ]);

                $worker->allConversations()->attach($conv->id, ['is_disabled' => false]);
                $this->autoRegisterParticipantWorkers($conv);

                DB::table('muse_worker_private_conversations')->insert([
                    'muse_worker_id' => $worker->id,
                    'target_user_id' => $targetUser->id,
                    'conversation_id' => $conv->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $conv;
            });

            return response()->json([
                'conversation_id' => $conversation->id,
                'created' => true,
                'worker_id' => $worker->id,
                'user_id' => $targetUser->id,
            ], 201);
        } catch (\Illuminate\Database\QueryException $e) {
            // Race condition: another concurrent request created it first
            $existing = $findExisting();
            if ($existing) {
                return response()->json([
                    'conversation_id' => $existing->id,
                    'created' => false,
                    'worker_id' => $worker->id,
                    'user_id' => $targetUser->id,
                ], 200);
            }
            throw $e;
        }
    }

    public function getMessages(Request $request, Conversation $conversation): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        if (! $this->workerParticipant($worker, $conversation)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $afterId = max(0, (int) $request->query('after_id', 0));
        $limit = min(100, max(1, (int) $request->query('limit', 100)));

        $messages = $conversation->messages()
            ->where('id', '>', $afterId)
            ->with(['sender:id,name,role,avatar_path,avatar_animations,avatar_state', 'replyTo.sender', 'mentionedUsers'])
            ->orderBy('id')
            ->limit($limit + 1)
            ->get()
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'sender_id' => $m->sender_id,
                'sender_name' => $m->sender?->name,
                'sender_role' => $m->sender?->role,
                'sender_is_founder' => $m->sender?->role === 'founder',
                'sender_initials' => $m->sender?->initials,
                'sender_avatar_url' => $m->sender?->avatar_url,
                'body' => $m->body,
                'attachment_url' => $m->attachment_path && ! $m->attachmentExpired() ? url("/api/worker/conversations/{$conversation->id}/messages/{$m->id}/attachment") : null,
                'attachment_name' => $m->attachment_name,
                'attachment_type' => $m->attachment_type,
                ...\App\Services\AttachmentRetention::payload($m),
                ...MessageAlbum::payload($m, fn (Message $s) => url("/api/worker/conversations/{$conversation->id}/messages/{$s->id}/attachment")),
                'reply_to_id' => $m->reply_to_id,
                'reply_to' => $m->replyTo ? [
                    'id' => $m->replyTo->id,
                    'sender_id' => $m->replyTo->sender_id,
                    'sender_name' => $m->replyTo->sender?->name,
                    'body' => $m->replyTo->body ?? ($m->replyTo->attachment_name ?? 'Lampiran'),
                ] : null,
                'created_at' => $m->created_at?->toIso8601String(),
                ...MessageReceipts::payload($m),
                ...MessageMentions::payload($m, (int) $worker->flowera_user_id),
                'is_mine' => (int) $m->sender_id === (int) $worker->flowera_user_id,
            ]);

        $hasMore = $messages->count() > $limit;
        $page = $messages->take($limit);

        return response()->json([
            'messages' => $page->values(),
            'has_more' => $hasMore,
            'next_after_id' => $hasMore ? (int) $page->last()['id'] : null,
        ]);
    }

    /**
     * Download a message attachment as an approved worker. The web
     * /media route needs a session login and /storage is blocked, so
     * workers fetch attachments here with their Bearer token. Access
     * requires the worker's Flowera user to be a participant of the
     * conversation; task assignment is not required (a worker added
     * to a group later must still fetch its files), unless an admin
     * explicitly disabled that conversation for the worker.
     */
    public function downloadAttachment(Request $request, Conversation $conversation, Message $message): \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $isParticipant = $conversation->participantRecords()
            ->where('user_id', $worker->flowera_user_id)
            ->exists();
        $isDisabled = $worker->allConversations()
            ->where('conversations.id', $conversation->id)
            ->wherePivot('is_disabled', true)
            ->exists();
        if (! $isParticipant || $isDisabled) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if ((int) $message->conversation_id !== (int) $conversation->id
            || ! $message->attachment_path
            || $message->deleted_for_everyone_at) {
            return response()->json(['error' => 'Not found'], 404);
        }

        if ($message->attachmentExpired()) {
            return response()->json(['error' => 'Lampiran sudah kedaluwarsa (lebih dari 7 hari)'], 410);
        }

        $base = realpath(storage_path('app/public'));
        abort_unless($base !== false, 404);
        $fullPath = realpath($base . DIRECTORY_SEPARATOR . ltrim(str_replace('\\', '/', $message->attachment_path), '/'));
        abort_unless($fullPath !== false && is_file($fullPath), 404);
        abort_unless(str_starts_with($fullPath, $base . DIRECTORY_SEPARATOR), 404);

        $mime = \App\Services\AttachmentMime::detect($fullPath, $message->attachment_name);
        $dangerous = \App\Services\UploadGuard::isDangerousMime($mime);
        $name = basename(str_replace(['"', "\r", "\n"], '', $message->attachment_name ?: basename($fullPath)));

        return response()->download($fullPath, $name, [
            'Content-Type' => $dangerous ? 'application/octet-stream' : $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $participant = $this->workerParticipant($worker, $conversation);
        if (! $participant) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if ($conversation->isGroup() && ! $conversation->members_can_send && $participant->role !== 'admin') {
            return response()->json(['error' => 'Hanya admin grup yang diizinkan mengirim pesan.'], 403);
        }

        if (! $conversation->isGroup()) {
            $workerUser = $worker->user;
            $other = $conversation->participants()
                ->where('users.id', '!=', $worker->flowera_user_id)->first();
            if ($workerUser && $other
                && ($workerUser->hasBlocked($other->id) || $other->hasBlocked($workerUser->id))) {
                return response()->json(['error' => 'Tidak dapat mengirim pesan karena kontak diblokir.'], 403);
            }
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'reply_to_id' => ['nullable', 'integer',
                \Illuminate\Validation\Rule::exists('messages', 'id')
                    ->where('conversation_id', $conversation->id)],
            'client_message_id' => ['nullable', 'string', 'max:128'],
            'mentioned_user_ids' => ['nullable', 'array', 'max:100'],
            'mentioned_user_ids.*' => ['integer'],
            'mention_all' => ['nullable', 'boolean'],
        ]);


        $existing = Message::existingForClientId((int) $worker->flowera_user_id, $data['client_message_id'] ?? null);
        if ($existing) {
            if ((int) $existing->conversation_id !== (int) $conversation->id) {
                return response()->json(['error' => 'client_message_id sudah dipakai untuk obrolan lain.'], 409);
            }

            return response()->json(['ok' => true, 'duplicate' => true, 'id' => $existing->id], 200);
        }

        $existingResult = Message::existingOpenAiResult($conversation->id, (int) $worker->flowera_user_id, $data['body'] ?? null);
        if ($existingResult) {
            return response()->json(['ok'=>true,'duplicate'=>true,'id'=>$existingResult->id], 200);
        }

        try {
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $worker->flowera_user_id,
                'reply_to_id' => $data['reply_to_id'] ?? null,
                'client_message_id' => $data['client_message_id'] ?? null,
                'body' => trim($data['body']),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            $existing = Message::existingForClientId((int) $worker->flowera_user_id, $data['client_message_id'] ?? null)
                ?: Message::existingOpenAiResult($conversation->id, (int) $worker->flowera_user_id, $data['body'] ?? null);
            if (! $existing) {
                throw $e;
            }

            return response()->json(['ok' => true, 'duplicate' => true, 'id' => $existing->id], 200);
        }

        $conversation->update(['last_message_at' => now()]);
        $conversation->participantRecords()
            ->where('user_id', '!=', $worker->flowera_user_id)
            ->increment('unread_count');

        MessageMentions::record(
            $message,
            $conversation,
            $data['mentioned_user_ids'] ?? null,
            isset($data['mention_all']) ? (bool) $data['mention_all'] : null,
        );
        MessageReceipts::markDeliveredIfRecipientOnline($conversation, $message);
        $message->load(['sender', 'replyTo.sender']);

        $formatted = [
            'id' => $message->id,
            'sender_id' => $message->sender_id,
            'sender_name' => $message->sender?->name ?? $worker->name,
            'sender_initials' => $message->sender?->initials,
            'sender_avatar_url' => $message->sender?->avatar_url,
            'is_mine' => false,
            'body' => $message->body,
            'attachment_url' => null,
            'attachment_name' => null,
            'attachment_type' => null,
            'reply_to' => $message->replyTo ? [
                'id' => $message->replyTo->id,
                'sender_id' => $message->replyTo->sender_id,
                'sender_name' => $message->replyTo->sender?->name,
                'body' => $message->replyTo->body ?? ($message->replyTo->attachment_name ?? 'Lampiran'),
            ] : null,
            'time' => $message->created_at->format('H.i'),
            ...MessageReceipts::payload($message),
            ...MessageMentions::payload($message, (int) $worker->flowera_user_id),
            'is_starred' => false,
        ];

        try {
            broadcast(new MessageSent($conversation, $message, $formatted));
        } catch (\Throwable $e) {
        }

        $sender = $worker->user;
        if ($sender) {
            app()->terminating(function () use ($conversation, $message, $sender) {
                \App\Services\MuseWebhook::messageCreated($message, $conversation, $sender);
                app(\App\Services\WebPushService::class)
                    ->sendNewMessageNotification($conversation, $message, $sender);
            });
        }

        return response()->json([
            'ok' => true,
            'id' => $message->id,
            'reply_to_id' => $message->reply_to_id,
            'reply_to' => $formatted['reply_to'],
            'message' => $formatted,
            ...MessageMentions::payload($message, (int) $worker->flowera_user_id),
        ], 201);
    }

    /**
     * Listener heartbeat: keeps this worker shown online while its
     * realtime listener runs. Auth already touches presence; force
     * a write so last_seen stays inside the online window.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['ok' => false, 'message' => 'Token pekerja tidak valid.'], 401);
        }

        WorkerPresence::touch($worker, force: true);

        return response()->json([
            'ok' => true,
            'worker_id' => $worker->id,
            'user_id' => (int) $worker->flowera_user_id,
            'is_online' => true,
            'last_seen_at' => $worker->fresh()?->last_seen_at?->toIso8601String(),
        ]);
    }

    /**
     * Typing indicator for an AI worker: Anto calls typing=true
     * before composing a reply and typing=false after sending, so
     * Pak Riza sees "sedang mengetik..." in header + chat list.
     */
    public function typing(Request $request): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['ok' => false, 'message' => 'Token pekerja tidak valid.'], 401);
        }

        $data = $request->validate([
            'conversation_id' => ['required', 'integer'],
            'typing' => ['required', 'boolean'],
        ]);

        $conversation = Conversation::where('workspace_id', $worker->workspace_id)->find($data['conversation_id']);
        if (! $conversation || ! $this->workerParticipant($worker, $conversation)) {
            return response()->json(['ok' => false, 'message' => 'Pekerja bukan peserta percakapan ini.'], 403);
        }

        $user = User::find($worker->flowera_user_id);
        $recipientIds = $conversation->participants()
            ->where('users.id', '!=', $worker->flowera_user_id)
            ->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        try {
            broadcast(new UserTyping(
                $conversation->id,
                (int) $worker->flowera_user_id,
                $user?->name ?? $worker->name,
                (bool) $data['typing'],
                $recipientIds,
            ));
        } catch (\Throwable $e) {
            report($e);
        }


        return response()->json([
            'ok' => true,
            'conversation_id' => $conversation->id,
            'typing' => (bool) $data['typing'],
        ]);
    }

    /**
     * Set this worker's animated-avatar state (idle/working/building/
     * waking/milestone), like Muse's avatar variants. Broadcasts so
     * open Flowera pages swap the avatar animation without reload.
     */
    public function updateAvatarState(Request $request): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['ok' => false, 'message' => 'Token pekerja tidak valid.'], 401);
        }

        $data = $request->validate([
            'state' => ['required', 'string', 'in:' . implode(',', User::AVATAR_STATES)],
        ]);

        $user = User::find($worker->flowera_user_id);
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'Pengguna pekerja tidak ditemukan.'], 404);
        }

        $user->update(['avatar_state' => $data['state']]);

        try {
            broadcast(new AvatarStateChanged($user->fresh()));
        } catch (\Throwable $e) {
            // State is saved; realtime is best-effort on shared hosting.
            report($e);
        }

        ActivityLog::record($user, "mengubah state animasi avatar menjadi {$data['state']} lewat API pekerja");

        return response()->json([
            'ok' => true,
            'user_id' => $user->id,
            'avatar_state' => $user->avatar_state,
            'avatar_state_label' => $user->avatar_state_label,
            'avatar_url' => $user->avatar_url,
            'avatar_animations' => $user->avatar_animation_urls,
        ]);
    }

    /**
     * Upload this worker's own animated-avatar files per state
     * (idle/working/building/waking/milestone), multipart fields
     * named by state, animated WebP/GIF max 2 MB each, at least
     * one file. Always applies to the worker's own Flowera user;
     * there is no way to target another user. Broadcasts so open
     * pages swap the avatar live.
     */
    public function uploadAvatarAnimations(Request $request): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['ok' => false, 'message' => 'Token pekerja tidak valid.'], 401);
        }

        $user = User::find($worker->flowera_user_id);
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'Pengguna pekerja tidak ditemukan.'], 404);
        }

        $uploadedStates = AvatarAnimations::storeFromRequest($request, $user);
        if ($uploadedStates === null) {
            return response()->json([
                'ok' => false,
                'message' => 'Tidak ada file animasi avatar yang diunggah. Kirim field idle/working/building/waking/milestone.',
            ], 422);
        }

        ActivityLog::record($user, 'mengunggah animasi avatar sendiri lewat API pekerja: ' . implode(', ', $uploadedStates));

        return response()->json([
            'ok' => true,
            'user_id' => $user->id,
            'uploaded_states' => $uploadedStates,
            'avatar_state' => $user->avatar_state,
            'avatar_state_label' => $user->avatar_state_label,
            'avatar_url' => $user->avatar_url,
            'avatar_animations' => $user->avatar_animation_urls,
        ]);
    }

    /**
     * Worker may access a conversation only when it is assigned AND the
     * worker's Flowera user is still a participant. Returns the
     * participant record, or null when access must be denied.
     */
    private function workerParticipant(MuseWorker $worker, Conversation $conversation): ?\App\Models\ConversationParticipant
    {
        if ((int) $conversation->workspace_id !== (int) $worker->workspace_id) {
            return null;
        }
        if (! $worker->conversations()->where('conversations.id', $conversation->id)->exists()) {
            return null;
        }

        return $conversation->participantRecords()
            ->where('user_id', $worker->flowera_user_id)
            ->first();
    }

    private function authenticateWorker(Request $request): ?MuseWorker
    {
        $authHeader = $request->header('Authorization', '');
        if (! preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            return null;
        }

        $tokenHash = hash('sha256', trim($m[1]));

        $worker = MuseWorker::where('status', 'approved')
            ->where('report_token_hash', $tokenHash)
            ->with('user')
            ->first();

        if ($worker) {
            // Any authenticated worker API activity is presence:
            // touch worker + Flowera user last_seen (throttled).
            WorkerPresence::touch($worker);
        }

        return $worker;
    }

    public function disablePair(Request $request, Conversation $conversation): RedirectResponse
    {
        $workers = MuseWorker::all();
        foreach ($workers as $w) {
            if ($w->allConversations()->where('conversations.id', $conversation->id)->exists()) {
                $w->allConversations()->updateExistingPivot($conversation->id, ['is_disabled' => true]);
            }
        }

        ActivityLog::record($request->user(), "menonaktifkan pasangan chat antar-pekerja #{$conversation->id}");

        return back()->with('status', "Akses chat antar-pekerja #{$conversation->id} telah dinonaktifkan.");
    }

    /** Register a private conversation as a task for every approved
     *  worker who participates in it (unless admin disabled it). */
    private function autoRegisterParticipantWorkers(Conversation $conversation): void
    {
        if ($conversation->isGroup()) {
            return;
        }
        $participantIds = $conversation->participants()->pluck('users.id')->all();
        MuseWorker::where('status', 'approved')
            ->whereIn('flowera_user_id', $participantIds)
            ->get()
            ->each(function (MuseWorker $w) use ($conversation) {
                if (! $w->allConversations()->where('conversations.id', $conversation->id)->exists()) {
                    $w->allConversations()->attach($conversation->id, ['is_disabled' => false]);
                }
            });
    }

    /** Private chats with the founder (Pak Riza) and every other
     *  approved worker, registered as task conversations. */
    private function ensurePeerConversations(MuseWorker $worker): void
    {
        WorkerPrivateChats::ensureFor($worker);
    }

    private function getPeerPairs($workers)
    {
        $workerUserIds = $workers->pluck('flowera_user_id')->all();
        if (count($workerUserIds) < 2) {
            return collect();
        }

        return Conversation::where('type', 'private')
            ->whereHas('participants', fn ($q) => $q->whereIn('users.id', $workerUserIds), '=', 2)
            ->with('participants')
            ->orderByDesc('last_message_at')
            ->get();
    }
}
