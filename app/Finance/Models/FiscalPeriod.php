<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalPeriod extends FinanceModel
{
    protected $table = 'finance_fiscal_periods';

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime'];

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public static function forDate($date): ?self
    {
        $d = \Illuminate\Support\Carbon::parse($date)->toDateString();

        return static::whereDate('starts_on', '<=', $d)->whereDate('ends_on', '>=', $d)->first();
    }
}
