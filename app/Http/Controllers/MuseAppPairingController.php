<?php

namespace App\Http\Controllers;

use App\Models\MuseAppPairing;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Public side of the local OpenAI app pairing.
 *
 * The app (no Flowera credential yet) starts a pairing, shows the
 * RP-XXXXXX code to Pak Riza, and polls with the device secret it
 * received once at start. A co-admin approves the code through the
 * worker admin API (WorkerAdminController); the next poll then
 * returns the dedicated worker token exactly once.
 *
 * Nothing here logs the code, device secret, or token, and an
 * unknown code is indistinguishable from a wrong device secret.
 * Both endpoints are rate-limited in routes/web.php.
 */
class MuseAppPairingController extends Controller
{
    /** Unambiguous alphabet (no 0/O, 1/I/L) for a spoken/typed code. */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        // 32 random bytes, hex-encoded; only its sha256 is stored.
        $deviceSecret = bin2hex(random_bytes(32));
        $expiresAt = now()->addMinutes(MuseAppPairing::TTL_MINUTES);

        $pairing = null;
        $code = null;
        // Code collisions are vanishingly rare but the hash is
        // unique across all rows ever created, so retry a few times.
        for ($attempt = 0; $attempt < 10 && $pairing === null; $attempt++) {
            $code = $this->generateCode();
            if (MuseAppPairing::where('code_hash', MuseAppPairing::hashValue($code))->exists()) {
                continue;
            }
            try {
                $pairing = MuseAppPairing::create([
                    'code_hash' => MuseAppPairing::hashValue($code),
                    'device_secret_hash' => MuseAppPairing::hashValue($deviceSecret),
                    'device_name' => isset($data['device_name'])
                        ? (trim($data['device_name']) ?: null)
                        : null,
                    'status' => MuseAppPairing::STATUS_PENDING,
                    'expires_at' => $expiresAt,
                    'ip_hash' => $request->ip()
                        ? MuseAppPairing::hashValue($request->ip())
                        : null,
                    'user_agent_hash' => $request->userAgent()
                        ? MuseAppPairing::hashValue($request->userAgent())
                        : null,
                ]);
            } catch (QueryException $e) {
                // Lost a code-collision race against the unique
                // index; loop and generate a fresh code.
                $pairing = null;
            }
        }
        if ($pairing === null) {
            return $this->json([
                'ok' => false,
                'status' => 'error',
                'message' => 'Gagal membuat kode pairing, coba lagi.',
            ], 500);
        }

