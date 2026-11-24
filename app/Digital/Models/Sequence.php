<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Sequence extends Model
{
    protected $table = 'dm_sequences';

    protected $guarded = ['id'];

    public $timestamps = false;
}
