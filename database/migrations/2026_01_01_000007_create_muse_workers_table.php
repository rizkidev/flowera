<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('muse_workers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('role', 120);
            $table->foreignId('flowera_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('account_label', 120);
            $table->string('report_token_hash', 64)->nullable()->index();
            $table->string('status', 24)->default('pending')->index(); // pending, approved, rejected, disabled
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('muse_worker_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muse_worker_id')->constrained('muse_workers')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['muse_worker_id', 'conversation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('muse_worker_conversations');
        Schema::dropIfExists('muse_workers');
    }
};
