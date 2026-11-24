<?php

namespace App\Hr\Models;

class TrainingEnrollment extends HrModel
{
    protected $table = 'hr_training_enrollments';

    protected $casts = [
        'completed_on' => 'date',
    ];

    public function program(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class, 'program_id');
    }
}
