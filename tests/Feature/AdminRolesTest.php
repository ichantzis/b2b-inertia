<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Services\PictufyService;
use App\Services\StripeService;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * "admin" runs one shop; "platform_admin" (accounts of shop 1 only) also runs the shared
 * catalog and production files.
 */
class AdminRolesTest extends TestCase
{
    use RefreshDatabase;

    private const SHOP2 = 'http://shop2.test';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake(); // creating a user sends WelcomeUser
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function downloadUrl(): string
    {
        $order = Order::factory()->create();
        $item = $order->items()->create([
            'artwork_id' => '123', 'type' => 'canvas', 'frame' => 'Black', 'size' => '40x60', 'price' => 100, 'quantity' => 1,
        ]);

        return route('dashboard.orders.download-artwork', ['order' => $order->id, 'item' => $item->id]);
    }

    private function userPayload(array $overrides = []): array
    {
        return [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'Secret-Pass-123',
            'password_confirmation' => 'Secret-Pass-123',
            'role' => User::ROLE_CUSTOMER,
            'pricing_tier_id' => null,
            'phone' => null, 'address' => null, 'city' => null, 'country' => null, 'postal_code' => null,
            'company_name' => null, 'profession' => null, 'vat_number' => null, 'tax_office' => null,
            ...$overrides,
        ];
    }

    // --- What each role can open ----------------------------------------------------------

