<?php

namespace App\Hr\Models;

class TrainingProgram extends HrModel
{
    protected $table = 'hr_training_programs';

    protected $casts = [
        'mandatory_for' => 'array',
        'due_on' => 'date',
        'is_active' => 'boolean',
    ];

    public function enrollments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrainingEnrollment::class, 'program_id');
    }
}
