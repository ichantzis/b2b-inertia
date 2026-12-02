<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OrderNumberTest extends TestCase
{
    use RefreshDatabase;

    private const FORMAT = '/^ORD-\d{6}-[2-9A-HJKMNP-Z]{4}$/';

    private function createOrder(array $overrides = []): Order
    {
        return Order::factory()->create($overrides);
    }

    public function test_new_order_gets_date_and_random_number(): void
    {
        $order = $this->createOrder();

        $this->assertMatchesRegularExpression(self::FORMAT, $order->order_number);
        $this->assertStringStartsWith(
            'ORD-' . now(Order::ORDER_NUMBER_TIMEZONE)->format('ymd') . '-',
            $order->order_number
        );
    }

    public function test_date_part_uses_greek_time_not_utc(): void
    {
        // 23:30 UTC on 1 Dec is already 2 Dec in Athens.
        Carbon::setTestNow(Carbon::parse('2026-12-01 23:30:00', 'UTC'));

        try {
            $this->assertStringStartsWith('ORD-261202-', Order::generateOrderNumber());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_explicit_order_number_is_kept(): void
    {
        $order = $this->createOrder(['order_number' => 'ORD-00024']);

        $this->assertSame('ORD-00024', $order->fresh()->order_number);
    }

    public function test_order_numbers_are_unique(): void
    {
        $numbers = collect(range(1, 20))->map(fn () => $this->createOrder()->order_number);

        $this->assertCount(20, $numbers->unique());
    }
}
