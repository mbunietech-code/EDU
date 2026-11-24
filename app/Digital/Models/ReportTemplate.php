<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class ReportTemplate extends Model
{
    protected $table = 'dm_report_templates';

    protected $guarded = ['id'];

    protected $casts = ['filters' => 'array'];

    public function creator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
