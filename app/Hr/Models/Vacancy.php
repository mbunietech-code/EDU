<?php

namespace App\Hr\Models;

class Vacancy extends HrModel
{
    protected $table = 'hr_vacancies';

    protected $casts = [
        'closes_on' => 'date',
    ];

    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }

    public function position(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Position::class, 'finance_position_id');
    }

    public function applicants(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Applicant::class, 'vacancy_id');
    }
}
