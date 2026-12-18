<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Division;
use App\Models\MuseWorker;
use App\Models\Role;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only admin summary for an approved Muse worker whose Flowera
 * user holds co_admin / super_admin / founder, so Anto General
 * Manager can help Pak Riza administer Flowera via chat.
 *
 * Never returns password hashes, worker tokens/hashes, pairing
 * codes, PINs, or secrets. Chat participant authorization for
 * ordinary users is untouched.
 */
class WorkerAdminController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $worker = $this->authenticateWorker($request);
        if (! $worker) {
            return response()->json(['ok' => false, 'message' => 'Token pekerja tidak valid.'], 401);
        }

        $user = $worker->user;
        if (! $user || ! in_array(strtolower((string) $user->role), ['co_admin', 'super_admin', 'founder'], true)) {
            return response()->json([
                'ok' => false,
                'message' => 'Pekerja ini tidak punya role co-admin/super-admin.',
            ], 403);
        }

        $users = User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'division', 'job_title', 'role', 'status', 'is_online', 'last_seen_at'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'division' => $u->division,
                'job_title' => $u->job_title,
                'role' => $u->role,
                'role_label' => $u->role_label,
                'status' => $u->status,
                'is_online' => (bool) $u->is_online,
                'last_seen_at' => $u->last_seen_at?->toIso8601String(),
            ]);

        $workers = Schema::hasTable('muse_workers')
            ? MuseWorker::query()
                ->orderBy('name')
                ->get(['id', 'name', 'role', 'flowera_user_id', 'account_label', 'status', 'last_seen_at'])
                ->map(fn (MuseWorker $w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'role' => $w->role,
                    'flowera_user_id' => $w->flowera_user_id,
                    'account_label' => $w->account_label,
                    'status' => $w->status,
                    'last_seen_at' => $w->last_seen_at?->toIso8601String(),
                    'conversation_ids' => $w->conversations()->pluck('conversations.id')->all(),
                ])
            : collect();

        $tokenUsages = Schema::hasTable('token_usages')
            ? TokenUsage::latestPerWorker()->map(fn (TokenUsage $t) => [
                'worker_id' => $t->worker_id,
                'worker_name' => $t->worker_name,
                'account_label' => $t->account_label,
                'plan' => $t->plan,
                'weekly_used_percent' => $t->weekly_used_percent,
                'weekly_reset_at' => $t->weekly_reset_at?->toIso8601String(),
                'extra_tokens_used_percent' => $t->extra_tokens_used_percent,
                'extra_tokens_left' => $t->extra_tokens_left,
                'reported_at' => $t->reported_at?->toIso8601String(),
            ])
            : collect();

        if (Schema::hasTable('activity_logs')) {
            ActivityLog::record($user, 'membaca ringkasan admin lewat API pekerja (co-admin)');
        }

        return response()->json([
            'ok' => true,
            'as' => [
                'user_id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
                'role_label' => $user->role_label,
                'worker_id' => $worker->id,
                'worker_name' => $worker->name,
            ],
            'counts' => [
                'users' => $users->count(),
                'workers' => $workers->count(),
                'pending_users' => $users->where('status', 'pending')->count(),
                'suspended_users' => $users->where('status', 'suspended')->count(),
            ],
            'users' => $users,
            'workers' => $workers,
            'divisions' => Schema::hasTable('divisions')
                ? Division::orderBy('name')->pluck('name')
                : $users->pluck('division')->unique()->values(),
            'roles' => Schema::hasTable('roles')
                ? Role::orderBy('name')->get(['slug', 'name', 'description', 'is_system'])
                : collect(),
            'token_usages_latest' => $tokenUsages,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function authenticateWorker(Request $request): ?MuseWorker
    {
        $authHeader = $request->header('Authorization', '');
        if (! preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            return null;
        }

        return MuseWorker::where('status', 'approved')
            ->where('report_token_hash', hash('sha256', trim($m[1])))
            ->with('user')
            ->first();
    }
}
