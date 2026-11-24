<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillPayment extends FinanceModel
{
    protected $table = 'finance_bill_payments';

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PaymentBatch::class, 'payment_batch_id');
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }
}
