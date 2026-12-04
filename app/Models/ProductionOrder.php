<?php

namespace App\Models;

use App\Tenancy\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An order a shop sent to the platform for production (App\Services\ProductionService).
 *
 * Scoped to its shop like other shop data, so a shop admin only sees their own; the platform's
 * production queue uses acrossShops(). Items, wholesale prices and the ship-to address are
 * snapshots from the moment the order was sent.
 */
class ProductionOrder extends Model
{
    use BelongsToShop;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_IN_PRODUCTION = 'in_production';

    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_IN_PRODUCTION,
        self::STATUS_SHIPPED,
        self::STATUS_CANCELLED,
    ];

    /** Still to be made. */
    public const OPEN_STATUSES = [self::STATUS_QUEUED, self::STATUS_IN_PRODUCTION];

    public const SHIP_TO_CUSTOMER = 'customer';

    public const SHIP_TO_SHOP = 'shop';

    protected $fillable = [
        'shop_id',
        'order_id',
        'status',
        'ship_to',
        'shipping_address',
        'items',
        'wholesale_total',
        'sent_by',
        'sent_at',
        'started_at',
        'shipped_at',
        'tracking_number',
        'carrier',
        'shop_notes',
        'platform_notes',
    ];

    protected function casts(): array
    {
        return [
            'shipping_address' => 'array',
            'items' => 'array',
            'wholesale_total' => 'decimal:2',
            'sent_at' => 'datetime',
            'started_at' => 'datetime',
            'shipped_at' => 'datetime',
        ];
    }

    /** The shop's order (looked up in any shop, so the platform can follow it). */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('shop');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by')->withoutGlobalScope('shop');
    }

    /** Sent by a retail shop, so it has a wholesale cost (the original shop's own orders do not). */
    public function isWholesale(): bool
    {
        return (int) $this->shop_id !== Shop::DEFAULT_ID;
    }

    /** A wholesale order with an item the wholesale price list had no price for. */
    public function wholesaleMissing(): bool
    {
        return $this->isWholesale()
            && collect($this->items)->contains(fn (array $item) => $item['wholesale_price'] === null);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }
}
