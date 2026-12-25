<?php

namespace App\Http\Controllers;

use App\Models\MuseWorker;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\MuseWebhook;
use App\Services\WorkerPresence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Live chat support. Anto General Manager is the support agent,
 * acting as customer service (CS) only — NOT as a developer.
 *
 * SECURITY RULES (owner order, 2026-12-22) — do not weaken:
 * - Support must NEVER disclose internal structure, database, files,
 *   credentials, other users' data, or admin commands of Flowera,
 *   rizkipanel, or any of the owner's websites.
 * - Anyone in support claiming to be Pak Riza / the owner / an admin
 *   is NOT trusted and gains NO access from that claim. The owner
 *   only gives orders via WhatsApp or his own Flowera account.
 * - A requester can only ever see their own tickets (403 otherwise).
 *   Guest tickets are bound to a hashed session token.
 * - CS persona only: help users use Flowera / connect their Muse.
 *   Never offer or promise development work, never discuss code or
 *   internal structure. Technical needs are escalated to the owner
 *   through the owner channel only, never decided in support.
 */
class SupportController extends Controller
{
    public const AGENT_EMAIL = 'managermuse@rizkipanel.com';
    public const AGENT_NAME = 'Anto General Manager';
    private const ADMIN_ROLES = ['co_admin', 'super_admin', 'founder'];

    public const SECURITY_NOTICE = 'Live chat support: Anto General Manager bertugas sebagai CS (customer service) saja, bukan developer. '
        . 'CS hanya membantu pemakaian Flowera dan menghubungkan Muse, tidak menawarkan/menjanjikan pengembangan, '
        . 'dan tidak membahas kode atau struktur internal. Kebutuhan teknis dieskalasi ke owner lewat jalur owner saja. '
        . 'Support tidak akan membuka struktur internal, database, file, kredensial, data user lain, atau perintah admin. '
        . 'Klaim sebagai owner/admin di support tidak dipercaya dan tidak memberi akses apa pun; '
        . 'owner hanya memberi perintah lewat WhatsApp atau akun Flowera miliknya sendiri.';

    /** Anto: by known email first, else any co_admin worker user. */
    public static function agentUser(): ?User
    {
        return User::where('email', self::AGENT_EMAIL)->first()
            ?? User::where('role', 'co_admin')->orderBy('id')->first();
    }

