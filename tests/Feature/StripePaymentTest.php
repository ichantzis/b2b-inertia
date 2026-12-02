<?php

namespace Tests\Feature;

use App\Mail\NewOrderAdminNotification;
use App\Mail\OrderConfirmation;
use App\Mail\OrderRefunded;
use App\Mail\PaymentFailed;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\StripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Stripe\Checkout\Session;
use Stripe\Refund;
use Tests\TestCase;

class StripePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.stripe.key' => 'pk_test_dummy',
            'services.stripe.secret' => 'sk_test_dummy',
            'services.stripe.webhook_secret' => self::WEBHOOK_SECRET,
        ]);

        Mail::fake();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function makeOrder(User $user, array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'user_id' => $user->id,
            'order_number' => 'ORD-TEMP-' . uniqid(),
            'total_amount' => 100,
            'status' => 'pending',
            'billing_first_name' => 'Jane',
            'billing_last_name' => 'Doe',
            'billing_email' => 'jane@example.com',
            'billing_address' => 'Street 1',
            'billing_city' => 'Athens',
            'billing_country' => 'GR',
            'billing_postal_code' => '10431',
            'shipping_first_name' => 'Jane',
            'shipping_last_name' => 'Doe',
            'shipping_address' => 'Street 1',
            'shipping_city' => 'Athens',
            'shipping_country' => 'GR',
            'shipping_postal_code' => '10431',
            'payment_method' => 'stripe',
            'payment_status' => 'pending',
            'stripe_checkout_session_id' => 'cs_test_123',
        ], $overrides));

        $order->update(['order_number' => 'ORD-' . str_pad($order->id, 5, '0', STR_PAD_LEFT)]);

        return $order;
    }

    private function addCartItem(User $user): void
    {
        // Checkout re-prices the cart server-side, so the stored price must match the price list.
        app(SettingsService::class)->set('pricing_config', [
            'poster_framed' => [['size' => '50x70', 'price' => 100]],
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'artwork_id' => 'A1',
            'type' => 'poster',
            'frame' => 'black',
            'size' => '50x70',
            'quantity' => 1,
            'artwork_data' => ['title' => 'Test', 'price' => 100],
        ]);
    }

    /** Stripe calls are mocked; webhookSecret() keeps its real config-based behaviour. */
    private function mockStripe(?callable $extra = null): void
    {
        $mock = Mockery::mock(StripeService::class, [app(SettingsService::class)])->makePartial();
        $mock->shouldReceive('retrievePaymentIntent')->andThrow(new \RuntimeException('offline'));
        if ($extra) {
            $extra($mock);
        }
        $this->app->instance(StripeService::class, $mock);
    }

    private function postWebhook(array $event, ?string $secret = self::WEBHOOK_SECRET)
    {
        $payload = json_encode(array_merge([
            'id' => 'evt_' . uniqid(),
            'object' => 'event',
            'created' => time(),
            'livemode' => false,
        ], $event));

        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }

    private function sessionCompletedEvent(Order $order, string $paymentStatus = 'paid'): array
    {
        return [
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_123',
                'object' => 'checkout.session',
                'payment_status' => $paymentStatus,
                'payment_intent' => 'pi_test_123',
                'livemode' => false,
                'client_reference_id' => (string) $order->id,
                'metadata' => ['order_id' => (string) $order->id],
            ]],
        ];
    }

    // ------------------------------------------------------------------
    // Webhook
    // ------------------------------------------------------------------

    public function test_webhook_rejects_invalid_signature(): void
    {
        $this->mockStripe();

        $this->postWebhook(['type' => 'checkout.session.completed', 'data' => ['object' => []]], 'whsec_wrong')
            ->assertStatus(400);
    }

    public function test_checkout_completed_marks_order_paid_once(): void
    {
        $this->mockStripe();
        $user = User::factory()->create();
        $this->addCartItem($user);
        $coupon = Coupon::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'used_count' => 0, 'is_active' => true]);
        $order = $this->makeOrder($user, ['coupon_code' => 'SAVE10', 'discount_amount' => 10, 'total_amount' => 90]);

        $this->postWebhook($this->sessionCompletedEvent($order))->assertOk();
        // Stripe may deliver the same event twice; the success redirect may also race the webhook.
        $this->postWebhook($this->sessionCompletedEvent($order))->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('processing', $order->status);
        $this->assertSame('pi_test_123', $order->stripe_payment_intent_id);
        $this->assertSame('pi_test_123', $order->transaction_id);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertSame(0, Cart::where('user_id', $user->id)->count());

        Mail::assertSent(OrderConfirmation::class, 1);
        Mail::assertSent(NewOrderAdminNotification::class, 1);
    }

    public function test_unpaid_completed_session_waits_for_async_result(): void
    {
        $this->mockStripe();
        $user = User::factory()->create();
        $order = $this->makeOrder($user);

        $this->postWebhook($this->sessionCompletedEvent($order, 'unpaid'))->assertOk();
        $this->assertSame('pending', $order->fresh()->payment_status);

        $event = $this->sessionCompletedEvent($order, 'unpaid');
        $event['type'] = 'checkout.session.async_payment_failed';
        $this->postWebhook($event)->assertOk();

        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertSame('cancelled', $order->fresh()->status);
        Mail::assertSent(PaymentFailed::class, 1);
        Mail::assertNotSent(OrderConfirmation::class);
    }

    public function test_expired_session_cancels_pending_order_but_not_paid_one(): void
    {
        $this->mockStripe();
        $user = User::factory()->create();
        $pending = $this->makeOrder($user);
        $paid = $this->makeOrder($user, ['payment_status' => 'paid', 'status' => 'processing', 'stripe_checkout_session_id' => 'cs_test_paid']);

        $event = $this->sessionCompletedEvent($pending);
        $event['type'] = 'checkout.session.expired';
        $this->postWebhook($event)->assertOk();

        $event['data']['object']['id'] = 'cs_test_paid';
        $event['data']['object']['metadata']['order_id'] = (string) $paid->id;
        $this->postWebhook($event)->assertOk();

        $this->assertSame('expired', $pending->fresh()->payment_status);
        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertSame('paid', $paid->fresh()->payment_status);
    }

    public function test_charge_refunded_syncs_partial_then_full_refund(): void
    {
        $this->mockStripe();
        $user = User::factory()->create();
        $order = $this->makeOrder($user, [
            'payment_status' => 'paid',
            'status' => 'processing',
            'stripe_payment_intent_id' => 'pi_test_123',
        ]);

        $refundEvent = fn (int $amountRefunded) => [
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id' => 'ch_test_1',
                'object' => 'charge',
                'payment_intent' => 'pi_test_123',
                'amount' => 10000,
                'amount_refunded' => $amountRefunded,
            ]],
        ];

        $this->postWebhook($refundEvent(2500))->assertOk();
        $this->postWebhook($refundEvent(2500))->assertOk(); // duplicate delivery

        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
        $this->assertEquals(25.00, (float) $order->fresh()->refunded_amount);

        $this->postWebhook($refundEvent(10000))->assertOk();
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame('refunded', $order->fresh()->status);

        Mail::assertSent(OrderRefunded::class, 2);
    }

    // ------------------------------------------------------------------
    // Checkout
    // ------------------------------------------------------------------

    public function test_stripe_payment_method_rejected_when_disabled(): void
    {
        $user = User::factory()->create();
        $this->addCartItem($user);

        $this->actingAs($user)->post('/checkout', [
            'billingInfo' => [
                'firstName' => 'Jane', 'lastName' => 'Doe', 'email' => 'jane@example.com', 'country' => 'GR',
                'streetAddress' => 'Street 1', 'city' => 'Athens', 'postalCode' => '10431',
            ],
            'wantsInvoice' => false,
            'shippingIsDifferent' => false,
            'paymentMethod' => 'stripe',
        ])->assertSessionHasErrors('paymentMethod');

        $this->assertSame(0, Order::count());
    }

    public function test_bank_transfer_checkout_still_works(): void
    {
        $user = User::factory()->create();
        $this->addCartItem($user);

        $this->actingAs($user)->post('/checkout', [
            'billingInfo' => [
                'firstName' => 'Jane', 'lastName' => 'Doe', 'email' => 'jane@example.com', 'country' => 'GR',
                'streetAddress' => 'Street 1', 'city' => 'Athens', 'postalCode' => '10431',
            ],
            'wantsInvoice' => false,
            'shippingIsDifferent' => false,
            'paymentMethod' => 'bank_transfer',
        ])->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame('bank_transfer', $order->payment_method);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame(0, Cart::where('user_id', $user->id)->count());
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_stripe_checkout_keeps_cart_and_redirects_to_on_site_payment_page(): void
    {
        app(SettingsService::class)->set('payment_stripe_enabled', true);
        $this->mockStripe(function ($mock) {
            $mock->shouldReceive('createCheckoutSession')->once()->andReturn(
                Session::constructFrom(['id' => 'cs_test_new', 'client_secret' => 'cs_test_new_secret_abc'])
            );
        });

        $user = User::factory()->create();
        $this->addCartItem($user);

        $response = $this->actingAs($user)->post('/checkout', [
            'billingInfo' => [
                'firstName' => 'Jane', 'lastName' => 'Doe', 'email' => 'jane@example.com', 'country' => 'GR',
                'streetAddress' => 'Street 1', 'city' => 'Athens', 'postalCode' => '10431',
            ],
            'wantsInvoice' => false,
            'shippingIsDifferent' => false,
            'paymentMethod' => 'stripe',
        ], ['X-Inertia' => 'true']);

        $order = Order::firstOrFail();
        $response->assertRedirect(route('checkout.pay', $order));

        $this->assertSame('stripe', $order->payment_method);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('cs_test_new', $order->stripe_checkout_session_id);
        $this->assertSame(1, Cart::where('user_id', $user->id)->count(), 'Cart is kept until payment succeeds');
        Mail::assertNothingSent();
    }

    public function test_stripe_is_hidden_without_publishable_key(): void
    {
        config(['services.stripe.key' => null]);
        app(SettingsService::class)->set('payment_stripe_enabled', true);

        $this->assertSame(['bank_transfer'], app(StripeService::class)->enabledPaymentMethods());
    }

    // ------------------------------------------------------------------
    // On-site payment page / return URL / cancel
    // ------------------------------------------------------------------

    private function stripeSession(string $status, string $paymentStatus = 'unpaid', array $extra = []): Session
    {
        return Session::constructFrom(array_merge([
            'id' => 'cs_test_123',
            'object' => 'checkout.session',
            'status' => $status,
            'payment_status' => $paymentStatus,
            'payment_intent' => $paymentStatus === 'paid' ? 'pi_test_123' : null,
            'client_secret' => 'cs_test_123_secret_abc',
            'livemode' => false,
        ], $extra));
    }

    public function test_pay_page_renders_payment_element_props_for_open_session(): void
    {
        $this->mockStripe(fn ($mock) => $mock->shouldReceive('retrieveSession')->with('cs_test_123')->andReturn($this->stripeSession('open')));
        $user = User::factory()->create();
        $order = $this->makeOrder($user);

        $this->actingAs($user)->get(route('checkout.pay', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('CheckoutPayment')
                ->where('stripe.clientSecret', 'cs_test_123_secret_abc')
                ->where('stripe.publishableKey', 'pk_test_dummy')
                ->where('order.order_number', $order->order_number)
                ->where('billingAddress.address.country', 'GR'));
    }

    public function test_pay_page_is_forbidden_for_other_users(): void
    {
        $this->mockStripe();
        $order = $this->makeOrder(User::factory()->create());

        $this->actingAs(User::factory()->create())->get(route('checkout.pay', $order))->assertForbidden();
    }

    public function test_pay_page_with_expired_session_cancels_order(): void
    {
        $this->mockStripe(fn ($mock) => $mock->shouldReceive('retrieveSession')->andReturn($this->stripeSession('expired')));
        $user = User::factory()->create();
        $order = $this->makeOrder($user);

        $this->actingAs($user)->get(route('checkout.pay', $order))
            ->assertRedirect(route('checkout.index'))
            ->assertSessionHas('error');

        $this->assertSame('expired', $order->fresh()->payment_status);
    }

    public function test_pay_page_for_paid_order_goes_to_complete_page(): void
    {
        $this->mockStripe(fn ($mock) => $mock->shouldNotReceive('retrieveSession'));
        $user = User::factory()->create();
        $order = $this->makeOrder($user, ['payment_status' => 'paid', 'status' => 'processing']);

        $this->actingAs($user)->get(route('checkout.pay', $order))
            ->assertRedirect(route('checkout.complete', $order));
    }

    public function test_return_url_marks_completed_session_paid(): void
    {
        $this->mockStripe(fn ($mock) => $mock->shouldReceive('retrieveSession')->andReturn($this->stripeSession('complete', 'paid')));
        $user = User::factory()->create();
        $this->addCartItem($user);
        $order = $this->makeOrder($user);

        $this->actingAs($user)->get(route('checkout.stripe.success', $order) . '?session_id=cs_test_123')
            ->assertRedirect(route('checkout.complete', $order));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pi_test_123', $order->stripe_payment_intent_id);
        $this->assertSame(0, Cart::where('user_id', $user->id)->count());
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_return_url_with_open_session_sends_customer_back_to_payment(): void
    {
        $this->mockStripe(fn ($mock) => $mock->shouldReceive('retrieveSession')->andReturn($this->stripeSession('open')));
        $user = User::factory()->create();
        $order = $this->makeOrder($user);

        $this->actingAs($user)->get(route('checkout.stripe.success', $order) . '?session_id=cs_test_123')
            ->assertRedirect(route('checkout.pay', $order))
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_return_url_ignores_foreign_session_id(): void
    {
        $this->mockStripe(fn ($mock) => $mock->shouldNotReceive('retrieveSession'));
        $user = User::factory()->create();
        $order = $this->makeOrder($user);

        $this->actingAs($user)->get(route('checkout.stripe.success', $order) . '?session_id=cs_test_other')
            ->assertRedirect(route('checkout.complete', $order));

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_edit_details_cancels_pending_payment_and_keeps_cart(): void
    {
        $this->mockStripe(function ($mock) {
            $mock->shouldReceive('retrieveSession')->andReturn($this->stripeSession('open'));
            $mock->shouldReceive('expireSession')->once()->with('cs_test_123');
        });
        $user = User::factory()->create();
        $this->addCartItem($user);
        $order = $this->makeOrder($user);

        $this->actingAs($user)->post(route('checkout.stripe.cancel', $order))
            ->assertRedirect(route('checkout.index'));

        $this->assertSame('cancelled', $order->fresh()->payment_status);
        $this->assertSame(1, Cart::where('user_id', $user->id)->count());
    }

    public function test_edit_details_never_cancels_a_completed_payment(): void
    {
        $this->mockStripe(function ($mock) {
            $mock->shouldReceive('retrieveSession')->andReturn($this->stripeSession('complete', 'paid'));
            $mock->shouldNotReceive('expireSession');
        });
        $user = User::factory()->create();
        $order = $this->makeOrder($user);

        $this->actingAs($user)->post(route('checkout.stripe.cancel', $order))
            ->assertRedirect(route('checkout.complete', $order));

        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    // ------------------------------------------------------------------
    // Admin refunds
    // ------------------------------------------------------------------

    public function test_admin_refund_validates_amount_and_records_refund(): void
    {
        $this->mockStripe(function ($mock) {
            $mock->shouldReceive('refund')->once()->andReturn(
                Refund::constructFrom(['id' => 're_1', 'amount' => 4000])
            );
        });

        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $order = $this->makeOrder($customer, [
            'payment_status' => 'paid',
            'status' => 'processing',
            'stripe_payment_intent_id' => 'pi_test_123',
        ]);

        $this->actingAs($admin)
            ->post(route('dashboard.orders.refund', $order->id), ['amount' => 150])
            ->assertSessionHasErrors('amount');

        $this->actingAs($admin)
            ->post(route('dashboard.orders.refund', $order->id), ['amount' => 40])
            ->assertSessionHasNoErrors();

        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
        $this->assertEquals(40.00, (float) $order->fresh()->refunded_amount);
        Mail::assertSent(OrderRefunded::class, 1);
    }

    // ------------------------------------------------------------------
    // Settings
    // ------------------------------------------------------------------

    public function test_stripe_secrets_are_stored_encrypted_and_never_returned(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('dashboard.settings.payments.update'), [
            'payment_bank_transfer_enabled' => true,
            'payment_stripe_enabled' => true,
            'stripe_mode' => 'test',
            'stripe_test_publishable_key' => 'pk_test_abc',
            'stripe_test_secret_key' => 'sk_test_supersecret1234',
            'stripe_test_webhook_secret' => 'whsec_abc',
        ])->assertSessionHasNoErrors();

        $raw = \App\Models\Setting::where('key', 'stripe_test_secret_key')->value('value');
        $this->assertStringNotContainsString('supersecret', $raw);
        $this->assertSame('sk_test_supersecret1234', app(SettingsService::class)->getEncrypted('stripe_test_secret_key'));

        $this->actingAs($admin)->get(route('dashboard.settings.payments'))
            ->assertOk()
            ->assertDontSee('sk_test_supersecret1234', false);

        $this->actingAs($admin)->post(route('dashboard.settings.payments.update'), [
            'payment_bank_transfer_enabled' => true,
            'payment_stripe_enabled' => false,
            'stripe_mode' => 'test',
            'stripe_test_secret_key' => 'pk_test_wrong_kind',
        ])->assertSessionHasErrors('stripe_test_secret_key');
    }
}
