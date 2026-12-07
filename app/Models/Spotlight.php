<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** "Best researcher / customer of the month or year", chosen by an admin and shown on the home page. */
class Spotlight extends Model
{
    public const DISK = 'private';

    public const KINDS = ['month' => 'Of the month', 'year' => 'Of the year'];

    protected $fillable = ['user_id', 'display_name', 'kind', 'period', 'title', 'motivation', 'photo_path', 'is_published'];

    protected $casts = [
        'period' => 'date',
        'is_published' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleted(function (self $s) {
            if ($s->photo_path) {
                Storage::disk(self::DISK)->delete($s->photo_path);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('is_published', true);
    }

    public function periodLabel(): string
    {
        return $this->kind === 'year' ? $this->period->format('Y') : $this->period->format('F Y');
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('public.media.spotlight', [$this, 'v' => $this->updated_at?->timestamp]) : null;
    }
}
