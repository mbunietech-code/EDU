<?php

namespace App\Hr\Models;

class Announcement extends HrModel
{
    protected $table = 'hr_announcements';

    protected $casts = [
        'publish_at' => 'datetime',
        'requires_ack' => 'boolean',
    ];

    public function reads(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AnnouncementRead::class, 'announcement_id');
    }
}
