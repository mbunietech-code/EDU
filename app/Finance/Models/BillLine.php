<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillLine extends FinanceModel
{
    protected $table = 'finance_bill_lines';

    protected $casts = ['quantity' => 'decimal:2', 'unit_cost' => 'decimal:2', 'tax_amount' => 'decimal:2',
        'withholding_amount' => 'decimal:2', 'line_total' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }

    public function withholdingCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'withholding_code_id');
    }
}
