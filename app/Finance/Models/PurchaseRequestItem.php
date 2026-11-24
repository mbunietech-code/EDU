<?php

namespace App\Finance\Models;

class PurchaseRequestItem extends FinanceModel
{
    protected $table = 'finance_purchase_request_items';

    protected $casts = ['quantity' => 'decimal:2', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2'];
}
