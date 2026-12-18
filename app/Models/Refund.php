<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    public const METHODS = ['M-Pesa', 'Mixx by Yas', 'Airtel Money', 'HaloPesa', 'Bank', 'PayPal', 'Cash', 'Other'];

    protected $fillable = ['order_id', 'subscription_id', 'user_id', 'amount_paid', 'total_days', 'used_days', 'amount', 'requested_on', 'method', 'reference', 'reason', 'refunded_by'];

    protected $casts = ['amount_paid' => 'decimal:2', 'amount' => 'decimal:2', 'requested_on' => 'date'];

    private static ?bool $ready = null;

    /** Off until database/alters/0069 is applied, so other pages keep working. */
    public static function ready(): bool
    {
        return self::$ready ??= \Illuminate\Support\Facades\Schema::hasTable('refunds');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }
}
