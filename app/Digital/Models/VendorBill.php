<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class VendorBill extends Model
{
    protected $table = 'dm_vendor_bills';

    protected $guarded = ['id'];

    protected $casts = ['lines' => 'array', 'bill_date' => 'date', 'due_date' => 'date', 'sent_at' => 'datetime', 'total' => 'decimal:2'];

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }
}
