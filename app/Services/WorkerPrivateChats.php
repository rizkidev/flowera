<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\MuseWorker;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Private chats a worker must have from the moment they are recruited
 * or reactivated: one with each founder (Pak Riza and Ade Heaven N) and one with every
 * other approved worker (coordinator included). Each chat is
 * registered as a task conversation for every approved worker who
 * participates in it.
 *
 * Before this service, ensurePeerConversations only paired workers
 * with other workers, so a new worker (Billy) got private chats with
 * Anto and Alan but none with Pak Riza, whose chat list stayed empty
 * until he created the chat manually.
 */
class WorkerPrivateChats
{
    public static function ensureFor(MuseWorker $worker): void
    {
        if (! Schema::hasTable('conversations') || ! $worker->flowera_user_id) {
            return;
        }

        $targetUserIds = collect();

        // Founders: Pak Riza and Ade Heaven N are not Muse workers, so worker-only
        // pairing never created this chat.
        $ownerId = $worker->owner_user_id;
        if ($ownerId) $targetUserIds->push($ownerId);
        $targetUserIds = $targetUserIds->merge(
            User::where('role', 'founder')->where('workspace_id', $worker->workspace_id)
                ->where('status', 'aktif')
                ->pluck('id')
        );

        // Coordinator and every other approved worker.
        $targetUserIds = $targetUserIds->merge(
            MuseWorker::where('status', 'approved')->where('workspace_id', $worker->workspace_id)
                ->where('id', '!=', $worker->id)
                ->pluck('flowera_user_id')
        );

        $targetUserIds
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0 && $id !== (int) $worker->flowera_user_id)
            ->unique()
            ->each(fn (int $targetId) => self::ensurePair((int) $worker->flowera_user_id, $targetId));
    }

    /**
     * Create (or reuse) the private chat between two users and
     * register it as a task for every approved worker in it.
     * Used by the Muse app pairing approval for its fixed peer list.
     */
    public static function ensurePairBetween(int $userId, int $targetUserId): Conversation
    {
        return self::ensurePair($userId, $targetUserId);
    }

    private static function ensurePair(int $workerUserId, int $targetUserId): Conversation
    {
        return DB::transaction(function () use ($workerUserId, $targetUserId) {
            $pairKey = Conversation::privatePairKey($workerUserId, $targetUserId);

            $conv = Conversation::where('type', 'private')
                ->where('private_pair_key', $pairKey)
                ->first()
                ?? Conversation::where('type', 'private')
                    ->whereHas('participants', fn ($q) => $q->where('users.id', $workerUserId))
                    ->whereHas('participants', fn ($q) => $q->where('users.id', $targetUserId))
                    ->first();

            if (! $conv) {
                $workspaceId = User::where('id', $workerUserId)->value('workspace_id');
                $conv = Conversation::create([
                    'workspace_id' => $workspaceId,
                    'type' => 'private',
                    'private_pair_key' => $pairKey,
                    'created_by' => $workerUserId,
                    // Filled even with no messages yet, so the empty
                    // chat sorts into both chat lists immediately.
                    'last_message_at' => now(),
                ]);
            } else {
                $updates = [];
                if (! $conv->private_pair_key) {
                    $updates['private_pair_key'] = $pairKey;
                }
                if (! $conv->last_message_at) {
                    $updates['last_message_at'] = now();
                }
                if ($updates) {
                    $conv->update($updates);
                }
            }

            foreach ([$workerUserId, $targetUserId] as $userId) {
                if (! $conv->participants()->where('users.id', $userId)->exists()) {
                    $conv->participants()->attach($userId, [
                        'role' => 'member',
                        'joined_at' => now(),
                        'is_archived' => false,
                    ]);
                } else {
                    // A reactivated/recruited worker's chat must be
                    // visible, not left archived from an earlier life.
                    $conv->participants()->updateExistingPivot($userId, [
                        'is_archived' => false,
                    ]);
                }
            }

            self::registerParticipantWorkers($conv);

            return $conv;
        });
    }

    /** Register the chat as a task for every approved worker in it,
     *  unless an admin explicitly disabled that pair. */
    private static function registerParticipantWorkers(Conversation $conversation): void
    {
        if (! Schema::hasTable('muse_workers')) {
            return;
        }

        $participantIds = $conversation->participants()->pluck('users.id')->all();
        MuseWorker::where('status', 'approved')->where('workspace_id', $conversation->workspace_id)
            ->whereIn('flowera_user_id', $participantIds)
            ->get()
            ->each(function (MuseWorker $w) use ($conversation) {
                if (! $w->allConversations()->where('conversations.id', $conversation->id)->exists()) {
                    $w->allConversations()->attach($conversation->id, ['is_disabled' => false]);
                }
            });
    }
}
