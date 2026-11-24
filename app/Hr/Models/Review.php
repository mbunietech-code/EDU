<?php

namespace App\Hr\Models;

class Review extends HrModel
{
    protected $table = 'hr_reviews';

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    public function cycle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'cycle_id');
    }

    public function reviewer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'reviewer_user_id');
    }
}
