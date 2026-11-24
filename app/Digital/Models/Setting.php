<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'dm_settings';

    protected $guarded = ['id'];
}
