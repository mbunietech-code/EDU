<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class BudgetRequest extends Model
{
    protected $table = 'dm_budget_requests';

    protected $guarded = ['id'];

    protected $casts = ['needed_by' => 'date', 'sent_at' => 'datetime', 'synced_at' => 'datetime', 'amount' => 'decimal:2'];

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function creator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
