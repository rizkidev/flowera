<?php

namespace App\Http\Controllers;

use App\Models\MuseWorker;
use App\Models\TokenUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TokenTrackerController extends Controller
{
    public function index(Request $request): View
    {
        $workerFilter = trim((string) $request->query('worker', ''));

        $allReports = TokenUsage::orderByDesc('reported_at')
            ->orderByDesc('id')
            ->get();

        $latestByWorker = $allReports->groupBy('worker_name')->map->first()->values();
        $workers = $latestByWorker->pluck('worker_name')->sort()->values();

        $historyQuery = TokenUsage::orderByDesc('reported_at')->orderByDesc('id');
        if ($workerFilter !== '') {
            $historyQuery->where('worker_name', $workerFilter);
        }
        $history = $historyQuery->take(100)->get();

        return view('token-tracker.index', [
            'user' => $request->user(),
            'settings' => $request->user()->getOrCreateSettings(),
            'latestByWorker' => $latestByWorker,
            'workers' => $workers,
            'workerFilter' => $workerFilter,
            'history' => $history,
        ]);
    }

    public function storeManual(Request $request): RedirectResponse
    {
        $data = $this->validatePayload($request);

        TokenUsage::create([
            'worker_name' => $data['worker_name'],
            'account_label' => $data['account_label'],
            'plan' => $data['plan'],
            'weekly_used_percent' => $data['weekly_used_percent'],
            'weekly_reset_at' => $data['weekly_reset_at'] ?? null,
            'extra_tokens_used_percent' => $data['extra_tokens_used_percent'] ?? null,
            'extra_tokens_left' => $data['extra_tokens_left'] ?? null,
            'note' => $data['note'] ?? null,
            'reported_at' => $data['reported_at'] ?? now(),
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

        $data = $request->validate([
            'plan' => ['required', 'string', 'max:64'],
            'weekly_used_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'weekly_reset_at' => ['nullable', 'date'],
            'extra_tokens_used_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'extra_tokens_left' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
            'reported_at' => ['nullable', 'date'],
        ]);

        $worker->update(['last_seen_at' => now()]);

        $usage = TokenUsage::create([
            'worker_name' => $worker->name,
            'account_label' => $worker->account_label,
            'plan' => $data['plan'],
            'weekly_used_percent' => $data['weekly_used_percent'],
            'weekly_reset_at' => $data['weekly_reset_at'] ?? null,
            'extra_tokens_used_percent' => $data['extra_tokens_used_percent'] ?? null,
            'extra_tokens_left' => $data['extra_tokens_left'] ?? null,
            'note' => $data['note'] ?? null,
            'reported_at' => $data['reported_at'] ?? now(),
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
            'weekly_reset_at' => ['nullable', 'date'],
            'extra_tokens_used_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'extra_tokens_left' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
            'reported_at' => ['nullable', 'date'],
        ]);
    }
}
