<?php

namespace App\Tenancy;

use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For every shop-specific model (users, orders, carts, coupons, settings, ...).
 *
 * - Queries only see the current shop's rows. Use acrossShops() to see every shop.
 * - New rows get the current shop's id unless shop_id is set explicitly.
 * - Without a current shop, a web request throws instead of showing every shop's data;
 *   console code (model:prune, tinker) runs unscoped.
 *
 * Note: validation rules (unique:/exists:) bypass Eloquent; add ->where('shop_id', Shop::currentId()).
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::addGlobalScope('shop', function (Builder $query) {
            $shopId = app(CurrentShop::class)->id();

            if ($shopId !== null) {
                $query->where($query->qualifyColumn('shop_id'), $shopId);

                return;
            }

            if (! app()->runningInConsole()) {
                throw new LogicException('No current shop while querying ' . static::class . '.');
            }
        });

        static::creating(function (Model $model) {
            if ($model->getAttribute('shop_id') !== null) {
                return;
            }

            $model->setAttribute('shop_id', app(CurrentShop::class)->id()
                ?? throw new LogicException('No current shop for the new ' . static::class . '; set shop_id or use CurrentShop::run().'));
        });
    }

    /** A query over every shop's rows (production overview, global uniqueness checks). */
    public static function acrossShops(): Builder
    {
        return static::withoutGlobalScope('shop');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
