<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pairing codes: store only a SHA-256 hash, wipe plaintext.
        if (Schema::hasTable('muse_pairing_codes')) {
            if (! Schema::hasColumn('muse_pairing_codes', 'code_hash')) {
                Schema::table('muse_pairing_codes', function (Blueprint $table) {
                    $table->string('code_hash', 64)->nullable()->unique()->after('code');
                });
            }
            // Make code nullable BEFORE wiping plaintext, otherwise the
            // update below fails on the NOT NULL constraint. Safe to
            // re-run after a partial failure.
            Schema::table('muse_pairing_codes', function (Blueprint $table) {
                $table->string('code', 24)->nullable()->change();
            });
            DB::table('muse_pairing_codes')->whereNotNull('code')->orderBy('id')
                ->each(function ($row) {
                    DB::table('muse_pairing_codes')->where('id', $row->id)->update([
                        'code_hash' => hash('sha256', strtoupper(trim((string) $row->code))),
                        'code' => null,
                    ]);
                });
        }

        // Chunked uploads: idempotent completion.
        if (Schema::hasTable('chunked_uploads')) {
            Schema::table('chunked_uploads', function (Blueprint $table) {
                if (! Schema::hasColumn('chunked_uploads', 'status')) {
                    $table->string('status', 20)->default('pending')->index();
                }
                if (! Schema::hasColumn('chunked_uploads', 'message_id')) {
                    $table->foreignId('message_id')->nullable()->constrained('messages')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('chunked_uploads')) {
            Schema::table('chunked_uploads', function (Blueprint $table) {
                if (Schema::hasColumn('chunked_uploads', 'message_id')) {
                    $table->dropConstrainedForeignId('message_id');
                }
                if (Schema::hasColumn('chunked_uploads', 'status')) {
                    $table->dropColumn('status');
                }
            });
        }
        if (Schema::hasTable('muse_pairing_codes') && Schema::hasColumn('muse_pairing_codes', 'code_hash')) {
            Schema::table('muse_pairing_codes', function (Blueprint $table) {
                $table->dropColumn('code_hash');
            });
        }
    }
};
