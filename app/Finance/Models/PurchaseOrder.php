<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends FinanceModel
{
    use HasApprovals, HasAttachments;

    public const DOC_TYPE = 'purchase_order';
    public const ATTACH_TYPE = 'purchase_order';

    protected $table = 'finance_purchase_orders';

    protected $casts = ['order_date' => 'date', 'expected_date' => 'date', 'subtotal' => 'decimal:2',
        'tax_total' => 'decimal:2', 'total' => 'decimal:2', 'approved_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class)->latest('id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function isFullyReceived(): bool
    {
        return $this->lines->every(fn ($l) => (float) $l->received_quantity >= (float) $l->quantity);
    }
}
