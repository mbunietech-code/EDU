<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only. Each row carries a SHA-256 hash of its content plus the
 * previous row's hash, so editing or deleting a row breaks the chain and
 * the Audit page reports it.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'finance_audit_logs';

    protected $guarded = ['id'];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit log entries are immutable.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function computeHash(): string
    {
        return hash('sha256', implode('|', [
            $this->prev_hash, $this->user_id, $this->event, $this->subject_type, $this->subject_id,
            $this->summary, json_encode($this->changes), $this->created_at?->format('Y-m-d H:i:s'),
        ]));
    }
}
