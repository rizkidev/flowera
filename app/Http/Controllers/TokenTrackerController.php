<?php

namespace App\Http\Controllers;

use App\Models\MuseWorker;
use App\Models\TokenUsage;
use App\Services\WorkerPresence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class TokenTrackerController extends Controller
{
    public function index(Request $request): View
    {
        $workerFilter = trim((string) $request->query('worker', ''));

        // Latest-per-worker in SQL (no full-history load), grouped by
        // worker_id with a worker_name fallback for legacy rows.
        $viewer = $request->user();
        $latestByWorker = TokenUsage::latestPerWorker($viewer->isGlobalAdmin() ? null : $viewer->workspace_id);
        $workers = $latestByWorker->map(fn (TokenUsage $u) => [
            'value' => $u->worker_id ? (string) $u->worker_id : $u->worker_name,
            'label' => $u->worker_name,
        ])->values();

        $historyQuery = TokenUsage::when(! $viewer->isGlobalAdmin(), fn ($q) => $q->where('workspace_id', $viewer->workspace_id))->orderByDesc('reported_at')->orderByDesc('id');
        if ($workerFilter !== '') {
            $historyQuery->forWorker($workerFilter);
        }
        // Paginated history (25/page) instead of an unbounded list.
        $history = $historyQuery->paginate(25)->withQueryString();

        return view('token-tracker.index', [
            'user' => $request->user(),
            'settings' => $request->user()->getOrCreateSettings(),
            'latestByWorker' => $latestByWorker,
            'workers' => $workers,
            'workerFilter' => $workerFilter,
            'history' => $history,
            'isAdmin' => $request->user()->isAdmin(),
        ]);
    }

    public function storeManual(Request $request): RedirectResponse
    {
        // Manual entry is admin-only; workers report via the API.
        abort_unless($request->user()?->isAdmin(), 403);

        $data = $this->validatePayload($request);

        $workerId = null;
        if (Schema::hasColumn('token_usages', 'worker_id')) {
            $matches = MuseWorker::where('name', $data['worker_name'])->pluck('id');
            $workerId = $matches->count() === 1 ? $matches->first() : null;
        }

        TokenUsage::create([
            'workspace_id' => $request->user()->workspace_id,
            'worker_id' => $workerId,
            'worker_name' => $data['worker_name'],
            'account_label' => $data['account_label'],
            'plan' => $data['plan'],
            'weekly_used_percent' => $data['weekly_used_percent'],
            'weekly_reset_at' => $data['weekly_reset_at'],
            'extra_tokens_used_percent' => $data['extra_tokens_used_percent'],
            'extra_tokens_left' => $data['extra_tokens_left'],
            'note' => $data['note'] ?? null,
            // reported_at always comes from the server clock.
            'reported_at' => now(),
        ]);

        return redirect()->route('token-tracker.index')->with('status', "Laporan token untuk {$data['worker_name']} berhasil disimpan.");
    }

    public function report(Request $request): JsonResponse
    {
        $authHeader = $request->header('Authorization', '');

        if (! preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $tokenHash = hash('sha256', trim($m[1]));
        $worker = MuseWorker::where('status', 'approved')
            ->where('report_token_hash', $tokenHash)
            ->first();

        if (! $worker) {
            return response()->json(['error' => 'Unauthorized or worker not approved'], 401);
        }

        // Both token types plus the weekly reset are mandatory, so a
        // card can never show only one figure again.
        $data = $request->validate([
            'plan' => ['required', 'string', 'max:64'],
            'weekly_used_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'weekly_reset_at' => ['required', 'date'],
            'extra_tokens_used_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'extra_tokens_left' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        WorkerPresence::touch($worker);

        $usage = TokenUsage::create([
            'workspace_id' => $worker->workspace_id,
            'worker_id' => Schema::hasColumn('token_usages', 'worker_id') ? $worker->id : null,
            'worker_name' => $worker->name,
            'account_label' => $worker->account_label,
            'plan' => $data['plan'],
            'weekly_used_percent' => $data['weekly_used_percent'],
            'weekly_reset_at' => $data['weekly_reset_at'],
            'extra_tokens_used_percent' => $data['extra_tokens_used_percent'],
            'extra_tokens_left' => $data['extra_tokens_left'],
            'note' => $data['note'] ?? null,
            // Client-supplied reported_at is ignored on purpose.
            'reported_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'id' => $usage->id,
            'worker' => $worker->name,
        ], 201);
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'worker_name' => ['required', 'string', 'max:120'],
            'account_label' => ['required', 'string', 'max:120'],
            'plan' => ['required', 'string', 'max:64'],
            'weekly_used_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'weekly_reset_at' => ['required', 'date'],
            'extra_tokens_used_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'extra_tokens_left' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
