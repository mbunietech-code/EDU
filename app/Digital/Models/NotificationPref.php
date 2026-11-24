<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPref extends Model
{
    protected $table = 'dm_notification_prefs';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['enabled' => 'boolean'];
}
