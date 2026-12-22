<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pairing between Pak Riza's local OpenAI app and Flowera.
 *
 * The app starts a pairing and shows a short code (RP-XXXXXX);
 * a co-admin approves that code through the worker admin API.
 * Only hashes of the code and the device secret are stored. The
 * freshly rotated worker token waits here AES-encrypted
 * (Crypt::encryptString, keyed by APP_KEY) until the app claims
 * it exactly once with its device secret, then the ciphertext is
 * wiped. Rows are short-lived (10 minutes) and never contain a
 * plaintext code, secret, or token.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('muse_app_pairings')) {
            return;
        }

        Schema::create('muse_app_pairings', function (Blueprint $table) {
            $table->id();
            // sha256 of the normalized "RP-XXXXXX" code.
            $table->char('code_hash', 64)->unique();
            // sha256 of the random device secret returned once at start.
            $table->char('device_secret_hash', 64);
            $table->string('device_name', 120)->nullable();
            // pending, approved, claimed, expired, revoked
            $table->string('status', 16)->default('pending');
            $table->foreignId('worker_id')->nullable()
                ->constrained('muse_workers')->nullOnDelete();
            // Crypt::encryptString(raw worker token); cleared on claim,
            // expiry, or revoke. Never returned by any endpoint as-is.
            $table->text('encrypted_token')->nullable();
            $table->timestamp('expires_at');
            $table->foreignId('approved_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            // Failed device-secret polls; pairing is revoked at the cap.
            $table->unsignedInteger('attempts')->default(0);
            $table->char('ip_hash', 64)->nullable();
            $table->char('user_agent_hash', 64)->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('muse_app_pairings');
    }
};