    public function test_shop_admin_runs_their_shop(): void
    {
        $admin = $this->user(User::ROLE_ADMIN);

        foreach ([
            '/dashboard', '/dashboard/orders', '/dashboard/users', '/dashboard/coupons', '/dashboard/newsletter',
            '/dashboard/settings/general', '/dashboard/settings/homepage', '/dashboard/settings/pricing', '/dashboard/settings/payments',
            '/dashboard/settings/branding', '/dashboard/settings/pages',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('auth.isAdmin', true)
            ->where('auth.isPlatformAdmin', false));
    }

    public function test_shop_admin_cannot_use_platform_features(): void
    {
        $admin = $this->user(User::ROLE_ADMIN);
        Queue::fake();

        $this->actingAs($admin)->get('/dashboard/settings/lists')->assertForbidden();
        $this->actingAs($admin)->post('/dashboard/settings/lists/reorder', ['ids' => []])->assertForbidden();
        $this->actingAs($admin)->post('/dashboard/settings/run-command', ['command_key' => 'prune_expired'])->assertForbidden();
        $this->actingAs($admin)->get($this->downloadUrl())->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_platform_admin_can_use_platform_features(): void
    {
        $platformAdmin = $this->user(User::ROLE_PLATFORM_ADMIN);
        Queue::fake();
        $this->mock(PictufyService::class)->shouldReceive('getDownloadUrl')->andReturn(null);

        $this->actingAs($platformAdmin)->get('/dashboard/settings/lists')->assertOk();
        $this->actingAs($platformAdmin)->post('/dashboard/settings/run-command', ['command_key' => 'prune_expired'])
            ->assertSessionHas('success');
        $this->actingAs($platformAdmin)->get($this->downloadUrl())->assertRedirect(); // no file from the mock: back with an error

        Queue::assertPushed(QueuedCommand::class);
        $this->actingAs($platformAdmin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('auth.isPlatformAdmin', true));
    }

    public function test_platform_admin_role_in_another_shop_grants_no_platform_powers(): void
    {
        $shop2 = Shop::create(['name' => 'Second Shop']);
        $shop2->domains()->create(['domain' => 'shop2.test', 'is_primary' => true]);
        $user = app(CurrentShop::class)->run($shop2, fn () => $this->user(User::ROLE_PLATFORM_ADMIN));

        $this->assertFalse($user->isPlatformAdmin());
        $this->actingAs($user)->get(self::SHOP2 . '/dashboard')->assertOk();
        $this->actingAs($user)->get(self::SHOP2 . '/dashboard/settings/lists')->assertForbidden();
    }

    public function test_customer_has_no_dashboard(): void
    {
        $this->actingAs($this->user(User::ROLE_CUSTOMER))->get('/dashboard')->assertRedirect(route('welcome'));
    }

    // --- Managing users -------------------------------------------------------------------

    public function test_shop_admin_cannot_create_a_platform_admin(): void
    {
        $admin = $this->user(User::ROLE_ADMIN);

        $this->actingAs($admin)->post('/dashboard/users', $this->userPayload(['role' => User::ROLE_PLATFORM_ADMIN]))
            ->assertSessionHasErrors('role');

        $this->actingAs($admin)->post('/dashboard/users', $this->userPayload(['role' => User::ROLE_ADMIN]))
            ->assertSessionHasNoErrors();
        $this->assertSame(User::ROLE_ADMIN, User::where('email', 'new@example.com')->value('role'));
    }

    public function test_shop_admin_cannot_change_a_platform_admin(): void
    {
        $admin = $this->user(User::ROLE_ADMIN);
        $platformAdmin = $this->user(User::ROLE_PLATFORM_ADMIN);

        $this->actingAs($admin)->get(route('dashboard.users.edit', $platformAdmin))->assertForbidden();
        $this->actingAs($admin)->put(route('dashboard.users.update', $platformAdmin), $this->userPayload([
            'email' => $platformAdmin->email, 'role' => User::ROLE_CUSTOMER,
        ]))->assertForbidden();
        $this->actingAs($admin)->delete(route('dashboard.users.destroy', $platformAdmin))->assertForbidden();

        $this->assertSame(User::ROLE_PLATFORM_ADMIN, $platformAdmin->fresh()->role);
    }

    public function test_platform_admin_can_make_another_platform_admin(): void
    {
        $platformAdmin = $this->user(User::ROLE_PLATFORM_ADMIN);
        $user = $this->user(User::ROLE_ADMIN);

        $this->actingAs($platformAdmin)->put(route('dashboard.users.update', $user), $this->userPayload([
            'email' => $user->email, 'role' => User::ROLE_PLATFORM_ADMIN, 'password' => null, 'password_confirmation' => null,
        ]))->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->isPlatformAdmin());
    }

    public function test_the_last_platform_admin_cannot_step_down(): void
    {
        $platformAdmin = $this->user(User::ROLE_PLATFORM_ADMIN);
        $this->user(User::ROLE_ADMIN); // the shop still has an admin, but not a platform admin

        $this->actingAs($platformAdmin)->put(route('dashboard.users.update', $platformAdmin), $this->userPayload([
            'email' => $platformAdmin->email, 'role' => User::ROLE_ADMIN, 'password' => null, 'password_confirmation' => null,
        ]))->assertSessionHasErrors('role');

        $this->assertSame(User::ROLE_PLATFORM_ADMIN, $platformAdmin->fresh()->role);
    }

    public function test_the_only_admin_of_a_shop_cannot_step_down(): void
    {
        $admin = $this->user(User::ROLE_ADMIN);

        $this->actingAs($admin)->put(route('dashboard.users.update', $admin), $this->userPayload([
            'email' => $admin->email, 'role' => User::ROLE_CUSTOMER, 'password' => null, 'password_confirmation' => null,
        ]))->assertSessionHasErrors('role');

        $this->assertSame(User::ROLE_ADMIN, $admin->fresh()->role);
    }

    public function test_an_admin_can_remove_another_admin(): void
    {
        $platformAdmin = $this->user(User::ROLE_PLATFORM_ADMIN);
        $otherPlatformAdmin = $this->user(User::ROLE_PLATFORM_ADMIN);

        $this->actingAs($platformAdmin)->delete(route('dashboard.users.destroy', $otherPlatformAdmin))
            ->assertSessionHas('success');

        $this->assertNull($otherPlatformAdmin->fresh());
    }

    public function test_a_user_created_in_the_dashboard_gets_the_password_typed(): void
    {
        $this->actingAs($this->user(User::ROLE_ADMIN))->post('/dashboard/users', $this->userPayload())
            ->assertSessionHasNoErrors();

        $password = User::where('email', 'new@example.com')->value('password');
        $this->assertTrue(Hash::check('Secret-Pass-123', $password));
        $this->assertFalse(Hash::check('1', $password));
    }

    // --- Stripe keys ------------------------------------------------------------------------

    public function test_env_stripe_keys_are_only_used_by_the_original_shop(): void
    {
        config(['services.stripe.key' => 'pk_env', 'services.stripe.secret' => 'sk_env']);
        $shop2 = Shop::create(['name' => 'Second Shop']);

        $this->assertSame('pk_env', app(StripeService::class)->publishableKey());
        $this->assertTrue(app(StripeService::class)->usesEnvSecret());

        app(CurrentShop::class)->run($shop2, function () {
            $stripe = app(StripeService::class);
            $this->assertNull($stripe->publishableKey());
            $this->assertNull($stripe->secretKey());
            $this->assertFalse($stripe->usesEnvSecret());
            $this->assertFalse($stripe->isConfigured());
        });
    }
}
