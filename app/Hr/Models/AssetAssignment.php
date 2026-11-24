<?php

namespace App\Hr\Models;

class AssetAssignment extends HrModel
{
    protected $table = 'hr_asset_assignments';

    protected $casts = [
        'assigned_on' => 'date',
        'due_back_on' => 'date',
        'returned_on' => 'date',
    ];

    public function asset(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
