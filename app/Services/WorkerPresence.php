<?php

namespace App\Services;

use App\Events\UserPresenceChanged;
use App\Models\MuseWorker;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;

/**
 * Presence for AI workers.
 *
 * A worker is online while its listener/API activity is fresh:
 * the newest of users.last_seen_at and muse_workers.last_seen_at
 * within ONLINE_WINDOW_MINUTES. Every authenticated worker API
 * request touches both rows (throttled), and listeners send a
 * heartbeat every 60 seconds because polling receiver.php alone
 * never reaches Flowera.
 */
class WorkerPresence
{
    public const ONLINE_WINDOW_MINUTES = 2;

    /** Minimum seconds between presence writes for one worker. */
    private const TOUCH_THROTTLE_SECONDS = 30;

    public static function cutoff(): CarbonInterface
    {
        return now()->subMinutes(self::ONLINE_WINDOW_MINUTES);
    }

    public static function isFresh(?CarbonInterface $seenAt): bool
    {
        return $seenAt !== null && $seenAt->gte(self::cutoff());
    }

    /** Newest presence timestamp across a user and its worker row. */
    public static function latestSeenAt(User $user): ?CarbonInterface
    {
        $seen = $user->getRawOriginal('last_seen_at')
            ? \Illuminate\Support\Carbon::parse($user->getRawOriginal('last_seen_at'))
            : null;

        if (Schema::hasTable('muse_workers')) {
            $worker = $user->relationLoaded('museWorker')
                ? $user->getRelation('museWorker')
                : $user->museWorker()->first();
            $workerSeen = $worker?->last_seen_at;
            if ($workerSeen && (! $seen || $workerSeen->gt($seen))) {
                $seen = $workerSeen;
            }
        }

        return $seen;
    }

    public static function userIsOnline(User $user): bool
    {
        return $user->status === 'aktif' && self::isFresh(self::latestSeenAt($user));
    }

    public static function workerIsOnline(MuseWorker $worker): bool
    {
        if ($worker->status !== 'approved') {
            return false;
        }
        $seen = $worker->last_seen_at;
        $userSeen = $worker->user?->getRawOriginal('last_seen_at');
        if ($userSeen) {
            $userSeen = \Illuminate\Support\Carbon::parse($userSeen);
            if (! $seen || $userSeen->gt($seen)) {
                $seen = $userSeen;
            }
        }

        return self::isFresh($seen);
    }

    /**
     * Record worker activity on both the worker and its Flowera
     * user. Writes are throttled; a stale/offline worker always
     * writes immediately and broadcasts coming online.
     */
    public static function touch(MuseWorker $worker, bool $force = false): void
    {
        $user = $worker->relationLoaded('user') && $worker->getRelation('user')
            ? $worker->getRelation('user')
            : User::find($worker->flowera_user_id);
        if (! $user) {
            return;
        }

        $now = now();
        $wasOnline = self::isFresh($worker->last_seen_at)
            || self::isFresh($user->getRawOriginal('last_seen_at')
                ? \Illuminate\Support\Carbon::parse($user->getRawOriginal('last_seen_at'))
                : null);

        $workerStale = ! $worker->last_seen_at
            || $worker->last_seen_at->lte($now->copy()->subSeconds(self::TOUCH_THROTTLE_SECONDS));
        $userSeenRaw = $user->getRawOriginal('last_seen_at');
        $userStale = ! $userSeenRaw
            || \Illuminate\Support\Carbon::parse($userSeenRaw)
                ->lte($now->copy()->subSeconds(self::TOUCH_THROTTLE_SECONDS))
            || ! $user->getRawOriginal('is_online');

        if (! $force && ! $workerStale && ! $userStale) {
            return;
        }

        if ($force || $workerStale) {
            $worker->forceFill(['last_seen_at' => $now])->saveQuietly();
        }
        if ($force || $userStale) {
            $user->forceFill(['is_online' => true, 'last_seen_at' => $now])->saveQuietly();
        }
        $worker->setRelation('user', $user);
        $user->setRelation('museWorker', $worker);

        if (! $wasOnline) {
            try {
                broadcast(new UserPresenceChanged($user, true, $now->toIso8601String()));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
