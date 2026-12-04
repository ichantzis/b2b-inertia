<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class ShopDomain extends Model
{
    protected $fillable = ['shop_id', 'domain', 'is_primary'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ShopDomain $domain) {
            $domain->domain = static::normalize($domain->domain);
        });

        // ResolveShop caches host => shop id (including misses), so drop the entry on change.
        $forget = function (ShopDomain $domain) {
            Cache::forget(static::cacheKey($domain->domain));

            if ($domain->isDirty('domain') && $domain->getOriginal('domain')) {
                Cache::forget(static::cacheKey($domain->getOriginal('domain')));
            }
        };

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * "WWW.Shop.gr." => "shop.gr": domains are stored and looked up in this form.
     */
    public static function normalize(string $host): string
    {
        $host = rtrim(strtolower(trim($host)), '.');

        return preg_replace('/^www\./', '', $host);
    }

    public static function cacheKey(string $host): string
    {
        return 'shop_domain_' . static::normalize($host);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
