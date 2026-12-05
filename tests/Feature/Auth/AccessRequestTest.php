<?php

namespace Tests\Feature\Auth;

use App\Mail\AccessRequestNotification;
use App\Models\Shop;
use App\Services\SettingsService;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The login page links to registration when the shop allows it, and otherwise offers the
 * request-access form: B2B on the platform (shop 1), a plain account request on retail shops.
 */
class AccessRequestTest extends TestCase
{
    use RefreshDatabase;

    private const SHOP1 = 'http://localhost';

    private const SHOP2 = 'http://shop2.test';

    private Shop $shop2;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->shop2 = Shop::create(['name' => 'Second Shop']);
        $this->shop2->domains()->create(['domain' => 'shop2.test', 'is_primary' => true]);
    }

    private function setting(Shop $shop, string $key, mixed $value, string $type): void
    {
        app(CurrentShop::class)->run($shop, fn () => app(SettingsService::class)->set($key, $value, $type));
    }

    private function request(array $overrides = []): array
    {
        return [
            'name' => 'Maria Papadopoulou',
            'email' => 'maria@example.test',
            'phone' => '2100000000',
            'address' => '1 Ermou Street',
            'city' => 'Athens',
            'postal_code' => '10563',
            'country' => 'GR',
            'message' => '',
            ...$overrides,
        ];
    }

    public function test_the_login_page_links_to_registration_only_when_the_shop_allows_it(): void
    {
        $this->get(self::SHOP1 . '/login')
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Login')
                ->where('canRegister', false)
                ->where('b2b', true));

        $this->setting(Shop::findOrFail(Shop::DEFAULT_ID), 'allow_public_registration', true, 'boolean');

        $this->get(self::SHOP1 . '/login')
            ->assertInertia(fn (Assert $page) => $page->where('canRegister', true));

        // Each shop has its own setting, and retail shops are not B2B.
        $this->get(self::SHOP2 . '/login')
            ->assertInertia(fn (Assert $page) => $page
                ->where('canRegister', false)
                ->where('b2b', false));
    }

    public function test_a_retail_shop_request_needs_no_company_or_vat_and_goes_to_its_admin(): void
    {
        $this->setting($this->shop2, 'admin_notification_email', 'owner@shop2.test', 'string');

        $this->from(self::SHOP2 . '/login')
            ->post(self::SHOP2 . '/request-access', $this->request())
            ->assertSessionHasNoErrors()
            ->assertRedirect(self::SHOP2 . '/login')
            ->assertSessionHas('status');

        Mail::assertSent(AccessRequestNotification::class, function (AccessRequestNotification $mail) {
            return $mail->hasTo('owner@shop2.test')
                && ! $mail->b2b
                && $mail->envelope()->subject === 'New account request: Maria Papadopoulou';
        });

        $mail = Mail::sent(AccessRequestNotification::class)->first();
        $html = app(CurrentShop::class)->run($this->shop2, fn () => $mail->render());

        $this->assertStringContainsString('A visitor has asked for an account on Second Shop.', $html);
        $this->assertStringNotContainsString('B2B', $html);
    }

    public function test_a_platform_request_needs_the_company_and_vat_number(): void
    {
        $this->post(self::SHOP1 . '/request-access', $this->request())
            ->assertSessionHasErrors(['company_name', 'vat_number']);

        Mail::assertNothingSent();

        $this->post(self::SHOP1 . '/request-access', $this->request(['company_name' => 'Hotel Ermis', 'vat_number' => 'EL123456789']))
            ->assertSessionHasNoErrors();

        Mail::assertSent(AccessRequestNotification::class, fn (AccessRequestNotification $mail) => $mail->b2b
            && $mail->envelope()->subject === 'New B2B Access Request: Hotel Ermis');
    }
}
