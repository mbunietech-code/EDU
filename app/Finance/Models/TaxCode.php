<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxCode extends FinanceModel
{
    protected $table = 'finance_tax_codes';

    public const KINDS = ['vat' => 'VAT', 'withholding' => 'Withholding tax', 'other' => 'Other'];

    protected $casts = ['rate' => 'decimal:4', 'is_active' => 'boolean'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function label(): string
    {
        return $this->code.' ('.rtrim(rtrim(number_format((float) $this->rate, 2), '0'), '.').'%)';
    }

    public function amountOn(float $net): float
    {
        return round($net * (float) $this->rate / 100, 2);
    }
}
