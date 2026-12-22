<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Workspace extends Model
{
    protected $fillable = ['name', 'slug', 'owner_user_id', 'is_default'];
    protected function casts(): array { return ['is_default' => 'boolean']; }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function users(): HasMany { return $this->hasMany(User::class); }
    public function conversations(): HasMany { return $this->hasMany(Conversation::class); }
    public function museWorkers(): HasMany { return $this->hasMany(MuseWorker::class); }
}
