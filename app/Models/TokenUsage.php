<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class TokenUsage extends Model
{
    protected $fillable = [
        'workspace_id',
        'worker_id',
        'worker_name',
        'account_label',
        'plan',
        'weekly_used_percent',
        'weekly_reset_at',
        'extra_tokens_used_percent',
        'extra_tokens_left',
        'note',
        'reported_at',
    ];

    protected function casts(): array
    {
        return [
            'weekly_used_percent' => 'float',
            'weekly_reset_at' => 'datetime',
            'extra_tokens_used_percent' => 'float',
            'extra_tokens_left' => 'integer',
            'reported_at' => 'datetime',
        ];
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(MuseWorker::class, 'worker_id');
    }

    /**
     * Latest report per worker without loading the whole history.
     * Grouped by worker_id when present; legacy rows without a worker
     * fall back to grouping by worker_name. Renaming a worker no
     * longer splits its card once worker_id is set.
     */
    public static function latestPerWorker(?int $workspaceId = null): Collection
    {
        if (! Schema::hasTable('token_usages')) {
            return new Collection;
        }

        $groupKey = Schema::hasColumn('token_usages', 'worker_id')
            ? "CASE WHEN worker_id IS NOT NULL THEN CONCAT('w:', worker_id) ELSE CONCAT('n:', worker_name) END"
            : "CONCAT('n:', worker_name)";

        // SQLite has no CONCAT(); use || there.
        if (static::query()->getConnection()->getDriverName() === 'sqlite') {
            $groupKey = Schema::hasColumn('token_usages', 'worker_id')
                ? "CASE WHEN worker_id IS NOT NULL THEN 'w:' || worker_id ELSE 'n:' || worker_name END"
                : "'n:' || worker_name";
        }

        $latestIds = static::query()->when($workspaceId, fn ($q) => $q->where('workspace_id', $workspaceId))
            ->selectRaw("MAX(id) AS id")
            ->groupByRaw($groupKey);

        return static::query()->when($workspaceId, fn ($q) => $q->where('workspace_id', $workspaceId))
            ->whereIn('id', $latestIds)
            ->orderBy('worker_name')
            ->get();
    }

    public function scopeForWorker(Builder $query, string $filter): Builder
    {
        // Filter accepts a worker id (numeric) or a legacy worker name.
        if (ctype_digit($filter) && Schema::hasColumn('token_usages', 'worker_id')) {
            return $query->where('worker_id', (int) $filter);
        }

        return $query->where('worker_name', $filter);
    }
}
