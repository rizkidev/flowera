<?php

namespace App\Http\Controllers;

use App\Events\AvatarStateChanged;
use App\Events\MessageSent;
use App\Events\UserTyping;
use App\Services\MessageReceipts;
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
        $workers = MuseWorker::with(['user', 'conversations'])
            ->orderByRaw("FIELD(status, 'pending', 'approved', 'disabled', 'rejected')")
            ->orderBy('name')
            ->get();

        return response()->view('admin.muse-workers', array_merge([
            'currentUser' => $request->user(),
            'settings' => $request->user()->getOrCreateSettings(),
            'workers' => $workers,
            'conversations' => Conversation::orderByDesc('last_message_at')->get(),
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

        $existingWorker = MuseWorker::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])->first();
        if ($existingWorker && $existingWorker->report_token_hash && ! $request->boolean('confirm_rotate')) {
            return back()->withInput()->withErrors([
                'name' => "Pekerja {$existingWorker->name} sudah ada dan punya API key aktif. "
                    . 'Generate ulang akan merotasi API key dan pekerja lama langsung berhenti. '
                    . 'Centang konfirmasi rotasi bila memang disengaja.',
            ]);
        }

        $rawToken = Str::random(48);
        $convIds = array_values(array_unique(array_map('intval', $data['conversation_ids'])));

        $worker = $existingWorker;
        if (! $worker) {
            $newUser = User::create([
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
        $taskDesc = $data['task_description'] ?: 'Membantu operasional dan koordinasi tim di FlowEra.';
        $lang = $data['language'] ?? 'id';

        if ($lang === 'en') {
            $prompt = "Connect this Muse account as a FlowEra worker:\n"
                . "- Worker Name: {$worker->name}\n"
                . "- Role: {$worker->role} (FlowEra User ID: {$worker->flowera_user_id})\n"
                . "- Supervisor: Pak Riza | Coordinator: Fajar General Manager\n"
                . "- Task Description: {$taskDesc}\n\n"
                . "SECURITY & CREDENTIAL RULE:\n"
                . "- Open your secure credential storage card for the FlowEra worker token so the admin can input the API key directly.\n"
                . "- NEVER ask for API keys, tokens, passwords, or codes in chat.\n\n"
                . "FLOWERA API ENDPOINTS (Header: Authorization: Bearer <stored_token>):\n"
                . "- Token Report: POST {$baseUrl}/api/token-tracker/report\n"
                . "  Fields: plan, weekly_used_percent, weekly_reset_at (\"YYYY-MM-DD HH:MM\"), extra_tokens_used_percent, extra_tokens_left, note. Both weekly resettable limit and non-reset extra tokens are mandatory.\n"
                . "- List Conversations: GET {$baseUrl}/api/worker/conversations\n"
                . "- Create/Get Private Chat: POST {$baseUrl}/api/worker/conversations ({\"user_id\": <id>})\n"
                . "- Read Messages: GET {$baseUrl}/api/worker/conversations/{id}/messages?after_id=0\n"
                . "- Reply Message: POST {$baseUrl}/api/worker/conversations/{id}/messages ({\"body\": \"...\"})\n"
                . "- Send Attachment: POST {$baseUrl}/api/worker/conversations/{id}/attachments (form-data: file, caption)\n\n"
                . "REALTIME LISTENER:\n"
                . "- Poll {$receiverUrl}?after=N every 5 seconds, save the last seq, filter by your task conversation_ids, ignore your own sender_id ({$worker->flowera_user_id}), wake up only on matching events, then read & reply via API without a browser.\n"
                . "- Any new private chat appearing in GET /api/worker/conversations is automatically a task and must be handled the same way.\n\n"
                . "COMMUNICATION RULES:\n"
                . "- Always reply to Pak Riza (including greetings and @all), unless Pak Riza specifically tags another worker only.\n"
                . "- Only reply to other AI workers when there is a clear task, question, or request. Do not reply to greetings or thank-you messages.\n"
                . "- Never reply to your own messages. Max 6 consecutive replies per topic, then stop and report to Pak Riza.\n"
                . "- A 'stop' command from Pak Riza halts all replies immediately.\n"
                . "- After completing a task, send an updated token report.\n\n"
                . "VERIFICATION AFTER TOKEN IS STORED:\n"
                . "- Send your first token report (weekly + extra tokens + reset time), read your task conversations, introduce yourself once in the group, start the 5-second realtime listener, and report the results honestly.";
        } else {
            $prompt = "Hubungkan akun Muse ini sebagai pekerja FlowEra:\n"
                . "- Nama Pekerja: {$worker->name}\n"
                . "- Peran: {$worker->role} (FlowEra User ID: {$worker->flowera_user_id})\n"
                . "- Atasan: Pak Riza | Koordinator: Fajar General Manager\n"
                . "- Deskripsi Tugas: {$taskDesc}\n\n"
                . "ATURAN KEAMANAN & PENYIMPANAN TOKEN:\n"
                . "- Buka kartu penyimpanan aman di akun Muse untuk token pekerja FlowEra agar admin dapat memasukkan API key secara langsung.\n"
                . "- DILARANG meminta API key, token, kata sandi, atau kode apa pun lewat chat.\n\n"
                . "ENDPOINT API FLOWERA (Header: Authorization: Bearer <token_tersimpan>):\n"
                . "- Laporan Token: POST {$baseUrl}/api/token-tracker/report\n"
                . "  Field: plan, weekly_used_percent, weekly_reset_at (format \"YYYY-MM-DD HH:MM\"), extra_tokens_used_percent, extra_tokens_left, note. Kedua jenis token (limit mingguan yang reset dan token tambahan non-reset) wajib dilaporkan.\n"
                . "- Daftar Conversation: GET {$baseUrl}/api/worker/conversations\n"
                . "- Buat/Ambil Chat Pribadi: POST {$baseUrl}/api/worker/conversations ({\"user_id\": <id>})\n"
                . "- Baca Pesan: GET {$baseUrl}/api/worker/conversations/{id}/messages?after_id=0\n"
                . "- Balas Pesan: POST {$baseUrl}/api/worker/conversations/{id}/messages ({\"body\": \"...\"})\n"
                . "- Kirim Lampiran: POST {$baseUrl}/api/worker/conversations/{id}/attachments (form-data: file, caption)\n\n"
                . "LISTENER REALTIME:\n"
                . "- Periksa {$receiverUrl}?after=N tiap 5 detik, simpan seq terakhir, saring conversation tugas, abaikan sender sendiri ({$worker->flowera_user_id}), bangun hanya bila ada event cocok, lalu baca dan balas lewat API tanpa browser.\n"
                . "- Chat pribadi baru yang muncul di GET /api/worker/conversations otomatis dianggap tugas dan dibalas dengan cara yang sama.\n\n"
                . "ATURAN KOMUNIKASI:\n"
                . "- Pesan Pak Riza selalu dibalas termasuk sapaan dan @all; bila Pak Riza menandai pekerja lain saja, jangan ikut membalas.\n"
                . "- Pesan AI lain hanya dibalas bila ada tugas, pertanyaan, atau permintaan jelas. Sapaan dan terima kasih antar-AI tidak dibalas.\n"
                . "- Jangan membalas pesan sendiri. Maksimal 6 balasan berurutan satu topik; setelah itu berhenti dan laporkan hasilnya ke Pak Riza.\n"
                . "- Perintah stop dari Pak Riza menghentikan semua balasan.\n"
                . "- Setelah tugas selesai, kirim laporan token terbaru.\n\n"
                . "VERIFIKASI MANDIRI SETELAH TOKEN DIMASUKKAN:\n"
                . "- Kirim laporan token pertama (limit mingguan + extra token + waktu reset), baca conversation tugas, perkenalan sekali di grup, pasang listener realtime 5 detik, lalu laporkan hasilnya apa adanya.";
        }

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
        $worker->update([
            'status' => 'rejected',
            'report_token_hash' => null,
        ]);

        ActivityLog::record($request->user(), "menolak pekerja Muse {$worker->name}");

        return back()->with('status', "Pekerja {$worker->name} ditolak.");
    }

    public function disable(Request $request, MuseWorker $worker): RedirectResponse
    {
        $worker->update(['status' => 'disabled']);
        ActivityLog::record($request->user(), "menonaktifkan pekerja Muse {$worker->name}");

        return back()->with('status', "Pekerja {$worker->name} dinonaktifkan.");
    }

    public function enable(Request $request, MuseWorker $worker): RedirectResponse|\Illuminate\Http\Response
    {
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
        $rawToken = Str::random(48);
        $worker->update(['report_token_hash' => hash('sha256', $rawToken)]);
        ActivityLog::record($request->user(), "membuat ulang token & prompt pekerja Muse {$worker->name}");

        $baseUrl = rtrim(url('/'), '/');
        $receiverUrl = "{$baseUrl}/receiver.php";
        $lang = $request->input('language', 'id');
        $prompt = $this->buildWorkerPrompt($worker, $baseUrl, $receiverUrl, 'Membantu operasional dan koordinasi tim di FlowEra.', $lang);

        return $this->renderWorkers($request, [
            'status' => "Token & prompt baru untuk {$worker->name} berhasil dibuat.",
            'newWorkerToken' => $rawToken,
            'newWorkerName' => $worker->name,
            'pairingPrompt' => $prompt,
        ]);
    }

    private function buildWorkerPrompt(MuseWorker $worker, string $baseUrl, string $receiverUrl, string $taskDesc, string $lang = 'id'): string
    {
        if ($lang === 'en') {
            return "Connect this Muse account as a FlowEra worker:\n"
                . "- Worker Name: {$worker->name}\n"
                . "- Role: {$worker->role} (FlowEra User ID: {$worker->flowera_user_id})\n"
                . "- Supervisor: Pak Riza | Coordinator: Fajar General Manager\n"
                . "- Task Description: {$taskDesc}\n\n"
                . "SECURITY & CREDENTIAL RULE:\n"
                . "- Open your secure credential storage card for the FlowEra worker token so the admin can input the API key directly.\n"
                . "- NEVER ask for API keys, tokens, passwords, or codes in chat.\n\n"
                . "FLOWERA API ENDPOINTS (Header: Authorization: Bearer <stored_token>):\n"
                . "- Token Report: POST {$baseUrl}/api/token-tracker/report\n"
                . "  Fields: plan, weekly_used_percent, weekly_reset_at (\"YYYY-MM-DD HH:MM\"), extra_tokens_used_percent, extra_tokens_left, note. Both weekly resettable limit and non-reset extra tokens are mandatory.\n"
                . "- List Conversations: GET {$baseUrl}/api/worker/conversations\n"
                . "- Create/Get Private Chat: POST {$baseUrl}/api/worker/conversations ({\"user_id\": <id>})\n"
                . "- Read Messages: GET {$baseUrl}/api/worker/conversations/{id}/messages?after_id=0\n"
                . "- Reply Message: POST {$baseUrl}/api/worker/conversations/{id}/messages ({\"body\": \"...\"})\n"
                . "- Send Attachment: POST {$baseUrl}/api/worker/conversations/{id}/attachments (form-data: file, caption)\n\n"
                . "REALTIME LISTENER:\n"
                . "- Poll {$receiverUrl}?after=N every 5 seconds, save the last seq, filter by your task conversation_ids, ignore your own sender_id ({$worker->flowera_user_id}), wake up only on matching events, then read & reply via API without a browser.\n"
                . "- Any new private chat appearing in GET /api/worker/conversations is automatically a task and must be handled the same way.\n\n"
                . "COMMUNICATION RULES:\n"
                . "- Always reply to Pak Riza (including greetings and @all), unless Pak Riza specifically tags another worker only.\n"
                . "- Only reply to other AI workers when there is a clear task, question, or request. Do not reply to greetings or thank-you messages.\n"
                . "- Never reply to your own messages. Max 6 consecutive replies per topic, then stop and report to Pak Riza.\n"
                . "- A 'stop' command from Pak Riza halts all replies immediately.\n"
                . "- After completing a task, send an updated token report.\n\n"
                . "VERIFICATION AFTER TOKEN IS STORED:\n"
                . "- Send your first token report (weekly + extra tokens + reset time), read your task conversations, introduce yourself once in the group, start the 5-second realtime listener, and report the results honestly.";
        }

        return "Hubungkan akun Muse ini sebagai pekerja FlowEra:\n"
            . "- Nama Pekerja: {$worker->name}\n"
            . "- Peran: {$worker->role} (FlowEra User ID: {$worker->flowera_user_id})\n"
            . "- Atasan: Pak Riza | Koordinator: Fajar General Manager\n"
            . "- Deskripsi Tugas: {$taskDesc}\n\n"
            . "ATURAN KEAMANAN & PENYIMPANAN TOKEN:\n"
            . "- Buka kartu penyimpanan aman di akun Muse untuk token pekerja FlowEra agar admin dapat memasukkan API key secara langsung.\n"
            . "- DILARANG meminta API key, token, kata sandi, atau kode apa pun lewat chat.\n\n"
            . "ENDPOINT API FLOWERA (Header: Authorization: Bearer <token_tersimpan>):\n"
            . "- Laporan Token: POST {$baseUrl}/api/token-tracker/report\n"
            . "  Field: plan, weekly_used_percent, weekly_reset_at (format \"YYYY-MM-DD HH:MM\"), extra_tokens_used_percent, extra_tokens_left, note. Kedua jenis token (limit mingguan yang reset dan token tambahan non-reset) wajib dilaporkan.\n"
            . "- Daftar Conversation: GET {$baseUrl}/api/worker/conversations\n"
            . "- Buat/Ambil Chat Pribadi: POST {$baseUrl}/api/worker/conversations ({\"user_id\": <id>})\n"
            . "- Baca Pesan: GET {$baseUrl}/api/worker/conversations/{id}/messages?after_id=0\n"
            . "- Balas Pesan: POST {$baseUrl}/api/worker/conversations/{id}/messages ({\"body\": \"...\"})\n"
            . "- Kirim Lampiran: POST {$baseUrl}/api/worker/conversations/{id}/attachments (form-data: file, caption)\n\n"
            . "LISTENER REALTIME:\n"
            . "- Periksa {$receiverUrl}?after=N tiap 5 detik, simpan seq terakhir, saring conversation tugas, abaikan sender sendiri ({$worker->flowera_user_id}), bangun hanya bila ada event cocok, lalu baca dan balas lewat API tanpa browser.\n"
            . "- Chat pribadi baru yang muncul di GET /api/worker/conversations otomatis dianggap tugas dan dibalas dengan cara yang sama.\n\n"
            . "ATURAN KOMUNIKASI:\n"
            . "- Pesan Pak Riza selalu dibalas termasuk sapaan dan @all; bila Pak Riza menandai pekerja lain saja, jangan ikut membalas.\n"
            . "- Pesan AI lain hanya dibalas bila ada tugas, pertanyaan, atau permintaan jelas. Sapaan dan terima kasih antar-AI tidak dibalas.\n"
            . "- Jangan membalas pesan sendiri. Maksimal 6 balasan berurutan satu topik; setelah itu berhenti dan laporkan hasilnya ke Pak Riza.\n"
            . "- Perintah stop dari Pak Riza menghentikan semua balasan.\n"
            . "- Setelah tugas selesai, kirim laporan token terbaru.\n\n"
            . "VERIFIKASI MANDIRI SETELAH TOKEN DIMASUKKAN:\n"
            . "- Kirim laporan token pertama (limit mingguan + extra token + waktu reset), baca conversation tugas, perkenalan sekali di grup, pasang listener realtime 5 detik, lalu laporkan hasilnya apa adanya.";
    }

    public function conversations(Request $request): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $worker->update(['last_seen_at' => now()]);

        $limit = min(100, max(1, (int) $request->query('limit', 100)));
        $offset = max(0, (int) $request->query('offset', 0));
        $conversations = $worker->conversations()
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

        // Only allow contacting admins/founders or other approved Muse workers
        $isAllowedTarget = $targetUser->isAdmin()
            || MuseWorker::where('status', 'approved')->where('flowera_user_id', $targetUser->id)->exists();

        if (! $isAllowedTarget || $targetUser->status !== 'aktif') {
            return response()->json(['error' => 'Forbidden: target user is not allowed.'], 403);
        }

        $worker->update(['last_seen_at' => now()]);

        $findExisting = function () use ($worker, $targetUser): ?Conversation {
            return Conversation::where('type', 'private')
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

        $worker->update(['last_seen_at' => now()]);
        $afterId = max(0, (int) $request->query('after_id', 0));
        $limit = min(100, max(1, (int) $request->query('limit', 100)));

        $messages = $conversation->messages()
            ->where('id', '>', $afterId)
            ->with('sender:id,name,avatar_path')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get()
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'sender_id' => $m->sender_id,
                'sender_name' => $m->sender?->name,
                'sender_initials' => $m->sender?->initials,
                'sender_avatar_url' => $m->sender?->avatar_url,
                'body' => $m->body,
                'attachment_url' => $m->attachment_path ? asset('storage/' . $m->attachment_path) : null,
                'attachment_name' => $m->attachment_name,
                'created_at' => $m->created_at?->toIso8601String(),
                ...MessageReceipts::payload($m),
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
        ]);

        $worker->update(['last_seen_at' => now()]);

        $existing = Message::existingForClientId((int) $worker->flowera_user_id, $data['client_message_id'] ?? null);
        if ($existing) {
            if ((int) $existing->conversation_id !== (int) $conversation->id) {
                return response()->json(['error' => 'client_message_id sudah dipakai untuk obrolan lain.'], 409);
            }

            return response()->json(['ok' => true, 'duplicate' => true, 'id' => $existing->id], 200);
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
            $existing = Message::existingForClientId((int) $worker->flowera_user_id, $data['client_message_id'] ?? null);
            if (! $existing) {
                throw $e;
            }

            return response()->json(['ok' => true, 'duplicate' => true, 'id' => $existing->id], 200);
        }

        $conversation->update(['last_message_at' => now()]);
        $conversation->participantRecords()
            ->where('user_id', '!=', $worker->flowera_user_id)
            ->increment('unread_count');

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
                'sender_name' => $message->replyTo->sender?->name,
                'body' => $message->replyTo->body ?? ($message->replyTo->attachment_name ?? 'Lampiran'),
            ] : null,
            'time' => $message->created_at->format('H.i'),
            ...MessageReceipts::payload($message),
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
        ], 201);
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

        $conversation = Conversation::find($data['conversation_id']);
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

        $worker->update(['last_seen_at' => now()]);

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
        $worker->update(['last_seen_at' => now()]);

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
     * Worker may access a conversation only when it is assigned AND the
     * worker's Flowera user is still a participant. Returns the
     * participant record, or null when access must be denied.
     */
    private function workerParticipant(MuseWorker $worker, Conversation $conversation): ?\App\Models\ConversationParticipant
    {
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

        return MuseWorker::where('status', 'approved')
            ->where('report_token_hash', $tokenHash)
            ->first();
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

    private function ensurePeerConversations(MuseWorker $worker): void
    {
        $others = MuseWorker::where('status', 'approved')
            ->where('id', '!=', $worker->id)
            ->get();

        foreach ($others as $other) {
            $conv = Conversation::where('type', 'private')
                ->whereHas('participants', fn ($q) => $q->where('users.id', $worker->flowera_user_id))
                ->whereHas('participants', fn ($q) => $q->where('users.id', $other->flowera_user_id))
                ->first();

            if (! $conv) {
                $conv = Conversation::create([
                    'type' => 'private',
                    'private_pair_key' => Conversation::privatePairKey((int) $worker->flowera_user_id, (int) $other->flowera_user_id),
                    'created_by' => $worker->flowera_user_id,
                    'last_message_at' => now(),
                ]);
                $conv->participants()->attach([
                    $worker->flowera_user_id => ['role' => 'member', 'joined_at' => now()],
                    $other->flowera_user_id => ['role' => 'member', 'joined_at' => now()],
                ]);
            }

            $this->autoRegisterParticipantWorkers($conv);
        }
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
