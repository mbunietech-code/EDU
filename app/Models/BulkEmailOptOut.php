<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BulkEmailOptOut extends Model
{
    public $timestamps = false;

    protected $table = 'bulk_email_optouts';

    protected $fillable = ['email', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
