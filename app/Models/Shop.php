<?php

namespace App\Models;

use App\Tenancy\CurrentShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A retail shop on its own domain(s). Shop 1 is the original site (artcollector.gr).
 * Shop-specific rows carry shop_id (see App\Tenancy\BelongsToShop); the catalog is shared.
 */
class Shop extends Model
{
    /** The original site; existing data was assigned to it by the multi-shop migration. */
    public const DEFAULT_ID = 1;

    protected $fillable = ['name', 'is_active', 'mail_from_address', 'mail_from_name'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** The shop the current request or job runs as (null in plain console commands). */
    public static function current(): ?self
    {
        return app(CurrentShop::class)->get();
    }

    public static function currentId(): ?int
    {
        return app(CurrentShop::class)->id();
    }

    public function domains(): HasMany
    {
        return $this->hasMany(ShopDomain::class);
    }

    public function primaryDomain(): HasOne
    {
        return $this->hasOne(ShopDomain::class)->where('is_primary', true);
    }

    // The shop's own rows, whichever shop is current (platform overview: Dashboard > Shops).
    // Without lifting the "shop" scope they would also be filtered by the current shop.

    public function users(): HasMany
    {
        return $this->hasMany(User::class)->withoutGlobalScope('shop');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->withoutGlobalScope('shop');
    }

    public function productionOrders(): HasMany
    {
        return $this->hasMany(ProductionOrder::class)->withoutGlobalScope('shop');
    }

    /**
     * Base URL for links built outside a request (queued mail, console).
     * The shop on APP_URL's host keeps APP_URL itself, so its scheme and port are preserved.
     */
    public function url(): string
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $domain = $this->primaryDomain?->domain;

        if (! $domain || $domain === ShopDomain::normalize((string) parse_url($appUrl, PHP_URL_HOST))) {
            return $appUrl;
        }

        return (parse_url($appUrl, PHP_URL_SCHEME) ?: 'https') . '://' . $domain;
    }
}
