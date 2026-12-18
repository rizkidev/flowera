<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Multi-state animated avatars, like Muse: one animation per
        // state (idle/working/building/waking/milestone) plus the
        // currently active state. Idempotent.
        if (! Schema::hasColumn('users', 'avatar_animations')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('avatar_animations')->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'avatar_state')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('avatar_state', 32)->default('idle');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'avatar_state')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('avatar_state');
            });
        }

        if (Schema::hasColumn('users', 'avatar_animations')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('avatar_animations');
            });
        }
    }
};
