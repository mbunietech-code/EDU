<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A .docx edited in the browser by the team. Every save is kept as a version on the private disk. */
class Document extends Model
{
    public const DISK = 'private';

    protected $fillable = ['owner_id', 'research_request_id', 'title', 'current_version', 'size', 'last_saved_at', 'last_saved_by'];

    protected $casts = ['last_saved_at' => 'datetime', 'current_version' => 'integer', 'size' => 'integer'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function lastSavedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_saved_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(DocumentShare::class);
    }

    /** Who may do what: the owner and super admins edit; others only through a share. */
    public function roleFor(User $user): ?string
    {
        if ($user->isSuperAdmin() || (int) $user->id === (int) $this->owner_id) {
            return 'owner';
        }

        return $this->shares()->where('user_id', $user->id)->value('role');
    }

    public function canView(User $user): bool
    {
        return $this->roleFor($user) !== null;
    }

    public function canEdit(User $user): bool
    {
        return in_array($this->roleFor($user), ['owner', 'edit'], true);
    }

    public function scopeVisibleTo($query, User $user)
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('owner_id', $user->id)
            ->orWhereIn('id', DocumentShare::where('user_id', $user->id)->select('document_id')));
    }
}
