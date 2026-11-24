<?php

namespace App\Hr\Models;

class Asset extends HrModel
{
    protected $table = 'hr_assets';

    protected $casts = [
        'value' => 'decimal:2',
    ];

    public function assignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'asset_id')->latest('id');
    }
}
