<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A customer's own words for the home page. Visible publicly only once an admin approved it. */
class Testimonial extends Model
{
    public const DISK = 'private';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = ['user_id', 'body', 'rating', 'role_label', 'photo_path', 'status', 'is_featured', 'admin_note', 'approved_at'];

    protected $casts = [
        'rating' => 'integer',
        'is_featured' => 'boolean',
        'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleted(function (self $t) {
            if ($t->photo_path) {
                Storage::disk(self::DISK)->delete($t->photo_path);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', self::APPROVED);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('public.media.testimonial', [$this, 'v' => $this->updated_at?->timestamp]) : null;
    }

    public function initial(): string
    {
        return strtoupper(mb_substr((string) ($this->user?->name ?? '?'), 0, 1));
    }
}
