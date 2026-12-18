<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSetting extends Model
{
    protected $hidden = ['two_factor_pin'];

    protected $fillable = [
        'user_id',
        'security_notifications',
        'two_factor_enabled',
        'two_factor_pin',
        'recovery_email',
        'last_seen_visibility',
        'read_receipts',
        'default_disappearing_timer',
        'theme',
        'enter_to_send',
        'last_backup_at',
        'popup_notifications',
        'notification_sound',
        'notification_sound_type',
        'pwa_installed',
        'auto_download_wifi',
        'language',
    ];

    protected function casts(): array
    {
        return [
            'security_notifications' => 'boolean',
            'two_factor_enabled' => 'boolean',
            'read_receipts' => 'boolean',
            'enter_to_send' => 'boolean',
            'last_backup_at' => 'datetime',
            'popup_notifications' => 'boolean',
            'notification_sound' => 'boolean',
            'pwa_installed' => 'boolean',
            'auto_download_wifi' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
