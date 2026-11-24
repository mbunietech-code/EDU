<?php

namespace App\Hr\Models;

class HrCase extends HrModel
{
    protected $table = 'hr_cases';

    protected $casts = [
        'summary' => 'encrypted',
        'resolution' => 'encrypted',
        'due_on' => 'date',
        'closed_at' => 'datetime',
    ];

    public function subject(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Person::class, 'subject_staff_id');
    }

    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'owner_user_id');
    }

    public function investigator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'investigator_user_id');
    }

    public function notes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CaseNote::class, 'case_id')->latest('id');
    }
}
