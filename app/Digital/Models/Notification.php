<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $table = 'dm_notifications';

    protected $guarded = ['id'];

    protected $casts = ['read_at' => 'datetime'];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
