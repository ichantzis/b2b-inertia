<?php

namespace App\Services;

use App\Models\Shop;
use App\Tenancy\CurrentShop;

/**
 * The platform's wholesale price list: what a retail shop pays the platform per item.
 *
 * Same structure as a shop's pricing_config (see PriceCalculator), stored as the setting
 * "wholesale_pricing_config" of the original shop (the platform), whichever shop is current.
 * Edited in Dashboard > Settings > Wholesale prices (platform admins).
 */
class WholesalePricing
{
    public const SETTING = 'wholesale_pricing_config';

    /** @var array<string, array<string, array{mono: float, oil: float}>>|null */
    private ?array $table = null;

    public function __construct(private CurrentShop $currentShop)
    {
    }

    public static function emptyConfig(): array
    {
        return array_fill_keys(PriceCalculator::LISTS, []);
    }

    public function config(): array
    {
        $config = $this->asPlatform(fn () => app(SettingsService::class)->get(self::SETTING));

        return [...self::emptyConfig(), ...array_intersect_key((array) $config, self::emptyConfig())];
    }

    public function save(array $config): void
    {
        $config = PriceCalculator::sortConfig([...self::emptyConfig(), ...array_intersect_key($config, self::emptyConfig())]);

        $this->asPlatform(fn () => app(SettingsService::class)->set(self::SETTING, $config, 'json'));
        $this->table = null;
    }

    /** Wholesale price of one unit, or null when the list has no price for it. */
    public function unitPrice(string $type, string $frame, string $printType, string $size): ?float
    {
        $this->table ??= PriceCalculator::buildTable($this->config());

        return PriceCalculator::lookup(
            $this->table,
            strtolower($type),
            strtolower($frame),
            strtolower($printType ?: 'mono'),
            $size,
        );
    }

    /**
     * Snapshot of order items as sent to production, priced from the list when $priced
     * (retail shops; the original shop's own orders have no wholesale cost).
     *
     * @param  iterable<\App\Models\OrderItem|array>  $items  order items, or earlier snapshot items
     * @return array{items: list<array>, total: ?float, missing: bool}
     */
    public function snapshot(iterable $items, bool $priced): array
    {
        $snapshot = [];
        $total = 0.0;
        $missing = false;

        foreach ($items as $item) {
            $row = is_array($item) ? $item : [
                'order_item_id' => $item->id,
                'artwork_id' => (string) $item->artwork_id,
                'title' => $item->artwork_title ?: ($item->artwork_data['title'] ?? null),
                'img_thumb' => $item->artwork_data['img_thumb'] ?? null,
                'type' => $item->type,
                'print_type' => $item->print_type ?: 'mono',
                'frame' => $item->frame,
                'size' => $item->size,
                'quantity' => (int) $item->quantity,
            ];

            $price = $priced
                ? $this->unitPrice((string) $row['type'], (string) $row['frame'], (string) $row['print_type'], (string) $row['size'])
                : null;

            $missing = $missing || ($priced && $price === null);
            $total += ($price ?? 0) * $row['quantity'];

            $snapshot[] = [...$row, 'wholesale_price' => $price];
        }

        return [
            'items' => $snapshot,
            // No total while any item has no price: it would understate what the shop owes.
            'total' => $priced && ! $missing ? round($total, 2) : null,
            'missing' => $missing,
        ];
    }

    private function asPlatform(callable $callback): mixed
    {
        return $this->currentShop->run(Shop::findOrFail(Shop::DEFAULT_ID), $callback);
    }
}
