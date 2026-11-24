<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payment reminder. In this local build reminders are logged, never sent. */
class Reminder extends FinanceModel
{
    protected $table = 'finance_reminders';

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
