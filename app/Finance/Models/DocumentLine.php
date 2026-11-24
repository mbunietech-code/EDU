<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lines of quotes and invoices. product_id points at the main-site products table. */
class DocumentLine extends FinanceModel
{
    protected $table = 'finance_document_lines';

    protected $casts = ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'tax_amount' => 'decimal:2', 'line_total' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }
}
