<?php

namespace Tests\Feature;

use App\Mail\NewOrderAdminNotification;
use App\Mail\OrderConfirmation;
use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopBranding;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Per-shop branding: shop 1 (http://localhost) keeps its original look, other shops start blank
 * and edit their own name, logo, colour, contact/legal details and content pages.
 */
class BrandingTest extends TestCase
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
    }

    /** Run code as the given shop (a request leaves its own shop current). */
    private function as(Shop $shop, callable $callback): mixed
    {
        return app(CurrentShop::class)->run($shop, $callback);
    }

    private function branding(Shop $shop): array
    {
        return $this->as($shop, fn () => app(ShopBranding::class)->raw());
    }

    private function admin(Shop $shop): User
    {
        return $this->as($shop, fn () => User::factory()->create(['role' => User::ROLE_ADMIN]));
    }

    private function brandingPayload(array $overrides = []): array
    {
        return [
            'name' => 'Shop Two',
            'header_text' => '',
            'header_logo' => false,
            'topbar_text' => 'Free shipping',
            'tagline' => "Line one\nLine two",
            'primary_color' => '#1E3A8A',
            'contact_email' => 'hello@shop2.test',
            'contact_phone' => '+30 210 0000000',
            'contact_address' => '',
            'social' => ['facebook' => '', 'instagram' => 'https://www.instagram.com/shop2/', 'linkedin' => '', 'pinterest' => ''],
            'legal' => ['name' => 'SHOP TWO IKE', 'address' => '1 Ermou Street, Athens', 'vat' => '', 'jurisdiction' => 'Athens'],
            ...$overrides,
        ];
    }

    // --- What visitors see ------------------------------------------------------------------

    public function test_the_original_shop_keeps_its_branding(): void
    {
        $response = $this->get(self::SHOP1 . '/contact-us');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('shop.name', $this->shop1->name)
            ->where('shop.header_text', 'ART Collector')
            ->where('shop.header_logo', false)
            ->where('shop.logo', asset('/images/PInakothiki-Logo-Header.png'))
            ->where('shop.contact.email', 'info@pinakothiki.gr')
            ->where('shop.social.facebook', 'https://www.facebook.com/pinakothiki.FineArtPrints')
            ->where('shop.social.instagram', 'https://www.instagram.com/pinakothiki/')
            ->missing('shop.social.linkedin')
            ->where('shop.primary_color', null)
            ->where('shop.pages.collaborate', true));

        // Its own favicons, no accent colour CSS.
        $response->assertSee('/favicon-32x32.png', false)->assertDontSee('--brand-accent', false);
    }

    public function test_a_new_shop_starts_blank(): void
    {
        $response = $this->get(self::SHOP2 . '/contact-us');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('shop.name', 'Second Shop')
            ->where('shop.header_text', 'Second Shop')
            ->where('shop.logo', null)
            ->where('shop.contact.email', null)
            ->where('shop.social', [])
            ->where('shop.pages.about', true)
            ->where('shop.pages.terms', true)
            ->where('shop.pages.collaborate', false));

        // Nothing of the original shop leaks into the page or its icons.
        $props = json_encode($response->viewData('page')['props']);
        $this->assertStringNotContainsStringIgnoringCase('pinakothiki', $props);
        $this->assertStringNotContainsStringIgnoringCase('artcollector', $props);
        $response->assertSee('<link rel="icon" href="data:,">', false)->assertDontSee('/favicon-32x32.png', false);
    }

    // --- Editing the branding ---------------------------------------------------------------

    public function test_a_shop_admin_edits_their_shops_branding(): void
    {
        Storage::fake('public');
        $admin = $this->admin($this->shop2);

        $this->actingAs($admin)->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload([
            'logo' => UploadedFile::fake()->image('logo.png', 400, 120),
            'header_logo' => true,
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('Shop Two', $this->shop2->fresh()->name);

        $branding = $this->branding($this->shop2);
        $this->assertSame('#1e3a8a', $branding['primary_color']);
        $this->assertSame("Line one\nLine two", $branding['tagline']);
        $this->assertSame('https://www.instagram.com/shop2/', $branding['social']['instagram']);
        $this->assertNull($branding['social']['facebook']);
        $this->assertSame('SHOP TWO IKE', $branding['legal']['name']);
        $this->assertTrue($branding['header_logo']);
        $this->assertStringStartsWith("/storage/branding/{$this->shop2->id}/logo-", $branding['logo']);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $branding['logo']));

        // The other shop is untouched.
        $this->assertSame('info@pinakothiki.gr', $this->branding($this->shop1)['contact_email']);
        $this->assertNotSame('Shop Two', $this->shop1->fresh()->name);

        $response = $this->get(self::SHOP2 . '/contact-us');
        $response->assertInertia(fn (Assert $page) => $page
            ->where('shop.name', 'Shop Two')
            ->where('shop.header_logo', true)
            ->where('shop.primary_color', '#1e3a8a')
            ->where('shop.primary_contrast', '#ffffff')
            ->where('shop.social', ['instagram' => 'https://www.instagram.com/shop2/']));
        $response->assertSee('--brand-accent: #1e3a8a', false);
    }

    public function test_removing_the_logo_deletes_the_upload(): void
    {
        Storage::fake('public');
        $admin = $this->admin($this->shop2);

        $this->actingAs($admin)->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload([
            'logo' => UploadedFile::fake()->image('logo.png'),
        ]))->assertSessionHasNoErrors();
        $logo = str_replace('/storage/', '', $this->branding($this->shop2)['logo']);

        $this->actingAs($admin)->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload([
            'remove_logo' => true,
            'header_logo' => true,
        ]))->assertSessionHasNoErrors();

        $this->assertNull($this->branding($this->shop2)['logo']);
        Storage::disk('public')->assertMissing($logo);
        $this->get(self::SHOP2 . '/contact-us')->assertInertia(fn (Assert $page) => $page
            ->where('shop.logo', null)
            ->where('shop.header_logo', false)); // no logo to show
    }

    public function test_branding_rejects_unsafe_input(): void
    {
        Storage::fake('public');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

        // A real file, so its type is sniffed from the content like a real upload
        // (fake uploads take it from the file name).
        $svgPath = tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($svgPath, $svg);
        $renamedSvg = new UploadedFile($svgPath, 'icon.png', null, null, true);

        $this->actingAs($this->admin($this->shop2))
            ->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload([
                'name' => '',
                'primary_color' => 'red',
                'logo' => UploadedFile::fake()->createWithContent('logo.svg', $svg),
                'favicon' => $renamedSvg,
                'contact_email' => 'not-an-email',
                'social' => ['facebook' => 'javascript:alert(1)', 'instagram' => 'ftp://example.com'],
            ]))
            ->assertSessionHasErrors([
                'name', 'primary_color', 'logo', 'favicon', 'contact_email', 'social.facebook', 'social.instagram',
            ]);

        $this->assertSame('Second Shop', $this->shop2->fresh()->name);
        $this->assertNull($this->branding($this->shop2)['primary_color']);

        @unlink($svgPath);
    }

    public function test_customers_cannot_edit_branding(): void
    {
        $customer = $this->as($this->shop2, fn () => User::factory()->create(['role' => User::ROLE_CUSTOMER]));

        $this->actingAs($customer)->get(self::SHOP2 . '/dashboard/settings/branding')->assertRedirect();
        $this->actingAs($customer)->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload())
            ->assertRedirect();

        $this->assertSame('Second Shop', $this->shop2->fresh()->name);
    }

    // --- Fonts ------------------------------------------------------------------------------

    private const INTER_STYLESHEET = 'href="https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,100..900;1,100..900&amp;display=swap"';

    public function test_shops_without_fonts_of_their_own_keep_inter(): void
    {
        foreach ([self::SHOP1, self::SHOP2] as $host) {
            $response = $this->get($host . '/contact-us');

            $response->assertInertia(fn (Assert $page) => $page
                ->where('shop.fonts.custom', false)
                ->where('shop.fonts.body', "'Inter', sans-serif")
                ->where('shop.fonts.heading', "'Inter', sans-serif"));
            $response->assertSee(self::INTER_STYLESHEET, false)->assertDontSee('--shop-font', false);
        }
    }

    public function test_a_shop_admin_picks_body_and_heading_fonts(): void
    {
        $admin = $this->admin($this->shop2);

        $this->actingAs($admin)->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload([
            'primary_color' => '',
            'font_body' => 'manrope',
            'font_heading' => 'eb-garamond',
        ]))->assertSessionHasNoErrors();

        $branding = $this->branding($this->shop2);
        $this->assertSame('manrope', $branding['font_body']);
        $this->assertSame('eb-garamond', $branding['font_heading']);

        $response = $this->get(self::SHOP2 . '/contact-us');
        $response->assertInertia(fn (Assert $page) => $page
            ->where('shop.fonts.custom', true)
            ->where('shop.fonts.body', "'Manrope', sans-serif")
            ->where('shop.fonts.heading', "'EB Garamond', serif"));

        // One stylesheet with both families, and the variables tailwind.css reads (without a colour).
        $response->assertSee('id="shop-fonts" href="https://fonts.googleapis.com/css2?family=Manrope:wght@300..800&amp;family=EB+Garamond:ital,wght@0,400..800;1,400..800&amp;display=swap"', false)
            ->assertSee("--shop-font-body: 'Manrope', sans-serif;", false)
            ->assertSee("--shop-font-heading: 'EB Garamond', serif;", false)
            ->assertDontSee('--brand-accent', false)
            ->assertDontSee('family=Inter', false);

        // Headings default to the body font.
        $this->actingAs($admin)->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload([
            'font_body' => 'literata',
            'font_heading' => '',
        ]))->assertSessionHasNoErrors();

        $this->get(self::SHOP2 . '/contact-us')->assertInertia(fn (Assert $page) => $page
            ->where('shop.fonts.heading', "'Literata', serif")
            ->where('shop.fonts.stylesheet', 'https://fonts.googleapis.com/css2?family=Literata:ital,wght@0,300..800;1,300..800&display=swap'));

        // The other shop is untouched.
        $this->assertNull($this->branding($this->shop1)['font_body']);
    }

    public function test_fonts_must_come_from_the_list(): void
    {
        $admin = $this->admin($this->shop2);

        foreach ([
            ['font_body' => 'comic-sans'],
            ['font_body' => 'gfs-didot'], // a display font: headings only
            ['font_heading' => "inter;}body{background:url(//evil.test)"],
        ] as $fonts) {
            $this->actingAs($admin)
                ->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload($fonts))
                ->assertSessionHasErrors(array_keys($fonts));
        }

        $this->assertNull($this->branding($this->shop2)['font_body']);
        $this->assertNull($this->branding($this->shop2)['font_heading']);
    }

    public function test_a_font_no_longer_offered_falls_back_to_inter(): void
    {
        $this->as($this->shop2, fn () => app(ShopBranding::class)->save([
            ...ShopBranding::defaults(),
            'font_body' => 'retired-font',
            'font_heading' => 'gfs-didot',
        ]));

        $this->get(self::SHOP2 . '/contact-us')->assertInertia(fn (Assert $page) => $page
            ->where('shop.fonts.body', "'Inter', sans-serif")
            ->where('shop.fonts.heading', "'GFS Didot', serif")
            ->where('shop.fonts.stylesheet', 'https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,100..900;1,100..900&family=GFS+Didot&display=swap'));
    }

    public function test_shops_keep_todays_weights_and_text_size_by_default(): void
    {
        foreach ([self::SHOP1, self::SHOP2] as $host) {
            $response = $this->get($host . '/contact-us');

            $response->assertInertia(fn (Assert $page) => $page
                ->where('shop.fonts.body_weight', 300)
                ->where('shop.fonts.heading_weight', 400)
                ->where('shop.fonts.root_size', '14px'));
            $response->assertDontSee('--body-font-weight:', false)
                ->assertDontSee('--heading-font-weight:', false)
                ->assertDontSee('--root-font-size:', false);
        }
    }

    public function test_a_shop_admin_picks_weights_and_text_size(): void
    {
        $this->actingAs($this->admin($this->shop2))
            ->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload([
                'primary_color' => '',
                'font_body_weight' => '400',
                'font_heading_weight' => '600',
                'text_size' => 'large',
            ]))->assertSessionHasNoErrors();

        $branding = $this->branding($this->shop2);
        $this->assertSame(400, $branding['font_body_weight']);
        $this->assertSame(600, $branding['font_heading_weight']);
        $this->assertSame('large', $branding['text_size']);

        $response = $this->get(self::SHOP2 . '/contact-us');
        $response->assertInertia(fn (Assert $page) => $page
            ->where('shop.fonts.body_weight', 400)
            ->where('shop.fonts.heading_weight', 600)
            ->where('shop.fonts.root_size', '15px')
            ->where('shop.fonts.custom', false)); // still Inter
        $response->assertSee('--body-font-weight: 400;', false)
            ->assertSee('--heading-font-weight: 600;', false)
            ->assertSee('--root-font-size: 15px;', false)
            ->assertDontSee('--shop-font-body', false);

        // The original shop is untouched.
        $this->get(self::SHOP1 . '/contact-us')->assertDontSee('--root-font-size:', false);
    }

    public function test_weights_a_font_lacks_show_its_nearest_weight(): void
    {
        $this->as($this->shop2, fn () => app(ShopBranding::class)->save([
            ...ShopBranding::defaults(),
            'font_body' => 'eb-garamond', // 400-800: no Light
            'font_body_weight' => 300,
            'font_heading' => 'gfs-didot', // Regular only
            'font_heading_weight' => 700,
        ]));

        $response = $this->get(self::SHOP2 . '/contact-us');
        $response->assertInertia(fn (Assert $page) => $page
            ->where('shop.fonts.body_weight', 400)
            ->where('shop.fonts.heading_weight', 400));
        $response->assertSee('--body-font-weight: 400;', false)->assertDontSee('--heading-font-weight:', false);
    }

    public function test_weights_and_text_size_must_come_from_the_list(): void
    {
        $admin = $this->admin($this->shop2);

        foreach ([
            ['font_body_weight' => 700], // bold body text is not offered
            ['font_body_weight' => 350],
            ['font_heading_weight' => 900],
            ['text_size' => 'huge'],
            ['text_size' => '15px;}body{display:none'],
        ] as $values) {
            $this->actingAs($admin)
                ->post(self::SHOP2 . '/dashboard/settings/branding', $this->brandingPayload($values))
                ->assertSessionHasErrors(array_keys($values));
        }

        $branding = $this->branding($this->shop2);
        $this->assertNull($branding['font_body_weight']);
        $this->assertNull($branding['text_size']);
    }

    // --- Content pages ----------------------------------------------------------------------

    public function test_the_original_shop_shows_its_pages_until_it_writes_its_own(): void
    {
        $this->get(self::SHOP1 . '/terms-of-service')
            ->assertInertia(fn (Assert $page) => $page->component('policies/TermsOfService'));
        $this->get(self::SHOP1 . '/collaborate')
            ->assertInertia(fn (Assert $page) => $page->component('Partners'));

        $text = "## Who we are\n\nWe are {legal_name}, VAT {legal_vat}.\n\n<script>alert(1)</script>\n\n"
            . "[click](javascript:alert(1)) <img src=x onerror=alert(1)>";

        $this->actingAs($this->admin($this->shop1))
            ->post(self::SHOP1 . '/dashboard/settings/pages/terms', ['text' => $text])
            ->assertSessionHasNoErrors();

        $this->get(self::SHOP1 . '/terms-of-service')->assertInertia(fn (Assert $page) => $page
            ->component('ContentPage')
            ->where('title', 'Terms of Service')
            ->where('html', function (string $html) {
                $this->assertStringContainsString('<h2>Who we are</h2>', $html);
                $this->assertStringContainsString('We are TSOUTSIKOS NEKTARIOS FILIPPOS, VAT 126657501.', $html);
                $this->assertStringNotContainsString('<script', $html);
                $this->assertStringNotContainsString('javascript:', $html);
                $this->assertStringNotContainsString('onerror', $html);

                return true;
            }));

        // Saving an empty text brings the original page back.
        $this->actingAs($this->admin($this->shop1))
            ->post(self::SHOP1 . '/dashboard/settings/pages/terms', ['text' => ''])
            ->assertSessionHasNoErrors();
        $this->get(self::SHOP1 . '/terms-of-service')
            ->assertInertia(fn (Assert $page) => $page->component('policies/TermsOfService'));
    }

    public function test_other_shops_get_templates_with_their_own_details(): void
    {
        $this->as($this->shop2, fn () => app(ShopBranding::class)->save([
            ...ShopBranding::defaults(),
            'legal' => ['name' => 'SHOP TWO IKE', 'address' => '1 Ermou Street, Athens', 'vat' => null, 'jurisdiction' => 'Athens'],
        ]));

        $this->get(self::SHOP2 . '/terms-of-service')->assertInertia(fn (Assert $page) => $page
            ->component('ContentPage')
            ->where('html', function (string $html) {
                $this->assertStringContainsString('SHOP TWO IKE', $html);
                $this->assertStringContainsString('courts of Athens', $html);
                $this->assertStringContainsString('shop2.test', $html);
                $this->assertStringContainsString('{legal_vat}', $html); // not set: left visible
                $this->assertStringNotContainsStringIgnoringCase('tsoutsikos', $html);

                return true;
            }));

        foreach (['/about-us', '/privacy-policy', '/shipping-policy', '/returns-refunds'] as $url) {
            $this->get(self::SHOP2 . $url)->assertInertia(fn (Assert $page) => $page->component('ContentPage'));
        }

        // No template for Collaborate: hidden until the shop writes one.
        $this->get(self::SHOP2 . '/collaborate')->assertNotFound();

        $this->actingAs($this->admin($this->shop2))
            ->post(self::SHOP2 . '/dashboard/settings/pages/collaborate', ['text' => 'Work with {shop_name}.'])
            ->assertSessionHasNoErrors();

        $this->get(self::SHOP2 . '/collaborate')->assertInertia(fn (Assert $page) => $page
            ->component('ContentPage')
            ->where('html', "<p>Work with Second Shop.</p>\n")
            ->where('shop.pages.collaborate', true));

        // Shop 1's Collaborate page is still its own.
        $this->get(self::SHOP1 . '/collaborate')->assertInertia(fn (Assert $page) => $page->component('Partners'));
    }

    public function test_pages_editor_lists_pages_and_rejects_unknown_ones(): void
    {
        $admin = $this->admin($this->shop2);

        $this->actingAs($admin)->get(self::SHOP2 . '/dashboard/settings/pages')->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/settings/Pages')
            ->has('pages', count(ShopBranding::PAGES))
            ->where('pages.0.key', 'about')
            ->where('pages.0.fallback', 'template')
            ->where('pages.1.key', 'collaborate')
            ->where('pages.1.fallback', 'none')
            ->where('placeholders.{shop_name}', 'Second Shop')
            ->where('placeholders.{legal_vat}', null));

        $this->actingAs($admin)->post(self::SHOP2 . '/dashboard/settings/pages/secret', ['text' => 'x'])->assertNotFound();
        $this->actingAs($admin)
            ->post(self::SHOP2 . '/dashboard/settings/pages/about', ['text' => str_repeat('a', ShopBranding::PAGE_MAX_LENGTH + 1)])
            ->assertSessionHasErrors('text');
    }

    // --- Emails -----------------------------------------------------------------------------

    public function test_emails_carry_the_shops_name_logo_and_contact_email(): void
    {
        $html = $this->as($this->shop1, fn () => (new OrderConfirmation(Order::factory()->create()))->render());
        $this->assertStringContainsString(asset('/images/PInakothiki-Logo-Header.png'), $html);
        $this->assertStringContainsString('info@pinakothiki.gr', $html);

        // Shop 2 without a logo: its name instead; support email falls back to the admin email.
        [$html, $subject] = $this->as($this->shop2, function () {
            app(\App\Services\SettingsService::class)->set('admin_notification_email', 'admin@shop2.test');
            $order = Order::factory()->create();

            return [
                (new OrderConfirmation($order))->render(),
                (new NewOrderAdminNotification($order))->envelope()->subject,
            ];
        });

        $this->assertStringContainsString('Second Shop', $html);
        $this->assertStringContainsString('admin@shop2.test', $html);
        $this->assertStringNotContainsStringIgnoringCase('pinakothiki', $html);
        $this->assertStringEndsWith(' - Second Shop', $subject);

        // With a contact email, that is what customers are told to write to.
        $html = $this->as($this->shop2, function () {
            app(ShopBranding::class)->save([...ShopBranding::defaults(), 'contact_email' => 'hello@shop2.test']);

            return (new OrderConfirmation(Order::factory()->create()))->render();
        });
        $this->assertStringContainsString('hello@shop2.test', $html);
    }
}
