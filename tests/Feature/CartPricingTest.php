<?php

namespace Tests\Feature;

use App\Models\Artwork;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\PricingTier;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CartPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        app(SettingsService::class)->set('pricing_config', [
            'canvas_framed' => [['size' => '50x70', 'price' => 90, 'oil_price' => 99]],
            'canvas_noframe' => [['size' => '50x70', 'price' => 70]],
            'poster_framed' => [['size' => '50x70', 'price' => 132]],
        ]);

        Artwork::create([
            'pictufy_id' => 1001,
            'title' => 'Vertical Test',
            'artist' => 'Artist',
            'artist_id' => 1,
            'category' => 'Abstract',
            'category_id' => 1,
            'keywords' => '',
            'geometry' => 'vertical',
            'width' => 500,
            'height' => 700,
            'img_thumb' => 'https://example.com/thumb.jpg',
        ]);
    }

    private function addToCart(array $overrides = [])
    {
        return $this->post('/cart', array_merge([
            'artwork_id' => '1001',
            'quantity' => 1,
            'type' => 'canvas',
            'print_type' => 'mono',
            'frame' => 'black',
            'size' => '50x70',
        ], $overrides));
    }

    private function checkoutPayload(): array
    {
        return [
            'billingInfo' => [
                'firstName' => 'Jane', 'lastName' => 'Doe', 'email' => 'jane@example.com', 'country' => 'GR',
                'streetAddress' => 'Street 1', 'city' => 'Athens', 'postalCode' => '10431',
            ],
            'wantsInvoice' => false,
            'shippingIsDifferent' => false,
            'paymentMethod' => 'bank_transfer',
        ];
    }

    public function test_client_supplied_price_is_ignored(): void
    {
        $this->addToCart(['price' => 0.01, 'type' => 'canvas', 'print_type' => 'oil'])->assertSessionHasNoErrors();

        $item = CartItem::firstOrFail();
        $this->assertEquals(99, $item->artwork_data['price']);
        $this->assertEquals(99, $item->artwork_data['base_price']);
        $this->assertSame('Vertical Test', $item->artwork_data['title']);
    }

    public function test_poster_is_priced_from_poster_list_and_forced_to_mono(): void
    {
        $this->addToCart(['type' => 'poster', 'print_type' => 'oil'])->assertSessionHasNoErrors();

        $item = CartItem::firstOrFail();
        $this->assertSame('mono', $item->print_type);
        $this->assertEquals(132, $item->artwork_data['price']);
    }

    public function test_unsold_size_is_rejected(): void
    {
        $this->addToCart(['size' => '100x140'])->assertSessionHasErrors('size');
        $this->addToCart(['frame' => 'rainbow'])->assertSessionHasErrors('frame');

        $this->assertSame(0, CartItem::count());
    }

    public function test_tier_discount_is_applied(): void
    {
        $tier = PricingTier::create(['name' => 'Partners', 'discount_percentage' => 10]);
        $user = User::factory()->create(['pricing_tier_id' => $tier->id]);

        $this->actingAs($user);
        $this->addToCart()->assertSessionHasNoErrors();

        $item = CartItem::firstOrFail();
        $this->assertEquals(90, $item->artwork_data['base_price']);
        $this->assertEquals(81, $item->artwork_data['price']);
        $this->assertEquals(10, $item->artwork_data['discount_percentage']);
    }

    public function test_tampered_cart_is_repriced_before_an_order_is_placed(): void
    {
        $user = User::factory()->create();
        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'artwork_id' => '1001',
            'type' => 'canvas',
            'print_type' => 'mono',
            'frame' => 'black',
            'size' => '50x70',
            'quantity' => 2,
            'artwork_data' => ['title' => 'Vertical Test', 'price' => 0.01, 'base_price' => 0.01, 'discount_percentage' => 0],
        ]);

        // Placing the order with a wrong stored price sends the customer back to review.
        $this->actingAs($user)->post('/checkout', $this->checkoutPayload())
            ->assertRedirect(route('checkout.index'));
        $this->assertSame(0, Order::count());
        $this->assertEquals(90, CartItem::firstOrFail()->artwork_data['price']);

        // Second attempt goes through at the real price.
        $this->actingAs($user)->post('/checkout', $this->checkoutPayload())->assertRedirect();

        $order = Order::with('items')->firstOrFail();
        $this->assertEquals(180, $order->total_amount);
        $this->assertEquals(90, $order->items->first()->price);
    }

    public function test_items_no_longer_sold_are_removed_from_cart(): void
    {
        $user = User::factory()->create();
        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'artwork_id' => '1001',
            'type' => 'canvas',
            'print_type' => 'mono',
            'frame' => 'black',
            'size' => '100x140',
            'quantity' => 1,
            'artwork_data' => ['title' => 'Vertical Test', 'price' => 200],
        ]);

        $this->actingAs($user)->get('/cart')->assertOk();

        $this->assertSame(0, CartItem::count());
    }
}
