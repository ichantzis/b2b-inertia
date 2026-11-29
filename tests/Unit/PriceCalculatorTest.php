<?php

namespace Tests\Unit;

use App\Services\PriceCalculator;
use PHPUnit\Framework\TestCase;

class PriceCalculatorTest extends TestCase
{
    private function table(): array
    {
        return PriceCalculator::buildTable([
            'canvas_framed' => [
                ['size' => '50x70', 'price' => 90, 'oil_price' => 99],
                ['size' => '50x50', 'price' => 75], // no oil_price -> falls back to price
                ['size' => '60x80', 'price' => 0],  // not sold
            ],
            'canvas_noframe' => [
                ['size' => '50x70', 'price' => 70, 'oil_price' => 77],
            ],
            'poster_framed' => [
                ['size' => '50x70', 'price' => 132],
            ],
        ]);
    }

    public function test_canvas_with_frame_uses_canvas_framed(): void
    {
        $this->assertSame(90.0, PriceCalculator::lookup($this->table(), 'canvas', 'black', 'mono', '50x70'));
        $this->assertSame(90.0, PriceCalculator::lookup($this->table(), 'canvas', 'walnut', 'mono', '50x70'));
    }

    public function test_canvas_without_frame_uses_canvas_noframe(): void
    {
        $this->assertSame(70.0, PriceCalculator::lookup($this->table(), 'canvas', 'noframe', 'mono', '50x70'));
        $this->assertSame(77.0, PriceCalculator::lookup($this->table(), 'canvas', 'noframe', 'oil', '50x70'));
    }

    public function test_oil_price_and_fallback(): void
    {
        $this->assertSame(99.0, PriceCalculator::lookup($this->table(), 'canvas', 'black', 'oil', '50x70'));
        $this->assertSame(75.0, PriceCalculator::lookup($this->table(), 'canvas', 'black', 'oil', '50x50'));
    }

    public function test_poster_ignores_frame_and_print_type(): void
    {
        $this->assertSame(132.0, PriceCalculator::lookup($this->table(), 'poster', 'black', 'mono', '50x70'));
        $this->assertSame(132.0, PriceCalculator::lookup($this->table(), 'poster', 'noframe', 'oil', '50x70'));
    }

    public function test_size_orientation_is_normalised(): void
    {
        $this->assertSame(90.0, PriceCalculator::lookup($this->table(), 'canvas', 'black', 'mono', '70x50'));
        $this->assertSame('50x70', PriceCalculator::normaliseSize(' 70X50 '));
    }

    public function test_unsold_or_invalid_combinations_return_null(): void
    {
        $table = $this->table();

        $this->assertNull(PriceCalculator::lookup($table, 'canvas', 'black', 'mono', '60x80')); // price 0
        $this->assertNull(PriceCalculator::lookup($table, 'canvas', 'black', 'mono', '100x140')); // not listed
        $this->assertNull(PriceCalculator::lookup($table, 'sticker', 'black', 'mono', '50x70'));
        $this->assertNull(PriceCalculator::lookup($table, 'canvas', 'black', 'mono', 'large'));
        $this->assertNull(PriceCalculator::lookup($table, 'canvas', 'black', 'mono', '0x70'));
    }

    public function test_discount_is_applied_and_rounded(): void
    {
        $this->assertSame(90.0, PriceCalculator::finalPrice(90.0, 0));
        $this->assertSame(76.5, PriceCalculator::finalPrice(90.0, 15));
        $this->assertSame(66.67, PriceCalculator::finalPrice(99.0, 32.66));
    }
}
