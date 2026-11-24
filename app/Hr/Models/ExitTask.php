<?php

namespace App\Hr\Models;

class ExitTask extends HrModel
{
    protected $table = 'hr_exit_tasks';

    protected $casts = [
        'mandatory' => 'boolean',
        'completed_at' => 'datetime',
    ];

    public function completer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'completed_by');
    }
}
