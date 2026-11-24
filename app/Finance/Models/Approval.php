<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Approval extends FinanceModel
{
    protected $table = 'finance_approvals';

    protected $casts = ['amount' => 'decimal:2', 'requested_at' => 'datetime', 'decided_at' => 'datetime', 'escalated' => 'boolean'];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function typeLabel(): string
    {
        return config('finance.documents.'.$this->approvable_type, $this->approvable_type);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'pending' && $this->requested_at
            && $this->requested_at->lt(now()->subDays((int) config('finance.escalation_days', 3)));
    }
}
