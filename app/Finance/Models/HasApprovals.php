<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Documents that go through maker-checker approval.
 * DOC_TYPE matches a key in config('finance.documents').
 */
trait HasApprovals
{
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'approvable_id')->where('approvable_type', static::DOC_TYPE)->latest('id');
    }

    public function pendingApproval(): ?Approval
    {
        return $this->approvals()->where('status', 'pending')->first();
    }

    public function approvalTitle(): string
    {
        return config('finance.documents.'.static::DOC_TYPE, static::DOC_TYPE).' '.($this->number ?? '#'.$this->id);
    }
}
