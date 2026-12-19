<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp-style media albums: several image/video/file messages
 * sent together share one album_id and render as a single grid
 * bubble. album_position keeps the picked order. Chunked uploads
 * carry the same fields so a big file joins its album when its
 * upload completes, even while siblings are still uploading.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('messages') && ! Schema::hasColumn('messages', 'album_id')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->string('album_id', 64)->nullable()->index();
                $table->unsignedInteger('album_position')->nullable();
            });
        }
        if (Schema::hasTable('chunked_uploads') && ! Schema::hasColumn('chunked_uploads', 'album_id')) {
            Schema::table('chunked_uploads', function (Blueprint $table) {
                $table->string('album_id', 64)->nullable();
                $table->unsignedInteger('album_position')->nullable();
                $table->unsignedInteger('album_total')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('messages') && Schema::hasColumn('messages', 'album_id')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->dropIndex(['album_id']);
                $table->dropColumn(['album_id', 'album_position']);
            });
        }
        if (Schema::hasTable('chunked_uploads') && Schema::hasColumn('chunked_uploads', 'album_id')) {
            Schema::table('chunked_uploads', function (Blueprint $table) {
                $table->dropColumn(['album_id', 'album_position', 'album_total']);
            });
        }
    }
};
