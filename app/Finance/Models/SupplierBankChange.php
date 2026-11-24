<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierBankChange extends FinanceModel
{
    use HasApprovals;

    public const DOC_TYPE = 'supplier_bank_change';

    protected $table = 'finance_supplier_bank_changes';

    protected $casts = ['bank_account_number' => 'encrypted', 'approved_at' => 'datetime'];

    protected $hidden = ['bank_account_number'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvalTitle(): string
    {
        return 'Bank details change: '.$this->supplier?->name;
    }
}
