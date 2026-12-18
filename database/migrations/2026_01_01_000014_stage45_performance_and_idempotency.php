<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotency key for web + worker message sends. Unique per
        // sender; NULLs (old rows / clients that do not send a key)
        // never collide in MySQL or SQLite.
        if (! Schema::hasColumn('messages', 'client_message_id')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->string('client_message_id', 128)->nullable();
            });
        }

        // Canonical private-pair key "minUserId:maxUserId". Unique, but
        // duplicate legacy private conversations keep NULL (only the
        // first/oldest pair is keyed) so this migration never fails or
        // merges/deletes existing data. New private conversations must
        // set the key; the unique index then prevents new duplicates.
        if (! Schema::hasColumn('conversations', 'private_pair_key')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->string('private_pair_key', 32)->nullable();
            });
        }

        // Token reports belong to a worker row, not just a name string.
        if (Schema::hasTable('token_usages') && ! Schema::hasColumn('token_usages', 'worker_id')) {
            Schema::table('token_usages', function (Blueprint $table) {
                $table->foreignId('worker_id')->nullable()
                    ->constrained('muse_workers')->nullOnDelete();
            });

            // Backfill only where the name matches exactly one worker.
            if (Schema::hasTable('muse_workers')) {
                $workers = DB::table('muse_workers')->select('id', 'name')->get();
                $byName = $workers->groupBy('name')
                    ->filter(fn ($group) => $group->count() === 1)
                    ->map(fn ($group) => $group->first()->id);
                foreach ($byName as $name => $workerId) {
                    DB::table('token_usages')
                        ->whereNull('worker_id')
                        ->where('worker_name', $name)
                        ->update(['worker_id' => $workerId]);
                }
            }
        }

        $this->backfillPrivatePairKeys();

        Schema::table('messages', function (Blueprint $table) {
            $table->index(['conversation_id', 'id'], 'messages_conversation_id_id_index');
            $table->unique(['sender_id', 'client_message_id'], 'messages_sender_client_unique');
        });
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->index('user_id', 'conversation_participants_user_id_index');
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->index('last_message_at', 'conversations_last_message_at_index');
            $table->unique('private_pair_key', 'conversations_private_pair_unique');
        });
        if (Schema::hasTable('token_usages')) {
            Schema::table('token_usages', function (Blueprint $table) {
                $table->index('reported_at', 'token_usages_reported_at_index');
                $table->index(['worker_id', 'reported_at'], 'token_usages_worker_reported_index');
            });
        }
    }

    private function backfillPrivatePairKeys(): void
    {
        $seen = [];
        $privateIds = DB::table('conversations')
            ->where('type', 'private')
            ->whereNull('private_pair_key')
            ->orderBy('id')
            ->pluck('id');

        foreach ($privateIds as $conversationId) {
            $userIds = DB::table('conversation_participants')
                ->where('conversation_id', $conversationId)
                ->orderBy('user_id')
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if (count($userIds) !== 2) {
                continue;
            }
            $key = $userIds[0] . ':' . $userIds[1];
            if (isset($seen[$key])) {
                continue; // legacy duplicate: leave NULL, do not merge
            }
            $seen[$key] = true;
            DB::table('conversations')->where('id', $conversationId)
                ->update(['private_pair_key' => $key]);
        }
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique('messages_sender_client_unique');
            $table->dropIndex('messages_conversation_id_id_index');
            $table->dropColumn('client_message_id');
        });
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->dropIndex('conversation_participants_user_id_index');
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique('conversations_private_pair_unique');
            $table->dropIndex('conversations_last_message_at_index');
            $table->dropColumn('private_pair_key');
        });
        if (Schema::hasTable('token_usages')) {
            Schema::table('token_usages', function (Blueprint $table) {
                $table->dropIndex('token_usages_worker_reported_index');
                $table->dropIndex('token_usages_reported_at_index');
                $table->dropConstrainedForeignId('worker_id');
            });
        }
    }
};
