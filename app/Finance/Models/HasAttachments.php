<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasAttachments
{
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'attachable_id')->where('attachable_type', static::ATTACH_TYPE)->latest('id');
    }
}
