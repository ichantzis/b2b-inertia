<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shop;
use App\Models\User;
use App\Services\SettingsService;
use App\Tenancy\CurrentShop;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

/**
 * Shop 1 is the original site on http://localhost (APP_URL); shop 2 lives on shop2.test.
 * Nothing of one shop may be visible from the other.
 *
 * Requests use absolute URLs: a relative URI is resolved against the previous request's host.
 */
class ShopIsolationTest extends TestCase
{
    use RefreshDatabase;

    private const SHOP1 = 'http://localhost';

    private const SHOP2 = 'http://shop2.test';

    private Shop $shop2;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->shop2 = Shop::create([
            'name' => 'Second Shop',
            'mail_from_address' => 'hello@shop2.test',
            'mail_from_name' => 'Second Shop Team',
        ]);
        $this->shop2->domains()->create(['domain' => 'shop2.test', 'is_primary' => true]);
    }

    /** Run test setup code as shop 2 (factories, settings), then return to shop 1. */
    private function inShop2(callable $callback): mixed
    {
        return app(CurrentShop::class)->run($this->shop2, $callback);
    }

    /** An order with one item, in whichever shop is current. */
    private function orderWithItem(string $size): Order
    {
        $order = Order::factory()->create();
        $order->items()->create([
            'artwork_id' => '123',
            'artwork_title' => 'Artwork',
            'type' => 'canvas',
            'frame' => 'Black',
            'size' => $size,
            'price' => 100,
            'quantity' => 1,
        ]);

        return $order;
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    // --- Picking the shop ---------------------------------------------------------------

    public function test_shop_is_picked_from_the_domain_ignoring_www(): void
    {
        $this->get('http://WWW.Shop2.test/')->assertOk();

        $this->assertSame($this->shop2->id, Shop::currentId());
        $this->assertSame('Second Shop', config('app.name'));
        $this->assertSame('hello@shop2.test', config('mail.from.address'));
        $this->assertSame('Second Shop Team', config('mail.from.name'));
    }

    public function test_back_on_shop_one_the_env_mail_settings_return(): void
    {
        $baseFrom = config('mail.from.address');

        $this->get(self::SHOP2 . '/')->assertOk();
        $this->get(self::SHOP1 . '/')->assertOk();

        $this->assertSame(Shop::DEFAULT_ID, Shop::currentId());
        $this->assertSame($baseFrom, config('mail.from.address'));
    }

    public function test_unknown_domain_is_not_found_without_a_fallback(): void
    {
        config(['shops.fallback_id' => null]);

        $this->get('http://unknown.test/')->assertNotFound();
    }

    public function test_unknown_domain_is_served_as_the_fallback_shop(): void
    {
        config(['shops.fallback_id' => Shop::DEFAULT_ID]);

        $this->get('http://127.0.0.1/')->assertOk();

        $this->assertSame(Shop::DEFAULT_ID, Shop::currentId());
    }

    public function test_inactive_shop_is_not_found(): void
    {
        $this->shop2->update(['is_active' => false]);

        $this->get(self::SHOP2 . '/')->assertNotFound();
    }

    // --- Users ------------------------------------------------------------------------------

    public function test_the_same_email_can_register_in_each_shop(): void
    {
        User::factory()->create(['email' => 'test@example.com']);
        $this->inShop2(fn () => app(SettingsService::class)->set('allow_public_registration', true, 'boolean'));

        $this->post(self::SHOP2 . '/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        $this->assertAuthenticated();
        $this->assertSame($this->shop2->id, Auth::user()->shop_id);
        $this->assertSame(2, User::acrossShops()->where('email', 'test@example.com')->count());
    }

    public function test_shop_one_credentials_do_not_log_in_on_shop_two(): void
    {
        $user = User::factory()->create();

        $this->post(self::SHOP2 . '/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();

        $this->post(self::SHOP1 . '/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_shop_one_session_does_not_authenticate_on_shop_two(): void
    {
        $user = User::factory()->create();
        $session = [Auth::guard('web')->getName() => $user->id];

        $this->withSession($session)->get(self::SHOP1 . '/account/profile')->assertOk();

        Auth::forgetGuards();

        $this->withSession($session)->get(self::SHOP2 . '/account/profile')->assertRedirectContains('/login');
    }

    // --- Orders -----------------------------------------------------------------------------

    public function test_admin_order_list_and_dashboard_only_show_their_shop(): void
    {
        $order1 = $this->orderWithItem('40x60');
        $admin1 = $this->admin();
        [$order2, $admin2] = $this->inShop2(fn () => [$this->orderWithItem('100x150'), $this->admin()]);

        // Items take the shop of the code that created them (and are hidden from shop 1).
        $this->assertNull($order2->items()->first());
        $this->assertSame($this->shop2->id, OrderItem::acrossShops()->where('order_id', $order2->id)->value('shop_id'));

        $this->actingAs($admin1)->get(self::SHOP1 . '/dashboard/orders')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.data', fn ($orders) => collect($orders)->pluck('order_number')->all() === [$order1->order_number]));

        $this->actingAs($admin1)->get(self::SHOP1 . '/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orderCount', 1)
                ->where('topSizes', fn ($sizes) => collect($sizes)->pluck('size')->all() === ['40x60']));

        $this->actingAs($admin2)->get(self::SHOP2 . '/dashboard/orders')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.data', fn ($orders) => collect($orders)->pluck('order_number')->all() === [$order2->order_number]));
    }

    public function test_an_order_of_another_shop_is_not_found(): void
    {
        $user = User::factory()->create();
        $order2 = $this->inShop2(fn () => Order::factory()->create());

        $this->actingAs($user)->get(self::SHOP1 . '/checkout/complete/' . $order2->order_number)->assertNotFound();
    }

    public function test_order_numbers_are_unique_across_shops(): void
    {
        $order1 = Order::factory()->create();

        $this->expectException(QueryException::class);

        $this->inShop2(fn () => Order::factory()->create(['order_number' => $order1->order_number]));
    }

    public function test_model_prune_deletes_abandoned_orders_of_every_shop(): void
    {
        $abandoned = [
            'payment_method' => 'stripe',
            'payment_status' => 'expired',
            'created_at' => now()->subDays(Order::PRUNE_ABANDONED_AFTER_DAYS + 1),
        ];
        Order::factory()->create($abandoned);
        $this->inShop2(fn () => Order::factory()->create($abandoned));
        $kept = Order::factory()->create();

        // A scheduled command has no current shop.
        app(CurrentShop::class)->set(null);
        $this->artisan('model:prune', ['--model' => [Order::class]])->assertSuccessful();

        $this->assertSame([$kept->id], Order::acrossShops()->pluck('id')->all());
    }

    // --- Settings and coupons ---------------------------------------------------------------

    public function test_settings_are_per_shop(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('admin_notification_email', 'one@example.com');
        $this->assertSame('one@example.com', $settings->get('admin_notification_email')); // now cached

        $this->inShop2(function () use ($settings) {
            $this->assertNull($settings->get('admin_notification_email'));
            $settings->set('admin_notification_email', 'two@example.com');
            $this->assertSame('two@example.com', $settings->get('admin_notification_email'));
        });

        $this->assertSame('one@example.com', $settings->get('admin_notification_email'));
    }

    public function test_coupon_codes_are_per_shop(): void
    {
        Coupon::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $customer1 = User::factory()->create();
        [$customer2, $admin2] = $this->inShop2(fn () => [User::factory()->create(), $this->admin()]);

        $this->actingAs($customer1)->postJson(self::SHOP1 . '/checkout/validate-coupon', ['code' => 'SAVE10'])->assertOk();
        $this->actingAs($customer2)->postJson(self::SHOP2 . '/checkout/validate-coupon', ['code' => 'SAVE10'])->assertStatus(422);

        // Shop 2 may create its own SAVE10.
        $this->actingAs($admin2)->post(self::SHOP2 . '/dashboard/coupons', [
            'code' => 'SAVE10', 'type' => 'fixed', 'value' => 5,
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Coupon::acrossShops()->where('code', 'SAVE10')->count());
    }

    // --- Queued jobs and safety nets --------------------------------------------------------

    public function test_a_queued_job_runs_as_the_shop_that_queued_it(): void
    {
        config(['queue.default' => 'database']);

        // A block, not an arrow fn: dispatch() queues when its PendingDispatch is destroyed,
        // which must happen while shop 2 is current. (A closure nested in an arrow fn also
        // serializes wrongly.)
        $this->inShop2(function () {
            dispatch(static function () {
                cache()->put('job_shop', [Shop::currentId(), config('app.name')]);
            });
        });

        $this->assertSame(Shop::DEFAULT_ID, Shop::currentId());

        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

        $this->assertSame([$this->shop2->id, 'Second Shop'], cache('job_shop'));
    }

    public function test_context_hydration_restores_the_shop(): void
    {
        $payload = $this->inShop2(fn () => Context::dehydrate());

        app()->forgetScopedInstances(); // what the queue worker does before each job
        Context::hydrate($payload);

        $this->assertSame($this->shop2->id, Shop::currentId());
    }

    public function test_creating_a_shop_model_without_a_shop_throws(): void
    {
        app(CurrentShop::class)->set(null);

        $this->expectException(LogicException::class);

        User::factory()->create();
    }

    public function test_querying_shop_models_in_a_web_request_without_a_shop_throws(): void
    {
        app(CurrentShop::class)->set(null);
        $setRunningInConsole = fn (bool $value) => (fn () => $this->isRunningInConsole = $value)->call(app());
        $setRunningInConsole(false);

        try {
            $this->expectException(LogicException::class);
            User::query()->get();
        } finally {
            $setRunningInConsole(true);
        }
    }
}
