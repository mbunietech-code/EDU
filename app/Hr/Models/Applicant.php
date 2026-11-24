<?php

namespace App\Hr\Models;

class Applicant extends HrModel
{
    protected $table = 'hr_applicants';

    protected $casts = [
        'offer_start_date' => 'date',
        'retain_until' => 'date',
        'offer_salary' => 'decimal:2',
    ];

    public function vacancy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vacancy::class, 'vacancy_id');
    }

    public function interviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Interview::class, 'applicant_id')->orderBy('scheduled_at');
    }
}
