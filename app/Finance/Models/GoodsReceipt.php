<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceipt extends FinanceModel
{
    protected $table = 'finance_goods_receipts';

    protected $casts = ['received_on' => 'date', 'lines' => 'array'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
