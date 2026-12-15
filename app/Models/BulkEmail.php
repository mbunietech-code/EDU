<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BulkEmail extends Model
{
    public const STATUSES = ['sending' => 'Sending', 'paused' => 'Paused', 'done' => 'Done', 'cancelled' => 'Cancelled'];

    protected $fillable = ['created_by', 'subject', 'body', 'audience', 'filters', 'status', 'paused_reason', 'finished_at'];

    protected $casts = ['filters' => 'array', 'finished_at' => 'datetime'];

    public function recipients(): HasMany
    {
        return $this->hasMany(BulkEmailRecipient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<string,int> counts by recipient status */
    public function counts(): array
    {
        $by = $this->recipients()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'pending' => (int) ($by['pending'] ?? 0), 'sent' => (int) ($by['sent'] ?? 0),
            'failed' => (int) ($by['failed'] ?? 0), 'skipped' => (int) ($by['skipped'] ?? 0), 'total' => (int) $by->sum(),
        ];
    }
}
