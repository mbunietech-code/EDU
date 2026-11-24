<?php

namespace App\Hr\Models;

class ReviewCycle extends HrModel
{
    protected $table = 'hr_review_cycles';

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'review_due_on' => 'date',
    ];

    public function reviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Review::class, 'cycle_id');
    }

    public function goals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Goal::class, 'cycle_id');
    }
}
