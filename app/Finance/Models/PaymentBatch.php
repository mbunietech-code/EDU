<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentBatch extends FinanceModel
{
    use HasApprovals;

    public const DOC_TYPE = 'payment_batch';

    protected $table = 'finance_payment_batches';

    protected $casts = ['payment_date' => 'date', 'total' => 'decimal:2', 'approved_at' => 'datetime', 'released_at' => 'datetime'];

    public function payments(): HasMany
    {
        return $this->hasMany(BillPayment::class);
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
