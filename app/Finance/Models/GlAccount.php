<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GlAccount extends FinanceModel
{
    protected $table = 'finance_gl_accounts';

    public const TYPES = [
        'asset' => 'Asset',
        'liability' => 'Liability',
        'equity' => 'Equity',
        'revenue' => 'Revenue',
        'expense' => 'Expense',
    ];

    protected $casts = ['is_postable' => 'boolean', 'is_active' => 'boolean'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** Assets and expenses increase on the debit side. */
    public function isDebitNormal(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }

    public static function key(string $systemKey): self
    {
        return static::where('system_key', $systemKey)->firstOrFail();
    }

    public function scopePostable($q)
    {
        return $q->where('is_postable', true)->where('is_active', true)->orderBy('code');
    }
}
