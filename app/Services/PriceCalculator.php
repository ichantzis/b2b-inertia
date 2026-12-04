<?php

namespace App\Services;

use App\Models\User;

/**
 * Server-side source of truth for print prices.
 *
 * Mirrors the pricing rules of resources/js/components/ArtworkCustomizer.vue:
 * - canvas + "noframe" frame  -> pricing_config.canvas_noframe
 * - canvas + any frame colour -> pricing_config.canvas_framed
 * - poster (any frame)        -> pricing_config.poster_framed (no oil option)
 * - oil print type            -> oil_price, falling back to price
 * Sizes are matched orientation-independently ("70x50" == "50x70").
 */
class PriceCalculator
{
    public const TYPES = ['canvas', 'poster'];

    public const FRAMES = ['black', 'white', 'natural', 'walnut', 'oak', 'crema', 'gold', 'silver', 'noframe'];

    public const PRINT_TYPES = ['mono', 'oil'];

    /** @var array<string, array<string, array{mono: float, oil: float}>>|null */
    private ?array $table = null;

    public function __construct(protected SettingsService $settings)
    {
    }

    /**
     * Catalogue price before any customer discount, or null if this combination isn't sold.
     */
    public function basePrice(string $type, string $frame, string $printType, string $size): ?float
    {
        $this->table ??= self::buildTable((array) $this->settings->get('pricing_config', []));

        return self::lookup($this->table, $type, $frame, $printType, $size);
    }

    public function discountFor(?User $user): float
    {
        if (! $user) {
            return 0.0;
        }

        $user->loadMissing('pricingTier');

        return (float) ($user->pricingTier?->discount_percentage ?? 0);
    }

    public static function finalPrice(float $basePrice, float $discountPercentage): float
    {
        if ($discountPercentage <= 0) {
            return $basePrice;
        }

        return round($basePrice * (1 - ($discountPercentage / 100)), 2);
    }

    /**
     * Price fields in the shape stored in cart_items.artwork_data, or null if not sold.
     *
     * @return array{base_price: float, price: float, discount_percentage: float}|null
     */
    public function priceFor(string $type, string $frame, string $printType, string $size, ?User $user = null): ?array
    {
        $base = $this->basePrice($type, $frame, $printType, $size);
        if ($base === null) {
            return null;
        }

        $discount = $this->discountFor($user);

        return [
            'base_price' => $base,
            'price' => self::finalPrice($base, $discount),
            'discount_percentage' => $discount,
        ];
    }

    /** The lists of a price list (pricing_config, and the platform's wholesale list). */
    public const LISTS = ['canvas_framed', 'canvas_noframe', 'poster_framed'];

    /**
     * Validation rules for a price list submitted as $field (e.g. "pricing_config").
     */
    public static function configRules(string $field): array
    {
        $rules = [$field => 'sometimes|array'];

        foreach (self::LISTS as $list) {
            $rules["{$field}.{$list}"] = 'sometimes|array';
            $rules["{$field}.{$list}.*.size"] = "required_with:{$field}|string";
            $rules["{$field}.{$list}.*.price"] = "required_with:{$field}|numeric|min:0";

            if ($list !== 'poster_framed') { // posters have no oil option
                $rules["{$field}.{$list}.*.oil_price"] = 'nullable|numeric|min:0';
            }
        }

        return $rules;
    }

    /**
     * Each list in display order: rectangles before squares, then by area.
     */
    public static function sortConfig(array $config): array
    {
        foreach ($config as &$items) {
            if (! is_array($items)) {
                continue;
            }

            usort($items, function ($a, $b) {
                $partsA = array_map('intval', explode('x', strtolower(trim((string) ($a['size'] ?? '')))));
                $partsB = array_map('intval', explode('x', strtolower(trim((string) ($b['size'] ?? '')))));

                // Bad data last
                if (count($partsA) < 2) {
                    return 1;
                }
                if (count($partsB) < 2) {
                    return -1;
                }

                $isSquareA = $partsA[0] === $partsA[1];
                $isSquareB = $partsB[0] === $partsB[1];

                if ($isSquareA !== $isSquareB) {
                    return $isSquareA ? 1 : -1;
                }

                return ($partsA[0] * $partsA[1]) <=> ($partsB[0] * $partsB[1]);
            });
        }
        unset($items);

        return $config;
    }

    /**
     * Turn the raw pricing_config setting into [list => [normalisedSize => [mono, oil]]].
     * Entries with an empty or zero price are skipped, as in the customizer.
     */
    public static function buildTable(array $config): array
    {
        $table = [];

        foreach (self::LISTS as $list) {
            $table[$list] = [];

            foreach ((array) ($config[$list] ?? []) as $item) {
                $size = self::normaliseSize((string) ($item['size'] ?? ''));
                $price = (float) ($item['price'] ?? 0);

                if ($size === null || $price <= 0) {
                    continue;
                }

                $oil = (float) ($item['oil_price'] ?? 0);

                $table[$list][$size] = [
                    'mono' => $price,
                    'oil' => $oil > 0 ? $oil : $price,
                ];
            }
        }

        return $table;
    }

    public static function lookup(array $table, string $type, string $frame, string $printType, string $size): ?float
    {
        $size = self::normaliseSize($size);
        if ($size === null) {
            return null;
        }

        $list = match ($type) {
            'canvas' => $frame === 'noframe' ? 'canvas_noframe' : 'canvas_framed',
            'poster' => 'poster_framed',
            default => null,
        };

        $entry = $list ? ($table[$list][$size] ?? null) : null;
        if (! $entry) {
            return null;
        }

        return ($type === 'canvas' && $printType === 'oil') ? $entry['oil'] : $entry['mono'];
    }

    /**
     * "70x50", " 50X70 " -> "50x70"; anything that isn't two positive integers -> null.
     */
    public static function normaliseSize(string $size): ?string
    {
        if (! preg_match('/^\s*(\d+)\s*x\s*(\d+)\s*$/i', $size, $m)) {
            return null;
        }

        [$a, $b] = [(int) $m[1], (int) $m[2]];
        if ($a <= 0 || $b <= 0) {
            return null;
        }

        return min($a, $b) . 'x' . max($a, $b);
    }
}
