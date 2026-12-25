<?php
namespace App\Http\Controllers;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\MuseWorker;
use App\Models\User;
use App\Services\WorkerPrivateChats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MyMuseController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->render($request);
    }
    private function render(Request $request, array $extra = []): Response
    {
        $user = $request->user();
        $user->ensureWorkspace();
        $workers = MuseWorker::with(['user', 'conversations:id,name,type'])
            ->where('workspace_id', $user->workspace_id)
            ->when(! $user->isGlobalAdmin(), fn ($q) => $q->where('owner_user_id', $user->id))
            ->orderBy('name')->get();
        $groups = Conversation::where('type', 'group')
            ->where('workspace_id', $user->workspace_id)
            ->whereHas('participants', fn ($q) => $q->where('users.id', $user->id))
            ->orderByDesc('last_message_at')->get();
        return response()->view('my-muse.index', array_merge([
            'currentUser' => $user,
            'settings' => $user->getOrCreateSettings(),
            'workers' => $workers,
            'groups' => $groups,
            'status' => session('status'),
            'newWorkerToken' => null,
            'newWorkerName' => null,
            'pairingPrompt' => null,
        ], $extra))->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
    public function store(Request $request): Response
    {
        $owner = $request->user();
        $owner->ensureWorkspace();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:120'],
            'account_label' => ['nullable', 'string', 'max:120'],
            'task_description' => ['nullable', 'string', 'max:500'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => ['integer', 'exists:conversations,id'],
        ]);
        $rawToken = Str::random(48);
        $workerUser = User::create([
            'workspace_id' => $owner->workspace_id,
            'name' => $data['name'],
            'email' => 'muse.' . Str::lower(Str::random(10)) . '@flowera.id',
            'password' => Hash::make(Str::random(32)),
            'division' => $data['role'],
            'job_title' => $data['role'],
            'role' => 'staff',
            'status' => 'aktif',
            'email_verified_at' => now(),
        ]);
        $workerUser->getOrCreateSettings();
        $worker = MuseWorker::create([
            'workspace_id' => $owner->workspace_id,
            'owner_user_id' => $owner->id,
            'name' => $data['name'],
            'role' => $data['role'],
            'flowera_user_id' => $workerUser->id,
            'account_label' => $data['account_label'] ?? 'akun saya',
            'report_token_hash' => hash('sha256', $rawToken),
            'status' => 'approved',
            'last_seen_at' => now(),
        ]);
        // Private chat owner <-> own Muse, automatically.
        WorkerPrivateChats::ensurePairBetween($workerUser->id, $owner->id);
        // Optional groups: only own workspace + owner participant.
        foreach (array_unique(array_map('intval', $data['group_ids'] ?? [])) as $groupId) {
            $group = Conversation::where('id', $groupId)->where('type', 'group')
                ->where('workspace_id', $owner->workspace_id)
                ->whereHas('participants', fn ($q) => $q->where('users.id', $owner->id))
                ->first();
            if (! $group) continue;
            if (! $group->participants()->where('users.id', $workerUser->id)->exists()) {
                $group->participants()->attach($workerUser->id, ['role' => 'member', 'joined_at' => now()]);
            }
            if (! $worker->allConversations()->where('conversations.id', $group->id)->exists()) {
                $worker->allConversations()->attach($group->id, ['is_disabled' => false]);
            }
        }
        ActivityLog::record($owner, "membuat Muse sendiri {$worker->name}");
        return $this->render($request, [
            'status' => "Muse {$worker->name} siap. Salin API key sekali ini ke kartu aman akun Muse Anda, lalu tempel prompt-nya.",
            'newWorkerToken' => $rawToken,
            'newWorkerName' => $worker->name,
            'pairingPrompt' => $this->prompt($worker, $owner, $data['task_description'] ?? 'Help the workspace owner.'),
        ]);
    }
    public function regenerate(Request $request, MuseWorker $worker): Response
    {
        $this->authorizeOwn($request, $worker);
        $rawToken = Str::random(48);
        $worker->update(['report_token_hash' => hash('sha256', $rawToken), 'status' => 'approved']);
        return $this->render($request, [
            'status' => "API key baru untuk {$worker->name} dibuat. Key lama berhenti.",
            'newWorkerToken' => $rawToken,
            'newWorkerName' => $worker->name,
            'pairingPrompt' => $this->prompt($worker, $request->user(), 'Help the workspace owner.'),
        ]);
    }
    public function disable(Request $request, MuseWorker $worker): RedirectResponse
    {
        $this->authorizeOwn($request, $worker);
        $worker->update(['status' => 'disabled']);
        return back()->with('status', "Muse {$worker->name} dinonaktifkan.");
    }
    public function enable(Request $request, MuseWorker $worker): RedirectResponse
    {
        $this->authorizeOwn($request, $worker);
        $worker->update(['status' => 'approved']);
        return back()->with('status', "Muse {$worker->name} diaktifkan.");
    }
    private function authorizeOwn(Request $request, MuseWorker $worker): void
    {
        $user = $request->user();
        abort_unless($user->isGlobalAdmin() || ((int) $worker->owner_user_id === (int) $user->id && (int) $worker->workspace_id === (int) $user->workspace_id), 403);
    }
    private function prompt(MuseWorker $worker, User $owner, string $task): string
    {
        $base = rtrim(url('/'), '/');
        return "Connect this Muse account as my FlowEra worker:\n"
            . "- Worker Name: {$worker->name}\n- Role: {$worker->role} (FlowEra User ID: {$worker->flowera_user_id})\n"
            . "- Owner: {$owner->name} (User ID: {$owner->id}). Follow the owner's instructions.\n- Task: {$task}\n\n"
            . "ONE PROMPT INCLUDES TOKEN CONNECTION: This single prompt already includes the secure token connection, mandatory token report, heartbeat, and realtime listener setup below. Do not ask for a separate token prompt.\n"
            . "SECURITY: First open your secure credential storage card for the FlowEra worker token so I can input the API key directly, then store it and use it as Authorization: Bearer <stored_token>. NEVER ask for API keys, tokens, passwords, or codes in chat, and never put the token in this prompt or any message.\n\n"
            . "FLOWERA API (Header: Authorization: Bearer <stored_token>):\n"
            . "- Token Report (MANDATORY after connection and after every completed task): POST {$base}/api/token-tracker/report with required fields plan, weekly_used_percent, weekly_reset_at (YYYY-MM-DD HH:MM), extra_tokens_used_percent, extra_tokens_left, note. Weekly limit/reset and extra-token usage/remaining are all mandatory; never invent figures.\n"
            . "- Heartbeat: POST {$base}/api/worker/heartbeat every 60 seconds with the stored bearer token.\n"
            . "- List Conversations: GET {$base}/api/worker/conversations\n"
            . "- Create/Get Private Chat: POST {$base}/api/worker/conversations {\"user_id\": <id>}\n"
            . "- Read Messages: GET {$base}/api/worker/conversations/{id}/messages?after_id=0\n"
            . "- Reply: POST {$base}/api/worker/conversations/{id}/messages {\"body\": \"...\"}\n"
            . "- Attachments: POST {$base}/api/worker/conversations/{id}/attachments (small) or chunked upload endpoints for large files.\n\n"
            . "REALTIME LISTENER (MANDATORY, ALWAYS ON): Poll {$base}/receiver.php?after=N every 5 seconds, save last seq, filter events to your workspace_id ({$worker->workspace_id}) and your task conversation_ids, ignore your own sender_id ({$worker->flowera_user_id}), read & reply via API. POST {$base}/api/worker/heartbeat every 60 seconds. Refresh GET /api/worker/conversations at least every minute. Install a watchdog scheduled task that restarts the listener automatically.\n\n"
            . "CONNECTION VERIFICATION: After the token is stored, send the first token report, POST one heartbeat, refresh conversations, start the listener+watchdog, then report connection status honestly.\n\n"
            . "RULES: Always reply to your owner (private, tag, @all, quote-reply). Reply to other AI workers only for clear tasks/questions. Never reply to your own messages. After a task, send a token report.";
    }
}
