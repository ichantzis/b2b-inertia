<?php

namespace Tests\Feature;

use App\Mail\ShopAdminInvitation;
use App\Models\Order;
use App\Models\Shop;
use App\Models\ShopDomain;
use App\Models\User;
use App\Services\HomepageSections;
use App\Services\SettingsService;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Dashboard > Shops: the platform admin creates retail shops, manages their domains and
 * admins, and takes them offline.
 */
class ShopManagementTest extends TestCase
{
    use RefreshDatabase;

    private const SHOP1 = 'http://localhost';

    private Shop $shop1;

    private array $pricing = [
        'canvas_framed' => [['size' => '40x60', 'price' => 120, 'oil_price' => 140]],
        'canvas_noframe' => [],
        'poster_framed' => [['size' => '30x40', 'price' => 45]],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->shop1 = Shop::findOrFail(Shop::DEFAULT_ID);
        app(SettingsService::class)->set('pricing_config', $this->pricing, 'json');
    }

    // --- Helpers ------------------------------------------------------------------------------

    private function as(Shop $shop, callable $callback): mixed
    {
        return app(CurrentShop::class)->run($shop, $callback);
    }

    private function user(Shop $shop, string $role = User::ROLE_ADMIN, array $attributes = []): User
    {
        return $this->as($shop, fn () => User::factory()->create(['role' => $role, ...$attributes]));
    }

    private function platformAdmin(): User
    {
        return $this->user($this->shop1, User::ROLE_PLATFORM_ADMIN);
    }

    private function createShop(array $data = []): Shop
    {
        $this->actingAs($this->platformAdmin())
            ->post(self::SHOP1 . '/dashboard/shops', [
                'name' => 'New Shop',
                'domain' => 'WWW.NewShop.Test',
                'admin_name' => 'Owner',
                'admin_email' => 'owner@example.com',
                'allow_public_registration' => true,
                'require_login_for_prices' => false,
                ...$data,
            ])
            ->assertSessionHasNoErrors();

        return Shop::where('name', $data['name'] ?? 'New Shop')->firstOrFail();
    }

    private function shop(string $name, string $domain): Shop
    {
        $shop = Shop::create(['name' => $name]);
        $shop->domains()->create(['domain' => $domain, 'is_primary' => true]);

        return $shop;
    }

    // --- Creating a shop ------------------------------------------------------------------------

    public function test_platform_admin_creates_a_shop_with_its_domain_settings_and_admin(): void
    {
        $shop = $this->createShop();

        $this->assertTrue($shop->is_active);
        $this->assertSame(['newshop.test'], $shop->domains()->pluck('domain')->all());
        $this->assertTrue($shop->primaryDomain->is_primary);

        $admin = User::acrossShops()->where('email', 'owner@example.com')->sole();
        $this->assertSame($shop->id, $admin->shop_id);
        $this->assertSame(User::ROLE_ADMIN, $admin->role);

        $this->as($shop, function () {
            $settings = app(SettingsService::class);
            $this->assertSame('owner@example.com', $settings->get('admin_notification_email'));
            $this->assertEquals($this->pricing, $settings->get('pricing_config'));
            $this->assertTrue($settings->get('allow_public_registration'));
            $this->assertFalse($settings->get('require_login_for_prices'));
        });

        // Shop 1's settings are untouched.
        $this->assertNotSame('owner@example.com', app(SettingsService::class)->get('admin_notification_email'));

        Mail::assertSent(ShopAdminInvitation::class, function (ShopAdminInvitation $mail) {
            return $mail->hasTo('owner@example.com')
                && $mail->shopName === 'New Shop'
                && str_starts_with($mail->resetUrl, 'http://newshop.test/reset-password/')
                && $mail->dashboardUrl === 'http://newshop.test/dashboard'
                && $mail->envelope()->subject === "You're the admin of New Shop";
        });
    }

    public function test_the_invited_admin_sets_a_password_and_opens_the_shop_dashboard(): void
    {
        $shop = $this->createShop();

        $invitation = null;
        Mail::assertSent(ShopAdminInvitation::class, function (ShopAdminInvitation $mail) use (&$invitation) {
            $invitation = $mail;

            return true;
        });
        $resetUrl = $invitation->resetUrl;

        // The email itself: the shop's name, the link and the dashboard address.
        $html = $this->as($shop, fn () => $invitation->render());
        $this->assertStringContainsString('New Shop', $html);
        $this->assertStringContainsString(e($resetUrl), $html);
        $this->assertStringContainsString('http://newshop.test/dashboard', $html);

        $token = basename((string) parse_url((string) $resetUrl, PHP_URL_PATH));

        $this->app['auth']->guard('web')->logout(); // the platform admin who created the shop
        $this->get($resetUrl)->assertOk();

        $this->post('http://newshop.test/reset-password', [
            'token' => $token,
            'email' => 'owner@example.com',
            'password' => 'New-Password-123',
            'password_confirmation' => 'New-Password-123',
        ])->assertSessionHasNoErrors();

        $admin = User::acrossShops()->where('email', 'owner@example.com')->sole();
        $this->assertTrue(Hash::check('New-Password-123', $admin->password));

        $this->post('http://newshop.test/login', ['email' => 'owner@example.com', 'password' => 'New-Password-123']);
        $this->assertAuthenticatedAs($admin);
        $this->get('http://newshop.test/dashboard')->assertOk();
    }

