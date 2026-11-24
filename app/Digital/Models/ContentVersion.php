<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class ContentVersion extends Model
{
    protected $table = 'dm_content_versions';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