        // code + device_secret are shown exactly once, here.
        return $this->json([
            'ok' => true,
            'status' => MuseAppPairing::STATUS_PENDING,
            'pairing_id' => $pairing->id,
            'code' => $code,
            'device_secret' => $deviceSecret,
            'expires_at' => $expiresAt->toIso8601String(),
            'poll_interval' => MuseAppPairing::POLL_INTERVAL_SECONDS,
        ], 201);
    }

    public function poll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'device_secret' => ['required', 'string', 'min:32', 'max:200'],
        ]);

        $code = MuseAppPairing::normalizeCode($data['code']);
        if ($code === null) {
            return $this->invalid();
        }

        $result = DB::transaction(function () use ($code, $data) {
            $pairing = MuseAppPairing::where('code_hash', MuseAppPairing::hashValue($code))
                ->lockForUpdate()
                ->first();
            if (! $pairing) {
                return $this->invalid();
            }

            if (! hash_equals($pairing->device_secret_hash, MuseAppPairing::hashValue($data['device_secret']))) {
                $pairing->increment('attempts');
                if ($pairing->attempts >= MuseAppPairing::MAX_FAILED_ATTEMPTS
                    && in_array($pairing->status, [MuseAppPairing::STATUS_PENDING, MuseAppPairing::STATUS_APPROVED], true)) {
                    // Too many wrong secrets: kill the pairing and
                    // any unclaimed token ciphertext with it.
                    $pairing->update([
                        'status' => MuseAppPairing::STATUS_REVOKED,
                        'encrypted_token' => null,
                    ]);
                }

                return $this->invalid();
            }

            // Correct secret from here on: report the real state.
            if (in_array($pairing->status, [MuseAppPairing::STATUS_PENDING, MuseAppPairing::STATUS_APPROVED], true)
                && $pairing->isExpired()) {
                $pairing->update([
                    'status' => MuseAppPairing::STATUS_EXPIRED,
                    'encrypted_token' => null,
                ]);
            }

            switch ($pairing->status) {
                case MuseAppPairing::STATUS_PENDING:
                    return $this->json([
                        'ok' => true,
                        'status' => MuseAppPairing::STATUS_PENDING,
                        'expires_at' => $pairing->expires_at?->toIso8601String(),
                        'poll_interval' => MuseAppPairing::POLL_INTERVAL_SECONDS,
                    ]);

                case MuseAppPairing::STATUS_APPROVED:
                    if (! $pairing->encrypted_token || ! $pairing->worker) {
                        // Approved but nothing to claim (should not
                        // happen); fail closed and force a new pairing.
                        $pairing->update(['status' => MuseAppPairing::STATUS_REVOKED]);

                        return $this->terminal(MuseAppPairing::STATUS_REVOKED,
                            'Pairing tidak dapat diselesaikan, mulai pairing baru dari aplikasi.');
                    }
                    try {
                        $token = Crypt::decryptString($pairing->encrypted_token);
                    } catch (DecryptException $e) {
                        // e.g. APP_KEY rotated since approval: the
                        // token is unrecoverable, revoke and restart.
                        $pairing->update([
                            'status' => MuseAppPairing::STATUS_REVOKED,
                            'encrypted_token' => null,
                        ]);

                        return $this->terminal(MuseAppPairing::STATUS_REVOKED,
                            'Token pairing tidak dapat dibuka, mulai pairing baru dari aplikasi.');
                    }
                    $worker = $pairing->worker;
                    // Claim exactly once: wipe the ciphertext in the
                    // same transaction that hands out the token.
                    $pairing->update([
                        'status' => MuseAppPairing::STATUS_CLAIMED,
                        'claimed_at' => now(),
                        'encrypted_token' => null,
                    ]);

                    return $this->json([
                        'ok' => true,
                        'status' => MuseAppPairing::STATUS_CLAIMED,
                        // Shown once; the app stores it as its
                        // Flowera worker bearer token.
                        'token' => $token,
                        'api_base_url' => rtrim(url('/'), '/') . '/api',
                        'worker' => $worker ? [
                            'id' => $worker->id,
                            'name' => $worker->name,
                            'flowera_user_id' => $worker->flowera_user_id,
                            'conversation_ids' => $worker->conversations()
                                ->pluck('conversations.id')->all(),
                        ] : null,
                    ]);

                case MuseAppPairing::STATUS_CLAIMED:
                    return $this->terminal(MuseAppPairing::STATUS_CLAIMED,
                        'Token pairing ini sudah diambil. Mulai pairing baru bila aplikasi belum menyimpannya.');

                case MuseAppPairing::STATUS_EXPIRED:
                    return $this->terminal(MuseAppPairing::STATUS_EXPIRED,
                        'Kode pairing kedaluwarsa, mulai pairing baru dari aplikasi.');

                default: // revoked
                    return $this->terminal(MuseAppPairing::STATUS_REVOKED,
                        'Pairing dibatalkan admin, mulai pairing baru dari aplikasi.');
            }
        });

        return $result;
    }

    private function generateCode(): string
    {
        $alphabet = self::CODE_ALPHABET;
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return 'RP-' . $code;
    }

    /** Unknown code and wrong secret look identical to the caller. */
    private function invalid(): JsonResponse
    {
        return $this->json([
            'ok' => false,
            'status' => 'invalid',
            'message' => 'Kode pairing atau device secret tidak valid.',
        ], 404);
    }

    private function terminal(string $status, string $message): JsonResponse
    {
        return $this->json([
            'ok' => false,
            'status' => $status,
            'message' => $message,
        ], 410);
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)
            ->header('Cache-Control', 'no-store, private');
    }
}
