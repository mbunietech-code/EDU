<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    protected $table = 'dm_campaigns';

    protected $guarded = ['id'];

    protected $casts = ['channel_ids' => 'array', 'team_user_ids' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime', 'budget_planned' => 'decimal:2', 'target_value' => 'decimal:2'];

    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'owner_user_id');
    }

    public function posts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Post::class, 'campaign_id');
    }

    public function leads(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Lead::class, 'campaign_id');
    }

    public function spend(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Spend::class, 'campaign_id');
    }

    public function budgetLines(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BudgetLine::class, 'campaign_id');
    }

    public function metrics(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Metric::class, 'campaign_id');
    }

    public function budgetRequests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BudgetRequest::class, 'campaign_id');
    }
}