    public function test_a_new_shop_sends_emails_under_its_own_name(): void
    {
        $shop = $this->createShop();
        $envName = config('mail.from.name');

        $this->as($shop, fn () => $this->assertSame('New Shop', config('mail.from.name')));

        $shop->update(['mail_from_name' => 'New Shop Team']);
        $this->as($shop->fresh(), fn () => $this->assertSame('New Shop Team', config('mail.from.name')));

        // The platform keeps the .env name.
        $this->as($this->shop1, fn () => $this->assertSame($envName, config('mail.from.name')));
    }

    public function test_a_new_shop_starts_with_a_copy_of_the_platform_homepage(): void
    {
        $homepage = [
            'hero_title' => 'NEW ARRIVALS',
            'hero_image' => '/storage/hero/platform-hero.png',
            'col1_title' => 'JAPANESE DESIGN',
            'col1_image' => '/storage/featured_columns/platform-col1.png',
            'editor_image' => '/storage/editor_pick/platform-editor.png',
        ];
        $settings = app(SettingsService::class);
        foreach ($homepage as $key => $value) {
            $settings->set($key, $value);
        }
        $settings->forget('col2_title'); // not set on the platform: stays unset in the new shop

        $shop = $this->createShop();

        $this->as($shop, function () use ($homepage, $shop) {
            foreach ($homepage as $key => $value) {
                $this->assertSame($value, app(SettingsService::class)->get($key), $key);
            }
            $this->assertDatabaseMissing('settings', ['shop_id' => $shop->id, 'key' => 'col2_title']);
        });

        $this->get('http://newshop.test/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('heroSettings.title', 'NEW ARRIVALS')
                ->where('featuredColumns.col1.image', '/storage/featured_columns/platform-col1.png')
                ->where('editorSettings.image', '/storage/editor_pick/platform-editor.png'));

        // A one-time copy: later platform edits don't reach the shop.
        $this->as($this->shop1, fn () => app(SettingsService::class)->set('hero_title', 'WINTER SALE'));
        $this->as($shop, fn () => $this->assertSame('NEW ARRIVALS', app(SettingsService::class)->get('hero_title')));
    }

    public function test_a_new_shop_gets_the_platform_trust_icons_but_not_its_client_logos(): void
    {
        $icons = [
            ['image' => '/storage/homepage/1/trust-abc.png', 'text' => 'Χειροποίητο'],
            HomepageSections::defaultTrustIcons()[2],
        ];
        app(HomepageSections::class)->saveTrustIcons($icons);

        // The platform's own homepage (client logos and heading seeded by the migration).
        $this->get(self::SHOP1 . '/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('clients.items.0.name', 'Hilton')
                ->where('listsTitle', 'Curated by Art Collectors'));

        $this->createShop();

        $this->get('http://newshop.test/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('trustIcons', $icons)
                ->where('clients', ['title' => 'Clients and Projects', 'items' => []])
                ->where('listsTitle', 'Curated Collections'));
    }

    public function test_domain_must_be_valid_and_not_used_by_any_shop(): void
    {
        $this->shop('Other', 'taken.test');
        $admin = $this->platformAdmin();

        foreach (['https://www.Taken.test/about', 'TAKEN.test', 'localhost', 'not a domain', 'no-dot'] as $domain) {
            $this->actingAs($admin)
                ->post(self::SHOP1 . '/dashboard/shops', [
                    'name' => 'Dup', 'domain' => $domain, 'admin_name' => 'A', 'admin_email' => 'a@example.com',
                ])
                ->assertSessionHasErrors('domain');
        }

        $this->assertDatabaseMissing('shops', ['name' => 'Dup']);
        Mail::assertNothingSent();
    }

    public function test_a_pasted_url_is_stored_as_its_domain(): void
    {
        $shop = $this->createShop(['domain' => 'https://www.Pasted-Shop.test/about']);

        $this->assertSame('pasted-shop.test', $shop->primaryDomain->domain);
    }

    // --- Access ---------------------------------------------------------------------------------