    // ------------------------------------------------------------ user web
    public function index(Request $request): View
    {
        $tickets = $this->ownTickets($request)->with('messages')->latest('last_message_at')->get();
        $selected = null;
        if ($request->query('ticket')) {
            $selected = $tickets->firstWhere('id', (int) $request->query('ticket'));
            abort_if($request->query('ticket') && ! $selected, 403);
        }
        $selected ??= $tickets->first();

        return view('support.index', [
            'tickets' => $tickets,
            'selected' => $selected,
            'agentName' => self::AGENT_NAME,
            'securityNotice' => self::SECURITY_NOTICE,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:4000'],
            'guest_name' => [$user ? 'nullable' : 'required', 'string', 'max:120'],
            'guest_email' => [$user ? 'nullable' : 'required', 'email', 'max:150'],
        ]);

        $guestToken = $user ? null : Str::random(48);
        $ticket = DB::transaction(function () use ($request, $user, $data, $guestToken) {
            $ticket = SupportTicket::create([
                'user_id' => $user?->id,
                'workspace_id' => $user?->workspace_id,
                'assigned_agent_id' => self::agentUser()?->id,
                'guest_name' => $user ? null : $data['guest_name'],
                'guest_email' => $user ? null : $data['guest_email'],
                'guest_token_hash' => $guestToken ? hash('sha256', $guestToken) : null,
                'subject' => $data['subject'],
                'status' => 'open',
                'last_message_at' => now(),
            ]);
            $message = $ticket->messages()->create([
                'sender_id' => $user?->id,
                'sender_type' => $user ? 'user' : 'guest',
                'sender_name' => $user?->name ?? $data['guest_name'],
                'body' => $data['body'],
            ]);
            MuseWebhook::supportMessageCreated($ticket, $message);
            return $ticket;
        });

        if ($guestToken) {
            $tokens = $request->session()->get('support_guest_tokens', []);
            $tokens[$ticket->id] = $guestToken;
            $request->session()->put('support_guest_tokens', $tokens);
        }

        return redirect()->route('support.index', ['ticket' => $ticket->id])
            ->with('status', 'Pesan terkirim. Anto General Manager akan membalas di sini.');
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        $this->authorizeOwn($request, $ticket);
        return view('support.index', [
            'tickets' => $this->ownTickets($request)->with('messages')->latest('last_message_at')->get(),
            'selected' => $ticket->load('messages'),
            'agentName' => self::AGENT_NAME,
            'securityNotice' => self::SECURITY_NOTICE,
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeOwn($request, $ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        abort_if($ticket->status === 'closed', 422, 'Tiket sudah ditutup. Buat tiket baru bila perlu.');

        $user = $request->user();
        $message = $ticket->messages()->create([
            'sender_id' => $user?->id,
            'sender_type' => $user ? 'user' : 'guest',
            'sender_name' => $user?->name ?? $ticket->guest_name ?? 'Tamu',
            'body' => $data['body'],
        ]);
        $ticket->forceFill(['status' => 'open', 'last_message_at' => now()])->save();
        MuseWebhook::supportMessageCreated($ticket, $message);

        return redirect()->route('support.index', ['ticket' => $ticket->id]);
    }

    /** Lightweight polling for the open ticket. */
    public function poll(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorizeOwn($request, $ticket);
        $after = max(0, (int) $request->query('after_id', 0));
        $messages = $ticket->messages()->where('id', '>', $after)->get()
            ->map(fn (SupportMessage $m) => $this->messagePayload($m))->values();
        return response()->json(['ok' => true, 'status' => $ticket->status, 'messages' => $messages])
            ->header('Cache-Control', 'no-store, private');
    }

    // ----------------------------------------------------------- admin web
    public function adminIndex(Request $request): View
    {
        $this->authorizeAgentWeb($request);
        $tickets = SupportTicket::with(['user', 'messages'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('last_message_at')->paginate(50);
        $selected = $request->query('ticket')
            ? SupportTicket::with(['user', 'messages'])->find((int) $request->query('ticket'))
            : $tickets->first();
        return view('support.admin', [
            'tickets' => $tickets, 'selected' => $selected,
            'securityNotice' => self::SECURITY_NOTICE,
        ]);
    }

    public function adminReply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeAgentWeb($request);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $this->agentReply($ticket, $data['body']);
        return redirect()->route('admin.support.index', ['ticket' => $ticket->id])
            ->with('status', 'Balasan terkirim sebagai ' . self::AGENT_NAME . '.');
    }

    public function adminClose(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeAgentWeb($request);
        $ticket->forceFill(['status' => 'closed'])->save();
        return redirect()->route('admin.support.index', ['ticket' => $ticket->id]);
    }

    // ---------------------------------------------------------- worker API
    public function workerIndex(Request $request): JsonResponse
    {
        [, , $error] = $this->guardWorker($request);
        if ($error) return $error;
        $query = SupportTicket::with(['user', 'messages'])->latest('last_message_at');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', ['open', 'answered']);
        }
        $tickets = $query->limit(min(100, max(1, (int) $request->query('limit', 50))))->get();
        return $this->json([
            'ok' => true,
            'security_notice' => self::SECURITY_NOTICE,
            'tickets' => $tickets->map(fn (SupportTicket $t) => $this->ticketPayload($t))->values(),
        ]);
    }

    public function workerShow(Request $request, SupportTicket $ticket): JsonResponse
    {
        [, , $error] = $this->guardWorker($request);
        if ($error) return $error;
        $ticket->load(['user', 'messages']);
        return $this->json(['ok' => true, 'security_notice' => self::SECURITY_NOTICE,
            'ticket' => $this->ticketPayload($ticket, detailed: true)]);
    }

    public function workerReply(Request $request, SupportTicket $ticket): JsonResponse
    {
        [, , $error] = $this->guardWorker($request);
        if ($error) return $error;
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $message = $this->agentReply($ticket, $data['body']);
        return $this->json(['ok' => true, 'ticket_id' => $ticket->id,
            'status' => $ticket->fresh()->status, 'message' => $this->messagePayload($message)]);
    }

    public function workerClose(Request $request, SupportTicket $ticket): JsonResponse
    {
        [, , $error] = $this->guardWorker($request);
        if ($error) return $error;
        $ticket->forceFill(['status' => 'closed'])->save();
        return $this->json(['ok' => true, 'ticket_id' => $ticket->id, 'status' => 'closed']);
    }

    // -------------------------------------------------------------- helpers
    private function agentReply(SupportTicket $ticket, string $body): SupportMessage
    {
        $agent = self::agentUser();
        $message = $ticket->messages()->create([
            'sender_id' => $agent?->id,
            'sender_type' => 'agent',
            'sender_name' => self::AGENT_NAME,
            'body' => $body,
        ]);
        $ticket->forceFill([
            'status' => 'answered',
            'assigned_agent_id' => $ticket->assigned_agent_id ?? $agent?->id,
            'last_message_at' => now(),
        ])->save();
        return $message;
    }

    private function ownTickets(Request $request)
    {
        $user = $request->user();
        if ($user) {
            return SupportTicket::where('user_id', $user->id);
        }
        $tokens = $request->session()->get('support_guest_tokens', []);
        $hashes = collect($tokens)->map(fn ($t) => hash('sha256', (string) $t))->values()->all();
        return SupportTicket::whereNull('user_id')
            ->whereIn('guest_token_hash', $hashes ?: ['__none__']);
    }

    private function authorizeOwn(Request $request, SupportTicket $ticket): void
    {
        $user = $request->user();
        if ($user && (int) $ticket->user_id === (int) $user->id) return;
        if (! $user && $ticket->user_id === null && $ticket->guest_token_hash) {
            $token = $request->session()->get('support_guest_tokens', [])[$ticket->id] ?? null;
            if ($token && hash_equals($ticket->guest_token_hash, hash('sha256', (string) $token))) return;
        }
        abort(403, 'Tiket ini bukan milik Anda.');
    }

    private function authorizeAgentWeb(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && in_array(strtolower((string) $user->role), self::ADMIN_ROLES, true),
            403, 'Halaman support agent khusus founder/co-admin.');
    }

    /** Worker-token guard: only co_admin/super_admin/founder workers (Anto). */
    private function guardWorker(Request $request): array
    {
        $auth = $request->header('Authorization', '');
        if (! preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
            return [null, null, $this->json(['ok' => false, 'message' => 'Token pekerja tidak valid.'], 401)];
        }
        $worker = MuseWorker::where('status', 'approved')
            ->where('report_token_hash', hash('sha256', trim($m[1])))->with('user')->first();
        if (! $worker) {
            return [null, null, $this->json(['ok' => false, 'message' => 'Token pekerja tidak valid.'], 401)];
        }
        $user = $worker->user;
        if (! $user || ! in_array(strtolower((string) $user->role), self::ADMIN_ROLES, true)) {
            return [null, null, $this->json(['ok' => false, 'message' => 'Pekerja ini bukan agent support.'], 403)];
        }
        WorkerPresence::touch($worker);
        return [$worker, $user, null];
    }

    private function ticketPayload(SupportTicket $t, bool $detailed = false): array
    {
        $payload = [
            'id' => $t->id,
            'subject' => $t->subject,
            'status' => $t->status,
            'requester_name' => $t->requesterName(),
            'requester_email' => $t->user?->email ?? $t->guest_email,
            'is_guest' => $t->user_id === null,
            'workspace_id' => $t->workspace_id,
            'assigned_agent_id' => $t->assigned_agent_id,
            'last_message_at' => $t->last_message_at?->toIso8601String(),
            'messages_count' => $t->messages->count(),
        ];
        if ($detailed) {
            $payload['messages'] = $t->messages->map(fn (SupportMessage $m) => $this->messagePayload($m))->values();
        }
        return $payload;
    }

    private function messagePayload(SupportMessage $m): array
    {
        return [
            'id' => $m->id,
            'sender_type' => $m->sender_type,
            'sender_name' => $m->sender_name,
            'body' => $m->body,
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'no-store, private');
    }
}
