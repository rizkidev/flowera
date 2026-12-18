<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('messages', 'delivered_at')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->timestamp('delivered_at')->nullable()->after('read_at');
            });
        }

        // A message that was already read certainly arrived first.
        DB::table('messages')
            ->whereNotNull('read_at')
            ->whereNull('delivered_at')
            ->update(['delivered_at' => DB::raw('read_at')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('messages', 'delivered_at')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->dropColumn('delivered_at');
            });
        }
    }
};
