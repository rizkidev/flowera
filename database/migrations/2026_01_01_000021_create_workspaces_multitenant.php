<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workspaces')) {
            Schema::create('workspaces', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_default')->default(false)->index();
                $table->timestamps();
            });
        }
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'workspace_id')) {
                $table->foreignId('workspace_id')->nullable()->after('id')->constrained('workspaces')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'google_id')) {
                $table->string('google_id')->nullable()->unique()->after('email');
            }
        });
        // Google-only users have no local password.
        try { DB::statement('ALTER TABLE users MODIFY password VARCHAR(255) NULL'); } catch (\Throwable) {}
        foreach (['muse_workers', 'conversations', 'token_usages', 'activity_logs'] as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'workspace_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->nullOnDelete();
                });
            }
        }
        if (Schema::hasTable('muse_workers') && ! Schema::hasColumn('muse_workers', 'owner_user_id')) {
            Schema::table('muse_workers', function (Blueprint $table) {
                $table->foreignId('owner_user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            });
        }
        // Existing installation = Pak Riza default workspace.
        $ownerId = DB::table('users')->where('role', 'founder')->orderBy('id')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');
        $workspaceId = DB::table('workspaces')->where('is_default', true)->value('id');
        if (! $workspaceId) {
            $workspaceId = DB::table('workspaces')->insertGetId([
                'name' => 'RIZKI DEV CORPORATION', 'slug' => 'rizki-dev-corporation',
                'owner_user_id' => $ownerId, 'is_default' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('users')->whereNull('workspace_id')->update(['workspace_id' => $workspaceId]);
        foreach (['muse_workers', 'conversations', 'token_usages', 'activity_logs'] as $name) {
            if (Schema::hasTable($name)) {
                DB::table($name)->whereNull('workspace_id')->update(['workspace_id' => $workspaceId]);
            }
        }
        if (Schema::hasTable('muse_workers')) {
            DB::table('muse_workers')->whereNull('owner_user_id')->update(['owner_user_id' => $ownerId]);
        }
    }
    public function down(): void
    {
        foreach (['activity_logs', 'token_usages', 'conversations', 'muse_workers'] as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'workspace_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('workspace_id');
                });
            }
        }
        if (Schema::hasTable('muse_workers') && Schema::hasColumn('muse_workers', 'owner_user_id')) {
            Schema::table('muse_workers', fn (Blueprint $table) => $table->dropConstrainedForeignId('owner_user_id'));
        }
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'workspace_id')) $table->dropConstrainedForeignId('workspace_id');
            if (Schema::hasColumn('users', 'google_id')) $table->dropColumn('google_id');
        });
        Schema::dropIfExists('workspaces');
    }
};