    public function test_only_platform_admins_manage_shops(): void
    {
        $shop2 = $this->shop('Second', 'shop2.test');
        $domain = $shop2->primaryDomain;
        $shopAdmin = $this->user($this->shop1, User::ROLE_ADMIN);
        $foreignPlatformAdmin = $this->user($shop2, User::ROLE_PLATFORM_ADMIN);

        $requests = [
            ['get', '/dashboard/shops'],
            ['get', '/dashboard/shops/create'],
            ['post', '/dashboard/shops'],
            ['get', "/dashboard/shops/{$shop2->id}"],
            ['put', "/dashboard/shops/{$shop2->id}"],
            ['post', "/dashboard/shops/{$shop2->id}/domains"],
            ['patch', "/dashboard/shops/{$shop2->id}/domains/{$domain->id}/primary"],
            ['delete', "/dashboard/shops/{$shop2->id}/domains/{$domain->id}"],
            ['post', "/dashboard/shops/{$shop2->id}/admins"],
            ['post', "/dashboard/shops/{$shop2->id}/admins/{$foreignPlatformAdmin->id}/invite"],
        ];

        foreach ([[self::SHOP1, $shopAdmin], ['http://shop2.test', $foreignPlatformAdmin]] as [$base, $user]) {
            foreach ($requests as [$method, $path]) {
                $this->actingAs($user)->{$method}($base . $path)->assertForbidden();
            }
        }

        $this->assertSame(['shop2.test'], $shop2->domains()->pluck('domain')->all());
        Mail::assertNothingSent();
    }

    // --- Index and edit -------------------------------------------------------------------------

