<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use App\Services\HomepageSections;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Homepage trust icons, client logos and the curated lists heading, per shop
 * (Settings > Homepage Design). Shop 1 (http://localhost) keeps what it showed before.
 */
class HomepageSectionsTest extends TestCase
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
        Storage::fake('public');

        $this->shop1 = Shop::findOrFail(Shop::DEFAULT_ID);
        $this->shop2 = Shop::create(['name' => 'Second Shop']);
        $this->shop2->domains()->create(['domain' => 'shop2.test', 'is_primary' => true]);
    }

    private function as(Shop $shop, callable $callback): mixed
    {
        return app(CurrentShop::class)->run($shop, $callback);
    }

    private function user(Shop $shop, string $role = User::ROLE_ADMIN): User
    {
        return $this->as($shop, fn () => User::factory()->create(['role' => $role]));
    }

    private function library(int $index): string
    {
        return HomepageSections::iconLibrary()[$index]['image'];
    }

    // --- What visitors see ----------------------------------------------------------------------

    public function test_the_platform_homepage_keeps_its_icons_logos_and_heading(): void
    {
        $this->get(self::SHOP1 . '/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('trustIcons', HomepageSections::defaultTrustIcons())
                ->where('trustIcons.2.text', 'Made in Greece')
                ->where('clients.title', 'Clients and Projects')
                ->where('clients.items', [
                    ['image' => '/images/clients/hilton.png', 'name' => 'Hilton', 'url' => null],
                    ['image' => '/images/clients/the-royal-senses.png', 'name' => 'The Royal Senses', 'url' => null],
                    ['image' => '/images/clients/kakkos-bay.png', 'name' => 'Kakkos Bay', 'url' => null],
                ])
                ->where('listsTitle', 'Curated by Art Collectors'));
    }

    public function test_another_shop_has_the_default_icons_and_no_client_logos(): void
    {
        $this->get(self::SHOP2 . '/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('trustIcons', HomepageSections::defaultTrustIcons())
                ->where('clients.items', [])
                ->where('listsTitle', 'Curated Collections'));
    }

    // --- Trust icons ----------------------------------------------------------------------------

    public function test_admin_saves_trust_icons_with_a_built_in_icon_and_an_upload_in_order(): void
    {
        $this->actingAs($this->user($this->shop1))
            ->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [
                'items' => [
                    ['text' => 'Handmade', 'image' => null, 'upload' => UploadedFile::fake()->image('hand.png', 200, 200)],
                    ['text' => 'Made in Greece', 'image' => $this->library(2), 'upload' => null],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $icons = $this->as($this->shop1, fn () => app(HomepageSections::class)->trustIcons());

        $this->assertCount(2, $icons);
        $this->assertSame('Handmade', $icons[0]['text']);
        $this->assertMatchesRegularExpression('#^/storage/homepage/1/trust-[A-Za-z0-9]{12}\.png$#', $icons[0]['image']);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $icons[0]['image']));
        $this->assertSame(['image' => $this->library(2), 'text' => 'Made in Greece'], $icons[1]);

        $this->get(self::SHOP1 . '/')
            ->assertInertia(fn (Assert $page) => $page->where('trustIcons', $icons));

        // Saving again keeps the uploaded image without a new upload.
        $this->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [
            'items' => [['text' => 'Handmade by us', 'image' => $icons[0]['image']]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            [['image' => $icons[0]['image'], 'text' => 'Handmade by us']],
            $this->as($this->shop1, fn () => app(HomepageSections::class)->trustIcons()),
        );
    }

    public function test_an_icon_needs_an_allowed_image_and_text(): void
    {
        $this->actingAs($this->user($this->shop1))
            ->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [
                'items' => [
                    ['text' => 'OK', 'image' => $this->library(0)],
                    ['text' => 'Tracking pixel', 'image' => 'https://evil.test/x.png'],
                    ['text' => 'No image', 'image' => null],
                ],
            ])
            ->assertSessionHasErrors(['items.1.image', 'items.2.image'])
            ->assertSessionDoesntHaveErrors('items.0.image');

        $this->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [
            'items' => [['text' => '', 'image' => $this->library(0)]],
        ])->assertSessionHasErrors('items.0.text');

        $this->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [
            'items' => array_fill(0, HomepageSections::MAX_TRUST_ICONS + 1, ['text' => 'x', 'image' => $this->library(0)]),
        ])->assertSessionHasErrors('items');

        $this->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [
            'items' => [['text' => 'SVG', 'upload' => UploadedFile::fake()->createWithContent('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')]],
        ])->assertSessionHasErrors('items.0.upload');

        // Nothing was saved.
        $this->assertSame(
            HomepageSections::defaultTrustIcons(),
            $this->as($this->shop1, fn () => app(HomepageSections::class)->trustIcons()),
        );
    }

    public function test_an_image_of_another_shop_is_not_allowed(): void
    {
        $this->as($this->shop2, fn () => app(HomepageSections::class)->saveTrustIcons([
            ['image' => '/storage/homepage/2/trust-own.png', 'text' => 'Shop two'],
        ]));

        $this->actingAs($this->user($this->shop1))
            ->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [
                'items' => [['text' => 'Copied', 'image' => '/storage/homepage/2/trust-own.png']],
            ])
            ->assertSessionHasErrors('items.0.image');
    }

    public function test_saving_no_icons_hides_the_section(): void
    {
        $this->actingAs($this->user($this->shop1))
            ->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [])
            ->assertSessionHasNoErrors();

        $this->get(self::SHOP1 . '/')
            ->assertInertia(fn (Assert $page) => $page->where('trustIcons', []));
    }

    // --- Client logos ---------------------------------------------------------------------------

    public function test_admin_saves_client_logos_title_and_links(): void
    {
        $this->actingAs($this->user($this->shop2))
            ->post(self::SHOP2 . '/dashboard/settings/homepage/clients', [
                'title' => 'Our clients',
                'items' => [
                    ['name' => 'Hotel Ermis', 'url' => 'https://hotel-ermis.test', 'upload' => UploadedFile::fake()->image('ermis.png', 300, 100)],
                    ['name' => 'Cafe Nostos', 'url' => '', 'upload' => UploadedFile::fake()->image('nostos.webp', 300, 100)],
                ],
            ])
            ->assertSessionHasNoErrors();

        $logos = $this->as($this->shop2, fn () => app(HomepageSections::class)->clientLogos());

        $this->assertSame(['Hotel Ermis', 'Cafe Nostos'], array_column($logos, 'name'));
        $this->assertSame(['https://hotel-ermis.test', null], array_column($logos, 'url'));
        $this->assertStringStartsWith('/storage/homepage/' . $this->shop2->id . '/client-', $logos[0]['image']);

        $this->get(self::SHOP2 . '/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('clients.title', 'Our clients')
                ->where('clients.items', $logos));

        // Shop 1 keeps its own logos.
        $this->get(self::SHOP1 . '/')
            ->assertInertia(fn (Assert $page) => $page->where('clients.items.0.name', 'Hilton'));
    }

    public function test_a_client_link_must_be_a_web_address_and_a_logo_cannot_reuse_a_built_in_icon(): void
    {
        $this->actingAs($this->user($this->shop1))
            ->post(self::SHOP1 . '/dashboard/settings/homepage/clients', [
                'title' => 'Clients',
                'items' => [['name' => 'Hilton', 'url' => 'javascript:alert(1)', 'image' => '/images/clients/hilton.png']],
            ])
            ->assertSessionHasErrors('items.0.url');

        $this->post(self::SHOP1 . '/dashboard/settings/homepage/clients', [
            'title' => 'Clients',
            'items' => [
                ['name' => 'Hilton', 'url' => '', 'image' => '/images/clients/hilton.png'],
                ['name' => 'Icon', 'url' => '', 'image' => $this->library(0)],
            ],
        ])
            ->assertSessionHasErrors('items.1.image')
            ->assertSessionDoesntHaveErrors('items.0.image');
    }

    // --- Curated lists heading --------------------------------------------------------------

    public function test_the_lists_heading_can_be_changed_or_hidden(): void
    {
        $admin = $this->user($this->shop1);

        $this->actingAs($admin)->post(self::SHOP1 . '/dashboard/settings', ['lists_title' => 'Our picks'])
            ->assertSessionHasNoErrors();
        $this->get(self::SHOP1 . '/')->assertInertia(fn (Assert $page) => $page->where('listsTitle', 'Our picks'));

        $this->post(self::SHOP1 . '/dashboard/settings', ['lists_title' => ''])->assertSessionHasNoErrors();
        $this->get(self::SHOP1 . '/')->assertInertia(fn (Assert $page) => $page->where('listsTitle', null));
    }

    // --- Access ---------------------------------------------------------------------------------

    public function test_customers_cannot_edit_the_homepage(): void
    {
        $this->actingAs($this->user($this->shop1, User::ROLE_CUSTOMER));

        // AdminMiddleware sends non-admins to the homepage.
        $this->post(self::SHOP1 . '/dashboard/settings/homepage/trust-icons', [])->assertRedirect(route('welcome'));
        $this->post(self::SHOP1 . '/dashboard/settings/homepage/clients', [])->assertRedirect(route('welcome'));

        $this->assertSame(
            HomepageSections::defaultTrustIcons(),
            $this->as($this->shop1, fn () => app(HomepageSections::class)->trustIcons()),
        );
        $this->assertCount(3, $this->as($this->shop1, fn () => app(HomepageSections::class)->clientLogos()));
    }

    public function test_the_editor_receives_the_shops_sections(): void
    {
        $this->actingAs($this->user($this->shop2))
            ->get(self::SHOP2 . '/dashboard/settings/homepage')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/settings/Homepage')
                ->where('sections.trustIcons', HomepageSections::defaultTrustIcons())
                ->where('sections.clientLogos', [])
                ->where('sections.listsTitle', 'Curated Collections')
                ->where('sections.iconLibrary', HomepageSections::iconLibrary())
                ->where('sections.maxTrustIcons', HomepageSections::MAX_TRUST_ICONS));
    }
}
