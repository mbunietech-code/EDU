<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Installment extends FinanceModel
{
    protected $table = 'finance_installments';

    protected $casts = ['due_date' => 'date', 'amount' => 'decimal:2', 'amount_paid' => 'decimal:2'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function balance(): float
    {
        return round((float) $this->amount - (float) $this->amount_paid, 2);
    }
}
