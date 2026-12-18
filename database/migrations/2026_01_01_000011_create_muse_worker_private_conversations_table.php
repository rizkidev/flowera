<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('muse_worker_private_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muse_worker_id')->constrained('muse_workers')->cascadeOnDelete();
            $table->foreignId('target_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['muse_worker_id', 'target_user_id'], 'mw_private_conv_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('muse_worker_private_conversations');
    }
};
