<?php

namespace App\Hr\Models;

class Interview extends HrModel
{
    protected $table = 'hr_interviews';

    protected $casts = [
        'scheduled_at' => 'datetime',
    ];

    public function applicant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Applicant::class, 'applicant_id');
    }
}
