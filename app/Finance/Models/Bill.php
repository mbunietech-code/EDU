<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends FinanceModel
{
    use HasApprovals, HasAttachments;

    public const DOC_TYPE = 'bill';
    public const ATTACH_TYPE = 'bill';

    public const OPEN_STATUSES = ['approved', 'partially_paid'];

    protected $table = 'finance_bills';

    protected $casts = ['bill_date' => 'date', 'due_date' => 'date', 'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2',
        'withholding_total' => 'decimal:2', 'total' => 'decimal:2', 'amount_paid' => 'decimal:2', 'approved_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(BillLine::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BillPayment::class)->latest('id');
    }

    public function balance(): float
    {
        return round((float) $this->total - (float) $this->amount_paid, 2);
    }

    /** Amount already placed in a payment batch that is not yet released. */
    public function scheduledAmount(): float
    {
        return (float) $this->payments()->where('status', 'scheduled')->sum('amount');
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true) && $this->due_date && $this->due_date->lt(today());
    }

    public function approvalTitle(): string
    {
        return 'Bill '.$this->number.' · '.$this->supplier?->name;
    }
}
