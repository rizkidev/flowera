<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One pairing attempt of Pak Riza's local OpenAI app.
 *
 * Lifecycle: pending -> approved -> claimed, with expired/revoked
 * as terminal failure states. The plaintext code and device secret
 * exist only in the start response; the worker token exists in
 * plaintext only inside Crypt encryption until the single claim.
 */
class MuseAppPairing extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CLAIMED = 'claimed';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_REVOKED = 'revoked';

    /** Minutes a pending pairing (and, after approval, the claim
     *  window for the encrypted token) stays valid. */
    public const TTL_MINUTES = 10;

    /** Seconds the app should wait between poll calls. */
    public const POLL_INTERVAL_SECONDS = 3;

    /** Failed device-secret polls before the pairing is revoked. */
    public const MAX_FAILED_ATTEMPTS = 10;

    /** The dedicated, non-admin Flowera identity of the local app. */
    public const APP_USER_NAME = 'OpenAI App Pak Riza';
    public const APP_USER_EMAIL = 'openai-app@rizkipanel.com';
    public const APP_DIVISION = 'Aplikasi Lokal';
    public const APP_JOB_TITLE = 'Aplikasi OpenAI Lokal Pak Riza';
    public const APP_ACCOUNT_LABEL = 'openai-app lokal';

    /**
     * Private chats the app worker is assigned on approval:
     * Anto General Manager (8), Alan SPV Digmed (15),
     * Billy Staf Digmed (18); plus group RIZKI DEV CORPORATION (26).
     * Names are only a fallback when an id no longer exists.
     *
     * @var array<int, string>
     */
    public const PEER_USERS = [
        8 => 'Anto General Manager',
        15 => 'Alan SPV Digmed',
        18 => 'Billy Staf Digmed',
    ];

    public const GROUP_CONVERSATION_ID = 26;
    public const GROUP_NAME = 'RIZKI DEV CORPORATION';

    protected $fillable = [
        'code_hash',
        'device_secret_hash',
        'device_name',
        'status',
        'worker_id',
        'encrypted_token',
        'expires_at',
        'approved_by',
        'approved_at',
        'claimed_at',
        'attempts',
        'ip_hash',
        'user_agent_hash',
    ];

    protected $hidden = [
        'code_hash',
        'device_secret_hash',
        'encrypted_token',
        'ip_hash',
        'user_agent_hash',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'approved_at' => 'datetime',
            'claimed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(MuseWorker::class, 'worker_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Normalize a typed/shown code to "RP-XXXXXX", or null when it
     * cannot be one. Accepts lower case and a missing "RP-" prefix
     * so Pak Riza can relay the code by voice/chat without fuss.
     */
    public static function normalizeCode(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));
        $code = str_replace([' ', '_'], '', $code);
        if (preg_match('/^[A-Z0-9]{6}$/', $code)) {
            $code = 'RP-' . $code;
        }

        return preg_match('/^RP-[A-Z0-9]{6}$/', $code) ? $code : null;
    }

    public static function hashValue(string $value): string
    {
        return hash('sha256', $value);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
