<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Customer extends FinanceModel
{
    protected $table = 'finance_customers';

    protected $casts = ['credit_limit' => 'decimal:2'];

    /** Optional link to the main-site member account. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function balance(): float
    {
        return (float) $this->invoices()->whereIn('status', Invoice::OPEN_STATUSES)
            ->sum(DB::raw('total - amount_paid - credited'));
    }
}
