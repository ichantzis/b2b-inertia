<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminOrderListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    /** Order numbers of the listed page, in the order shown. */
    private function listed(array $query): array
    {
        $numbers = [];

        $this->actingAs($this->admin)->get(route('dashboard.orders.index', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$numbers) {
                $numbers = collect($page->toArray()['props']['orders']['data'])->pluck('order_number')->all();
            });

        return $numbers;
    }

    public function test_sort_keeps_the_date_filter(): void
    {
        $inRange = [
            Order::factory()->create(['total_amount' => 300, 'created_at' => '2026-11-10 12:00:00']),
            Order::factory()->create(['total_amount' => 100, 'created_at' => '2026-11-12 12:00:00']),
        ];
        Order::factory()->create(['total_amount' => 999, 'created_at' => '2026-10-01 12:00:00']);

        $this->assertSame(
            [$inRange[1]->order_number, $inRange[0]->order_number],
            $this->listed(['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'sort' => 'total_amount', 'direction' => 'asc'])
        );
    }

    public function test_date_filter_works_with_only_one_end(): void
    {
        $old = Order::factory()->create(['created_at' => '2026-10-01 12:00:00']);
        $new = Order::factory()->create(['created_at' => '2026-11-15 12:00:00']);

        $this->assertSame([$new->order_number], $this->listed(['start_date' => '2026-11-01']));
        $this->assertSame([$old->order_number], $this->listed(['end_date' => '2026-10-31']));
    }

    public function test_sort_by_customer_uses_account_name_then_billing_name(): void
    {
        // Created so that neither id/date order matches the expected name order
        $guest = Order::factory()->create(['user_id' => null, 'billing_first_name' => 'Maria', 'billing_last_name' => 'Billing']);
        $zoe = Order::factory()->for(User::factory()->state(['name' => 'Zoe Account']), 'customer')->create();
        $alex = Order::factory()->for(User::factory()->state(['name' => 'Alex Account']), 'customer')->create();

        $this->assertSame(
            [$alex->order_number, $guest->order_number, $zoe->order_number],
            $this->listed(['sort' => 'customer_name', 'direction' => 'asc'])
        );
    }

    public function test_sort_by_print_cost_sorts_by_total(): void
    {
        // Created so that neither id/date order matches the expected total order
        $middle = Order::factory()->create(['total_amount' => 200]);
        $dear = Order::factory()->create(['total_amount' => 400]);
        $cheap = Order::factory()->create(['total_amount' => 50]);

        $this->assertSame(
            [$dear->order_number, $middle->order_number, $cheap->order_number],
            $this->listed(['sort' => 'print_on_material_value', 'direction' => 'desc'])
        );
    }

    public function test_invalid_sort_values_fall_back_to_newest_first(): void
    {
        Order::factory()->create();

        $this->actingAs($this->admin)
            ->get(route('dashboard.orders.index', ['sort' => 'nope', 'direction' => 'sideways']))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.sort', 'created_at')
                    ->where('filters.direction', 'desc')
            );
    }
}
