<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BulkEmailRecipient extends Model
{
    public $timestamps = false;

    protected $fillable = ['bulk_email_id', 'user_id', 'email', 'name', 'status', 'error', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];
}
