<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PurchaseRequest extends FinanceModel
{
    use HasApprovals, HasAttachments;

    public const DOC_TYPE = 'purchase_request';
    public const ATTACH_TYPE = 'purchase_request';

    protected $table = 'finance_purchase_requests';

    protected $casts = ['needed_by' => 'date', 'estimated_total' => 'decimal:2', 'approved_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function order(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class);
    }
}
