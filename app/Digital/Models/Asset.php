<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    protected $table = 'dm_assets';

    protected $guarded = ['id'];

    protected $casts = ['tags' => 'array', 'license_expires_on' => 'date'];

    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'owner_user_id');
    }

    public function previous(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Asset::class, 'previous_id');
    }
}
