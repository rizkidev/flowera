<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportTicket extends Model
{
    protected $fillable = [
        'user_id', 'workspace_id', 'assigned_agent_id', 'guest_name',
        'guest_email', 'guest_token_hash', 'subject', 'status', 'last_message_at',
    ];
    protected $hidden = ['guest_token_hash'];
    protected function casts(): array { return ['last_message_at' => 'datetime']; }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function workspace(): BelongsTo { return $this->belongsTo(Workspace::class); }
    public function assignedAgent(): BelongsTo { return $this->belongsTo(User::class, 'assigned_agent_id'); }
    public function messages(): HasMany { return $this->hasMany(SupportMessage::class)->orderBy('id'); }

    public function requesterName(): string
    {
        return $this->user?->name ?? $this->guest_name ?? 'Tamu';
    }
}
