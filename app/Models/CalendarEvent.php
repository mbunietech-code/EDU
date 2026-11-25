<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A dated event or reminder on the admin calendar: private to its creator, or shared with every admin. */
class CalendarEvent extends Model
{
    public const VISIBILITY = ['private' => 'Only me', 'admins' => 'All admins'];

    protected $fillable = ['title', 'notes', 'event_date', 'event_time', 'visibility', 'remind', 'reminded_at', 'created_by'];

    protected $casts = ['event_date' => 'date', 'remind' => 'boolean', 'reminded_at' => 'datetime'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** What this person may see: their own events, plus anything shared with all admins. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('visibility', 'admins'));
    }

    /** Only the creator (or a super admin) changes or removes an event. */
    public function editableBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id || $user->isSuperAdmin();
    }

    public function timeLabel(): ?string
    {
        return $this->event_time ? substr((string) $this->event_time, 0, 5) : null;
    }

    /** How many events fall on today for this person (shown on the nav bar button). */
    public static function todayCountFor(User $user): int
    {
        return static::query()->visibleTo($user)->whereDate('event_date', today())->count();
    }
}
