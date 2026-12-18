<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Co-Admin: full admin access, granted to Anto General Manager
        // by Pak Riza so he can help administer Flowera via chat.
        // Idempotent; does not touch any user row.
        if (Schema::hasTable('roles') && ! DB::table('roles')->where('slug', 'co_admin')->exists()) {
            DB::table('roles')->insert([
                'slug' => 'co_admin',
                'name' => 'Co-Admin',
                'description' => 'Akses penuh admin untuk membantu pemilik lewat chat',
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('roles')) {
            DB::table('roles')->where('slug', 'co_admin')->delete();
        }
    }
};
