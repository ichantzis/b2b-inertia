<?php

namespace Tests\Feature;

use App\Exports\ProductionOrdersExport;
use App\Mail\NewProductionOrder;
use App\Models\Order;
use App\Models\ProductionOrder;
use App\Models\Shop;
use App\Models\User;
use App\Services\PictufyService;
use App\Services\ProductionService;
use App\Services\SettingsService;
use App\Services\WholesalePricing;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Shops send orders to the platform's production queue; the platform makes and ships them
 * and bills retail shops from its wholesale price list.
 */
class ProductionOrderTest extends TestCase
{
    use RefreshDatabase;

    private const SHOP1 = 'http://localhost';

    private const SHOP2 = 'http://shop2.test';

    private Shop $shop1;

    private Shop $shop2;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake(); // creating users sends WelcomeUser

        $this->shop1 = Shop::findOrFail(Shop::DEFAULT_ID);
        $this->shop2 = Shop::create(['name' => 'Second Shop']);
        $this->shop2->domains()->create(['domain' => 'shop2.test', 'is_primary' => true]);

        app(SettingsService::class)->set('admin_notification_email', 'platform@example.com');

        app(WholesalePricing::class)->save([
            'canvas_framed' => [['size' => '40x60', 'price' => 50, 'oil_price' => 60]],
            'canvas_noframe' => [],
            'poster_framed' => [['size' => '30x40', 'price' => 20]],
        ]);
    }

    // --- Helpers ------------------------------------------------------------------------------

    /** Run code as the given shop (a request leaves its own shop current). */
    private function as(Shop $shop, callable $callback): mixed
    {
        return app(CurrentShop::class)->run($shop, $callback);
    }

    private function user(Shop $shop, string $role = User::ROLE_ADMIN): User
    {
        return $this->as($shop, fn () => User::factory()->create(['role' => $role]));
    }

    private function platformAdmin(): User
    {
        return $this->user($this->shop1, User::ROLE_PLATFORM_ADMIN);
    }

    /** An order with a 2× oil canvas 60x40 (wholesale 60) and a poster 30x40 (wholesale 20). */
    private function order(Shop $shop, array $attributes = [], ?array $items = null): Order
    {
        return $this->as($shop, function () use ($attributes, $items) {
            $order = Order::factory()->create($attributes);

            foreach ($items ?? [
                ['artwork_id' => '111', 'artwork_title' => 'Sea', 'type' => 'canvas', 'print_type' => 'oil', 'frame' => 'Black', 'size' => '60x40', 'price' => 150, 'quantity' => 2],
                ['artwork_id' => '222', 'artwork_title' => 'Hill', 'type' => 'poster', 'print_type' => 'mono', 'frame' => 'White', 'size' => '30x40', 'price' => 40, 'quantity' => 1],
            ] as $item) {
                $order->items()->create([...$item, 'artwork_data' => ['title' => $item['artwork_title'], 'img_thumb' => 'https://example.com/t.jpg']]);
            }

            return $order;
        });
    }

    /** Send an order as its shop's admin, without going through HTTP. */
    private function sent(Shop $shop, ?Order $order = null, string $shipTo = ProductionOrder::SHIP_TO_CUSTOMER): ProductionOrder
    {
        $order ??= $this->order($shop);

        return $this->as($shop, fn () => app(ProductionService::class)->send($order, $this->user($shop), $shipTo));
    }

    private function production(int $orderId): ?ProductionOrder
    {
        return ProductionOrder::acrossShops()->where('order_id', $orderId)->first();
    }

    // --- Sending ------------------------------------------------------------------------------

    public function test_retail_shop_sends_an_order_priced_from_the_wholesale_list(): void
    {
        $order = $this->order($this->shop2);
        $admin = $this->user($this->shop2);

        $this->actingAs($admin)
            ->post(self::SHOP2 . "/dashboard/orders/{$order->id}/production", ['ship_to' => 'customer', 'notes' => 'Gift wrap'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $production = $this->production($order->id);
        $this->assertSame($this->shop2->id, $production->shop_id);
        $this->assertSame(ProductionOrder::STATUS_QUEUED, $production->status);
        $this->assertSame('140.00', $production->wholesale_total); // 2 × 60 (oil) + 20
        $this->assertSame([60, 20], array_map(fn ($i) => (int) $i['wholesale_price'], $production->items));
        $this->assertSame('Sea', $production->items[0]['title']);
        $this->assertSame($order->shipping_address, $production->shipping_address['address']);
        $this->assertSame('Gift wrap', $production->shop_notes);
        $this->assertSame($admin->id, $production->sent_by);
        $this->assertSame('processing', Order::acrossShops()->find($order->id)->status);

        Mail::assertSent(NewProductionOrder::class, function (NewProductionOrder $mail) use ($production) {
            return $mail->hasTo('platform@example.com')
                && $mail->shopName === 'Second Shop'
                && $mail->url === self::SHOP1 . "/dashboard/production/{$production->id}";
        });
    }

    public function test_original_shop_orders_have_no_wholesale_cost_and_no_email(): void
    {
        $order = $this->order($this->shop1);

        $this->actingAs($this->user($this->shop1))
            ->post(self::SHOP1 . "/dashboard/orders/{$order->id}/production", ['ship_to' => 'customer'])
            ->assertSessionHasNoErrors();

        $production = $this->production($order->id);
        $this->assertNull($production->wholesale_total);
        $this->assertFalse($production->wholesaleMissing());
        $this->assertNull($production->items[0]['wholesale_price']);
        Mail::assertNotSent(NewProductionOrder::class);
    }

    public function test_unpaid_card_orders_cancelled_orders_and_sent_orders_cannot_be_sent(): void
    {
        $admin = $this->user($this->shop2);

        $unpaid = $this->order($this->shop2, ['payment_method' => 'stripe', 'payment_status' => 'pending']);
        $cancelled = $this->order($this->shop2, ['status' => 'cancelled']);
        $paid = $this->order($this->shop2, ['payment_method' => 'stripe', 'payment_status' => 'paid']);

        foreach ([$unpaid, $cancelled] as $order) {
            $this->actingAs($admin)
                ->post(self::SHOP2 . "/dashboard/orders/{$order->id}/production", ['ship_to' => 'customer'])
                ->assertSessionHasErrors('production');
            $this->assertNull($this->production($order->id));
        }

        $this->actingAs($admin)->post(self::SHOP2 . "/dashboard/orders/{$paid->id}/production", ['ship_to' => 'customer'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(self::SHOP2 . "/dashboard/orders/{$paid->id}/production", ['ship_to' => 'customer'])
            ->assertSessionHasErrors('production');
        $this->assertSame(1, ProductionOrder::acrossShops()->where('order_id', $paid->id)->count());
    }

    public function test_a_shop_cannot_send_another_shops_order(): void
    {
        $order = $this->order($this->shop1);

        $this->actingAs($this->user($this->shop2))
            ->post(self::SHOP2 . "/dashboard/orders/{$order->id}/production", ['ship_to' => 'customer'])
            ->assertNotFound();
        $this->assertNull($this->production($order->id));
    }

    public function test_shipping_to_the_shop_needs_the_shops_address(): void
    {
        $admin = $this->user($this->shop2);
        $order = $this->order($this->shop2);

        $this->actingAs($admin)
            ->post(self::SHOP2 . "/dashboard/orders/{$order->id}/production", ['ship_to' => 'shop'])
            ->assertSessionHasErrors('ship_to');

        // Shipping to the shop by default needs a full address.
        $this->actingAs($admin)
            ->post(self::SHOP2 . '/dashboard/settings/production', ['default_ship_to' => 'shop', 'ship_address' => ['name' => 'Shop Two']])
            ->assertSessionHasErrors(['ship_address.address', 'ship_address.city', 'ship_address.postal_code', 'ship_address.country']);

        $address = ['name' => 'Shop Two', 'company' => 'Shop Two IKE', 'address' => '1 Ermou', 'city' => 'Athens', 'postal_code' => '10563', 'country' => 'GR', 'phone' => '210'];
        $this->actingAs($admin)
            ->post(self::SHOP2 . '/dashboard/settings/production', ['default_ship_to' => 'shop', 'ship_address' => $address])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(self::SHOP2 . "/dashboard/orders/{$order->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('productionPreview.ship_to_options', ['customer', 'shop'])
                ->where('productionPreview.default_ship_to', 'shop'));

        $this->actingAs($admin)
            ->post(self::SHOP2 . "/dashboard/orders/{$order->id}/production", ['ship_to' => 'shop'])
            ->assertSessionHasNoErrors();

        $production = $this->production($order->id);
        $this->assertSame(ProductionOrder::SHIP_TO_SHOP, $production->ship_to);
        $this->assertSame('Shop Two IKE', $production->shipping_address['company']);
        $this->assertSame('1 Ermou', $production->shipping_address['address']);
    }

    public function test_the_original_shop_has_no_production_settings(): void
    {
        $admin = $this->user($this->shop1);

        $this->actingAs($admin)
            ->post(self::SHOP1 . '/dashboard/settings/production', ['default_ship_to' => 'customer'])
            ->assertNotFound();

        $this->actingAs($admin)->get(self::SHOP1 . '/dashboard/settings/general')
            ->assertInertia(fn (Assert $page) => $page->where('production', null));
        $this->actingAs($this->user($this->shop2))->get(self::SHOP2 . '/dashboard/settings/general')
            ->assertInertia(fn (Assert $page) => $page->where('production.default_ship_to', 'customer'));
    }

    public function test_items_missing_from_the_wholesale_list_are_priced_after_a_recalculation(): void
    {
        $order = $this->order($this->shop2, [], [
            ['artwork_id' => '333', 'artwork_title' => 'Big', 'type' => 'canvas', 'print_type' => 'mono', 'frame' => 'noframe', 'size' => '100x70', 'price' => 300, 'quantity' => 1],
            ['artwork_id' => '444', 'artwork_title' => 'Small', 'type' => 'poster', 'print_type' => 'mono', 'frame' => 'Black', 'size' => '40x30', 'price' => 40, 'quantity' => 3],
        ]);

        $production = $this->sent($this->shop2, $order);
        $this->assertNull($production->wholesale_total);
        $this->assertTrue($production->wholesaleMissing());
        $this->assertSame(20, (int) $production->items[1]['wholesale_price']);

        $platform = $this->platformAdmin();
        $this->actingAs($platform)->post(self::SHOP1 . '/dashboard/settings/wholesale', ['wholesale_config' => [
            'canvas_framed' => [['size' => '40x60', 'price' => 50, 'oil_price' => 60]],
            'canvas_noframe' => [['size' => '70x100', 'price' => 90, 'oil_price' => null]],
            'poster_framed' => [['size' => '30x40', 'price' => 20]],
        ]])->assertSessionHasNoErrors();

        $this->actingAs($platform)->post(self::SHOP1 . "/dashboard/production/{$production->id}/recalculate")
            ->assertSessionHas('success');

        $production->refresh();
        $this->assertSame('150.00', $production->wholesale_total); // 90 + 3 × 20
        $this->assertFalse($production->wholesaleMissing());
    }

    public function test_a_queued_order_can_be_withdrawn_but_not_once_production_started(): void
    {
        $admin = $this->user($this->shop2);
        $order = $this->order($this->shop2);
        $production = $this->sent($this->shop2, $order);

        $this->actingAs($admin)->delete(self::SHOP2 . "/dashboard/orders/{$order->id}/production")
            ->assertSessionHasNoErrors();
        $this->assertNull($this->production($order->id));

        $production = $this->sent($this->shop2, $order);
        $this->actingAs($this->platformAdmin())
            ->put(self::SHOP1 . "/dashboard/production/{$production->id}", ['status' => 'in_production'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($production->fresh()->started_at);

        $this->actingAs($admin)->delete(self::SHOP2 . "/dashboard/orders/{$order->id}/production")
            ->assertSessionHasErrors('production');
        $this->assertNotNull($this->production($order->id));
    }

    // --- The platform's queue -----------------------------------------------------------------

    public function test_the_platform_sees_every_shops_orders_and_filters_them(): void
    {
        $retail = $this->sent($this->shop2);
        $own = $this->sent($this->shop1);
        $platform = $this->platformAdmin();

        $this->actingAs($platform)->get(self::SHOP1 . '/dashboard/production')
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/production/Index')
                ->has('orders.data', 2)
                ->where('orders.data.0.id', $retail->id) // open orders: oldest first
                ->where('summary.orders', 2)
                ->where('summary.wholesale_total', 140) // the original shop's own order has no cost
                ->has('shops', 2));

        $this->actingAs($platform)->get(self::SHOP1 . '/dashboard/production?shop_id=' . $this->shop1->id)
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $own->id));

        $this->actingAs($platform)->get(self::SHOP1 . '/dashboard/production?status=shipped')
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 0));

        $orderNumber = Order::acrossShops()->find($retail->order_id)->order_number;
        $this->actingAs($platform)->get(self::SHOP1 . '/dashboard/production?status=all&search=' . $orderNumber)
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders.data', 1)
                ->where('orders.data.0.order_number', $orderNumber));

        $this->actingAs($platform)->get(self::SHOP1 . "/dashboard/production/{$retail->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/production/Show')
                ->where('production.shop', 'Second Shop')
                ->where('production.items.0.line_total', 120)
                ->where('order.order_number', $orderNumber)
                ->where('order.url', null)); // a retail shop's order does not open here
    }

    public function test_only_platform_admins_open_the_queue_and_the_wholesale_list(): void
    {
        $production = $this->sent($this->shop2);

        $urls = fn (string $base) => [
            ['get', "{$base}/dashboard/production"],
            ['get', "{$base}/dashboard/production/export"],
            ['get', "{$base}/dashboard/production/{$production->id}"],
            ['put', "{$base}/dashboard/production/{$production->id}"],
            ['post', "{$base}/dashboard/production/{$production->id}/recalculate"],
            ['get', "{$base}/dashboard/production/{$production->id}/items/0/download"],
            ['get', "{$base}/dashboard/settings/wholesale"],
            ['post', "{$base}/dashboard/settings/wholesale"],
        ];

        foreach ([
            [$this->user($this->shop1), self::SHOP1],
            [$this->user($this->shop2), self::SHOP2],
            // The platform role grants nothing outside the original shop.
            [$this->user($this->shop2, User::ROLE_PLATFORM_ADMIN), self::SHOP2],
        ] as [$user, $base]) {
            foreach ($urls($base) as [$method, $url]) {
                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }

        $this->actingAs($this->platformAdmin())->get(self::SHOP1 . '/dashboard/settings/wholesale')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/settings/Wholesale')
                ->where('wholesaleConfig.poster_framed.0.size', '30x40'));
    }

    public function test_shipping_to_the_customer_marks_the_shops_order_shipped(): void
    {
        $platform = $this->platformAdmin();
        $toCustomer = $this->sent($this->shop2);

        $this->actingAs($platform)->put(self::SHOP1 . "/dashboard/production/{$toCustomer->id}", [
            'status' => 'shipped', 'carrier' => 'ACS', 'tracking_number' => 'TRK123', 'platform_notes' => 'Two boxes',
        ])->assertSessionHasNoErrors();

        $toCustomer->refresh();
        $this->assertNotNull($toCustomer->shipped_at);
        $this->assertSame('TRK123', $toCustomer->tracking_number);
        $this->assertSame('shipped', Order::acrossShops()->find($toCustomer->order_id)->status);

        // The shop sees it on its order page.
        $this->actingAs($this->user($this->shop2))->get(self::SHOP2 . "/dashboard/orders/{$toCustomer->order_id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('production.status', 'shipped')
                ->where('production.carrier', 'ACS')
                ->where('production.tracking_number', 'TRK123')
                ->where('production.can_withdraw', false)
                ->where('productionPreview', null)
                ->missing('production.platform_notes'));

        // A shipped order cannot be cancelled.
        $this->actingAs($platform)->put(self::SHOP1 . "/dashboard/production/{$toCustomer->id}", ['status' => 'cancelled'])
            ->assertSessionHasErrors('status');

        // Shipped to the shop: the shop ships it on, so its order is left as it is.
        $this->as($this->shop2, fn () => app(ProductionService::class)->saveShopSettings('shop', [
            'name' => 'Shop Two', 'address' => '1 Ermou', 'city' => 'Athens', 'postal_code' => '10563', 'country' => 'GR',
        ]));
        $toShop = $this->sent($this->shop2, null, ProductionOrder::SHIP_TO_SHOP);

        $this->actingAs($platform)->put(self::SHOP1 . "/dashboard/production/{$toShop->id}", ['status' => 'shipped'])
            ->assertSessionHasNoErrors();
        $this->assertSame('processing', Order::acrossShops()->find($toShop->order_id)->status);
    }

    public function test_the_platform_downloads_a_retail_shops_high_res_file(): void
    {
        $production = $this->sent($this->shop2);
        $file = tempnam(sys_get_temp_dir(), 'art');
        file_put_contents($file, 'high-res bytes');

        $this->mock(PictufyService::class)->shouldReceive('getDownloadUrl')->with('222')
            ->andReturn(['url' => $file, 'filename' => 'hill.jpg']);

        $response = $this->actingAs($this->platformAdmin())
            ->get(self::SHOP1 . "/dashboard/production/{$production->id}/items/1/download");

        $response->assertDownload('hill.jpg');
        $this->assertSame('high-res bytes', $response->streamedContent());
        unlink($file);

        $this->actingAs($this->platformAdmin())
            ->get(self::SHOP1 . "/dashboard/production/{$production->id}/items/5/download")
            ->assertNotFound();
    }

    public function test_the_queue_exports_one_row_per_item_with_totals(): void
    {
        $this->sent($this->shop2);
        $this->sent($this->shop1);

        Excel::fake();

        $this->actingAs($this->platformAdmin())
            ->get(self::SHOP1 . '/dashboard/production/export?format=csv&shop_id=' . $this->shop2->id)
            ->assertOk();

        Excel::assertDownloaded('production-orders-' . now()->format('Y-m-d') . '.csv', function (ProductionOrdersExport $export) {
            $rows = $export->array();
            $totals = end($rows);

            return count($rows) === 4 // two items, a blank row, the totals
                && $rows[0][1] === 'Second Shop'
                && $rows[0][12] == 60.0 && $rows[0][13] == 120.0
                && $totals[0] === 'Totals' && $totals[11] === 3 && $totals[13] == 140.0;
        });
    }

    // --- The shop's pages ---------------------------------------------------------------------

    public function test_the_shops_pages_show_production_and_wholesale_costs(): void
    {
        $admin = $this->user($this->shop2);
        $order = $this->order($this->shop2);

        $this->actingAs($admin)->get(self::SHOP2 . "/dashboard/orders/{$order->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('production', null)
                ->where('productionPreview.can_send', true)
                ->where('productionPreview.wholesale', true)
                ->where('productionPreview.wholesale_total', 140)
                ->where('productionPreview.ship_to_options', ['customer']));

        $this->sent($this->shop2, $order);

        $this->actingAs($admin)->get(self::SHOP2 . '/dashboard/orders')
            ->assertInertia(fn (Assert $page) => $page->where('orders.data.0.production_status', 'queued'));

        // Retail shops see what they pay; the original shop has no wholesale cost.
        $this->actingAs($admin)->get(self::SHOP2 . '/dashboard/settings/pricing')
            ->assertInertia(fn (Assert $page) => $page->where('wholesaleConfig.canvas_framed.0.price', 50));
        $this->actingAs($this->user($this->shop1))->get(self::SHOP1 . '/dashboard/settings/pricing')
            ->assertInertia(fn (Assert $page) => $page->where('wholesaleConfig', null));
    }
}
