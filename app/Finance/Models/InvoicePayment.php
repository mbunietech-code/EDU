<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePayment extends FinanceModel
{
    protected $table = 'finance_invoice_payments';

    protected $casts = ['amount' => 'decimal:2', 'received_on' => 'date'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }
}
