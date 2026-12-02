<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AbandonedOrdersTest extends TestCase
{
    use RefreshDatabase;

    private function createOrder(User $user, array $attributes): Order
    {
        $order = Order::factory()->create(array_merge([
            'user_id' => $user->id,
            'payment_method' => 'stripe',
        ], $attributes));

        OrderItem::create([
            'order_id' => $order->id,
            'artwork_id' => 'A1',
            'price' => 100,
            'quantity' => 1,
        ]);

        return $order;
    }

    /**
     * One of each case that matters, keyed by a readable name.
     *
     * @return array<string, Order>
     */
    private function createMixedOrders(User $user): array
    {
        return [
            'edit_details' => $this->createOrder($user, ['payment_status' => 'cancelled', 'status' => 'cancelled']),
            'stripe_expired' => $this->createOrder($user, ['payment_status' => 'expired', 'status' => 'cancelled']),
            'stripe_failed' => $this->createOrder($user, ['payment_status' => 'failed', 'status' => 'cancelled']),
            'stripe_paid' => $this->createOrder($user, ['payment_status' => 'paid', 'status' => 'processing']),
            // Cancelled by an admin: still a real order the customer placed
            'bank_cancelled' => $this->createOrder($user, [
                'payment_method' => 'bank_transfer', 'payment_status' => 'pending', 'status' => 'cancelled',
            ]),
        ];
    }

    private const VISIBLE = ['stripe_failed', 'stripe_paid', 'bank_cancelled'];

    private function numbers(array $orders, array $keys): array
    {
        return collect($keys)->map(fn ($key) => $orders[$key]->order_number)->sort()->values()->all();
    }

    public function test_customer_order_history_hides_abandoned_card_checkouts(): void
    {
        $user = User::factory()->create();
        $orders = $this->createMixedOrders($user);

        $this->actingAs($user)->get(route('account.orders.index'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('account/Orders')
                    ->where('orders.data', fn ($data) => collect($data)->pluck('order_number')->sort()->values()->all()
                        === $this->numbers($orders, self::VISIBLE))
            );
    }

    public function test_admin_order_list_hides_abandoned_unless_asked(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $orders = $this->createMixedOrders(User::factory()->create());

        $this->actingAs($admin)->get(route('dashboard.orders.index'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('abandonedCount', 2)
                    ->where('filters.show_abandoned', false)
                    ->where('orders.data', fn ($data) => collect($data)->pluck('order_number')->sort()->values()->all()
                        === $this->numbers($orders, self::VISIBLE))
            );

        $this->actingAs($admin)->get(route('dashboard.orders.index', ['show_abandoned' => 1]))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.show_abandoned', true)
                    ->has('orders.data', 5)
            );
    }

    public function test_admin_dashboard_recent_orders_hide_abandoned(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $orders = $this->createMixedOrders(User::factory()->create());

        $this->actingAs($admin)->get(route('dashboard.index'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('recentOrders', fn ($data) => collect($data)->pluck('order_number')->sort()->values()->all()
                        === $this->numbers($orders, self::VISIBLE))
            );
    }

    public function test_prune_deletes_only_abandoned_checkouts_older_than_90_days(): void
    {
        $user = User::factory()->create();
        $old = $this->createMixedOrders($user);
        Order::whereIn('id', collect($old)->pluck('id'))->update(['created_at' => now()->subDays(91)]);

        $recentAbandoned = $this->createOrder($user, ['payment_status' => 'cancelled', 'status' => 'cancelled']);

        $this->artisan('model:prune', ['--model' => [Order::class]])->assertSuccessful();

        $this->assertModelMissing($old['edit_details']);
        $this->assertModelMissing($old['stripe_expired']);
        $this->assertSame(0, OrderItem::whereIn('order_id', [$old['edit_details']->id, $old['stripe_expired']->id])->count());

        foreach (self::VISIBLE as $key) {
            $this->assertModelExists($old[$key]);
        }
        $this->assertModelExists($recentAbandoned);
    }
}
