<?php

namespace App\Hr\Models;

class AnnouncementRead extends HrModel
{
    protected $table = 'hr_announcement_reads';

    protected $casts = [
        'read_at' => 'datetime',
        'acknowledged_at' => 'datetime',
    ];
}
