<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'features',
        'price',
        'cost_price',
        'image',
        'status',
        'type',
        'software_file',
        'software_filename',
        'software_version',
        'software_key',
        'is_featured',
        'meta_title',
        'meta_description',
    ];

    protected $casts = [
        'features' => 'array',
        'price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'is_featured' => 'boolean',
        'type' => 'string',
    ];

    public function isSoftware(): bool
    {
        return $this->type === 'software';
    }

    /** Mbunie VPN access, activated on vpn.mbuniehub.com when the order is confirmed. */
    public function isVpn(): bool
    {
        return $this->type === 'vpn';
    }

    /**
     * Mbunie VPN is bought on vpn.mbuniehub.com, not here: its product page,
     * order page and renewals all lead to this page instead.
     */
    public static function vpnStoreUrl(): string
    {
        return (string) config('services.mvpn.store_url', 'https://vpn.mbuniehub.com/download');
    }

    public function imageUrl(): ?string
    {
        return $this->image ? asset('storage/'.$this->image) : null;
    }

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }
}