    public function test_index_counts_each_shops_own_rows(): void
    {
        $shop2 = $this->shop('Second', 'shop2.test');
        $this->user($shop2, User::ROLE_ADMIN);
        $customer = $this->user($shop2, User::ROLE_CUSTOMER);
        $this->user($shop2, User::ROLE_CUSTOMER);
        $this->as($shop2, fn () => Order::factory()->count(3)->create(['user_id' => $customer->id]));
        $this->as($this->shop1, fn () => Order::factory()->create());

        $this->actingAs($this->platformAdmin())
            ->get(self::SHOP1 . '/dashboard/shops')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/shops/Index')
                ->has('shops', 2)
                ->where('shops.0.id', Shop::DEFAULT_ID)
                ->where('shops.0.is_platform', true)
                ->where('shops.0.orders_count', 1)
                ->where('shops.1.name', 'Second')
                ->where('shops.1.primary_domain', 'shop2.test')
                ->where('shops.1.url', 'http://shop2.test')
                ->where('shops.1.admins_count', 1)
                ->where('shops.1.customers_count', 2)
                ->where('shops.1.orders_count', 3)
                ->where('shops.1.open_production_count', 0));
    }

    public function test_edit_page_lists_domains_and_admins_of_that_shop(): void
    {
        $shop = $this->createShop();
        $shop->domains()->create(['domain' => 'alias.test']);
        $this->user($shop, User::ROLE_CUSTOMER);

        $this->actingAs($this->platformAdmin())
            ->get(self::SHOP1 . "/dashboard/shops/{$shop->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/shops/Edit')
                ->where('managedShop.name', 'New Shop')
                ->where('managedShop.is_platform', false)
                ->where('managedShop.customers_count', 1)
                ->has('domains', 2)
                ->where('domains.0.domain', 'newshop.test')
                ->where('domains.0.is_primary', true)
                ->has('admins', 1)
                ->where('admins.0.email', 'owner@example.com'));
    }

    // --- Details and deactivation ---------------------------------------------------------------

    public function test_deactivating_a_shop_takes_its_domains_offline(): void
    {
        $shop = $this->createShop();
        $this->get('http://newshop.test/')->assertOk();

        $this->actingAs($this->platformAdmin())
            ->put(self::SHOP1 . "/dashboard/shops/{$shop->id}", [
                'name' => 'Renamed', 'is_active' => false, 'mail_from_address' => 'hello@newshop.test', 'mail_from_name' => null,
            ])
            ->assertSessionHasNoErrors();

        $shop->refresh();
        $this->assertFalse($shop->is_active);
        $this->assertSame('Renamed', $shop->name);
        $this->assertSame('hello@newshop.test', $shop->mail_from_address);
        $this->get('http://newshop.test/')->assertNotFound();

        $shop->update(['is_active' => true]);
        $this->get('http://newshop.test/')->assertOk();
    }

    public function test_the_platform_shop_cannot_be_deactivated(): void
    {
        $this->actingAs($this->platformAdmin())
            ->put(self::SHOP1 . '/dashboard/shops/1', ['name' => $this->shop1->name, 'is_active' => false])
            ->assertSessionHas('error');

        $this->assertTrue($this->shop1->fresh()->is_active);
    }

    // --- Domains --------------------------------------------------------------------------------

    public function test_domains_can_be_added_made_primary_and_removed(): void
    {
        $shop = $this->createShop();
        $old = $shop->primaryDomain;

        // Looked up (and cached as unknown) before it is added: adding it must clear that.
        config(['shops.fallback_id' => null]);
        $this->get('http://second-domain.test/')->assertNotFound();

        $this->actingAs($this->platformAdmin())
            ->post(self::SHOP1 . "/dashboard/shops/{$shop->id}/domains", ['domain' => 'www.Second-Domain.test'])
            ->assertSessionHasNoErrors();

        $new = ShopDomain::where('domain', 'second-domain.test')->sole();
        $this->assertFalse($new->is_primary);
        $this->get('http://second-domain.test/')->assertOk();
        $this->assertSame($shop->id, Shop::currentId());

        $this->patch(self::SHOP1 . "/dashboard/shops/{$shop->id}/domains/{$new->id}/primary")->assertSessionHas('success');
        $this->assertTrue($new->fresh()->is_primary);
        $this->assertFalse($old->fresh()->is_primary);
        $this->assertSame('http://second-domain.test', $shop->fresh()->url());

        // The primary domain cannot be removed; the other one can.
        $this->delete(self::SHOP1 . "/dashboard/shops/{$shop->id}/domains/{$new->id}")->assertSessionHas('error');
        $this->delete(self::SHOP1 . "/dashboard/shops/{$shop->id}/domains/{$old->id}")->assertSessionHas('success');
        $this->assertSame(['second-domain.test'], $shop->domains()->pluck('domain')->all());

        // Make the only (primary) domain non-primary by hand: still the last one, so it stays.
        $new->update(['is_primary' => false]);
        $this->delete(self::SHOP1 . "/dashboard/shops/{$shop->id}/domains/{$new->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('shop_domains', ['id' => $new->id]);
    }

    public function test_a_domain_of_another_shop_is_not_found_under_this_shop(): void
    {
        $shop = $this->createShop();
        $other = $this->shop('Other', 'other.test')->primaryDomain;

        $this->delete(self::SHOP1 . "/dashboard/shops/{$shop->id}/domains/{$other->id}")->assertNotFound();
        $this->patch(self::SHOP1 . "/dashboard/shops/{$shop->id}/domains/{$other->id}/primary")->assertNotFound();
        $this->assertDatabaseHas('shop_domains', ['id' => $other->id, 'shop_id' => $other->shop_id, 'is_primary' => true]);
    }

    // --- Admins ---------------------------------------------------------------------------------

    public function test_inviting_admins_creates_or_promotes_accounts_of_that_shop_only(): void
    {
        $shop = $this->createShop();
        $customer = $this->user($shop, User::ROLE_CUSTOMER, ['email' => 'buyer@example.com']);
        // The same email on the platform shop stays a customer there.
        $platformCustomer = $this->user($this->shop1, User::ROLE_CUSTOMER, ['email' => 'buyer@example.com']);
        Mail::fake(); // forget the owner's invitation

        $this->actingAs($this->platformAdmin());

        $this->post(self::SHOP1 . "/dashboard/shops/{$shop->id}/admins", ['name' => 'Me', 'email' => 'me@example.com'])
            ->assertSessionHas('success');
        $this->post(self::SHOP1 . "/dashboard/shops/{$shop->id}/admins", ['name' => 'Buyer', 'email' => 'buyer@example.com'])
            ->assertSessionHas('success');

        $me = User::acrossShops()->where('email', 'me@example.com')->sole();
        $this->assertSame($shop->id, $me->shop_id);
        $this->assertSame(User::ROLE_ADMIN, $me->role);
        $this->assertSame(User::ROLE_ADMIN, $customer->fresh()->role);
        $this->assertSame(User::ROLE_CUSTOMER, $platformCustomer->fresh()->role);

        Mail::assertSent(ShopAdminInvitation::class, 2);
        Mail::assertSent(ShopAdminInvitation::class, fn ($mail) => $mail->hasTo('buyer@example.com')
            && str_starts_with($mail->resetUrl, 'http://newshop.test/'));

        // Resend: only for admins of this shop.
        $this->post(self::SHOP1 . "/dashboard/shops/{$shop->id}/admins/{$me->id}/invite")->assertSessionHas('success');
        Mail::assertSent(ShopAdminInvitation::class, 3);

        $this->post(self::SHOP1 . "/dashboard/shops/{$shop->id}/admins/{$platformCustomer->id}/invite")->assertNotFound();
    }

    public function test_invite_validates_name_and_email(): void
    {
        $shop = $this->createShop();
        Mail::fake();

        $this->actingAs($this->platformAdmin())
            ->post(self::SHOP1 . "/dashboard/shops/{$shop->id}/admins", ['name' => '', 'email' => 'nope'])
            ->assertSessionHasErrors(['name', 'email']);

        Mail::assertNothingSent();
    }
}
