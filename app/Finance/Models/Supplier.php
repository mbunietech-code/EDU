<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Supplier extends FinanceModel
{
    protected $table = 'finance_suppliers';

    protected $casts = ['bank_account_number' => 'encrypted'];

    protected $hidden = ['bank_account_number'];

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function bankChanges(): HasMany
    {
        return $this->hasMany(SupplierBankChange::class)->latest('id');
    }

    public function defaultExpenseAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'default_expense_account_id');
    }

    public function maskedBankAccount(): string
    {
        $n = (string) $this->bank_account_number;

        return $n === '' ? '—' : '••••'.substr($n, -4);
    }

    public function outstanding(): float
    {
        return (float) $this->bills()->whereIn('status', Bill::OPEN_STATUSES)->sum(DB::raw('total - amount_paid'));
    }
}
