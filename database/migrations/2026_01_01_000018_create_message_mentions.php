<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('message_mentions')) {
            Schema::create('message_mentions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('created_at')->nullable();
                $table->unique(['message_id', 'user_id']);
                $table->index(['user_id', 'message_id']);
            });
        }

        if (! Schema::hasColumn('messages', 'mention_all')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->boolean('mention_all')->default(false)->after('body');
            });
        }

        if (Schema::hasTable('chunked_uploads') && ! Schema::hasColumn('chunked_uploads', 'mentioned_user_ids')) {
            Schema::table('chunked_uploads', function (Blueprint $table) {
                $table->json('mentioned_user_ids')->nullable();
                $table->boolean('mention_all')->default(false);
            });
        }

        if (! Schema::hasColumn('conversation_participants', 'mention_unread_count')) {
            Schema::table('conversation_participants', function (Blueprint $table) {
                $table->unsignedInteger('mention_unread_count')->default(0)->after('unread_count');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('message_mentions');

        if (Schema::hasColumn('messages', 'mention_all')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->dropColumn('mention_all');
            });
        }

        if (Schema::hasColumn('conversation_participants', 'mention_unread_count')) {
            Schema::table('conversation_participants', function (Blueprint $table) {
                $table->dropColumn('mention_unread_count');
            });
        }

        if (Schema::hasColumn('chunked_uploads', 'mentioned_user_ids')) {
            Schema::table('chunked_uploads', function (Blueprint $table) {
                $table->dropColumn(['mentioned_user_ids', 'mention_all']);
            });
        }
    }
};
