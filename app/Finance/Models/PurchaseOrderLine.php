<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends FinanceModel
{
    protected $table = 'finance_purchase_order_lines';

    protected $casts = ['quantity' => 'decimal:2', 'received_quantity' => 'decimal:2', 'unit_cost' => 'decimal:2',
        'tax_amount' => 'decimal:2', 'line_total' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }
}
