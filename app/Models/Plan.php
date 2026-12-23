<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'name',
        'description',
        'duration_type',
        'duration_days',
        'mvpn_plan_code',
        'mbunie_plan_code',
        'price',
        'status',
        'sort_order',
    ];

    protected $casts = [
        'duration_type' => 'string',
        'duration_days' => 'integer',
        'sort_order' => 'integer',
    ];

    public function isLifetime(): bool
    {
        return $this->duration_type === 'lifetime';
    }

    public function durationLabel(): string
    {
        return $this->isLifetime() ? 'Lifetime' : $this->duration_days.' days';
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
