<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Prod table finance_money_accounts; balance comes from its ledger account. */
class MoneyAccount extends FinanceModel
{
    protected $table = 'finance_money_accounts';

    public const TYPES = [
        'bank' => 'Bank',
        'cash' => 'Cash / petty cash',
        'mobile_money' => 'Mobile money',
        'wallet' => 'Online wallet',
    ];

    protected $casts = ['opening_balance' => 'decimal:2', 'opening_date' => 'date', 'payment_methods' => 'array', 'is_active' => 'boolean'];

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class);
    }

    public function statements(): HasMany
    {
        return $this->hasMany(BankStatement::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function maskedNumber(): string
    {
        $n = (string) $this->number;

        return strlen($n) > 4 ? str_repeat('•', min(6, strlen($n) - 4)).substr($n, -4) : $n;
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->orderBy('name');
    }
}
