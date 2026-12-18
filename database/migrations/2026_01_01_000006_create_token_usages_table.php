<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('token_usages', function (Blueprint $table) {
            $table->id();
            $table->string('worker_name', 120)->index();
            $table->string('account_label', 120);
            $table->string('plan', 64)->default('free');
            $table->decimal('weekly_used_percent', 5, 2)->default(0);
            $table->timestamp('weekly_reset_at')->nullable();
            $table->decimal('extra_tokens_used_percent', 5, 2)->nullable();
            $table->unsignedBigInteger('extra_tokens_left')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('reported_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('token_usages');
    }
};
