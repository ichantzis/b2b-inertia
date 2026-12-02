<?php

namespace Tests\Feature;

use App\Exports\NewsletterSubscribersExport;
use App\Http\Controllers\NewsletterController;
use App\Mail\NewsletterConfirmation;
use App\Mail\NewsletterSubscribedAdminNotification;
use App\Mail\NewsletterWelcome;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class NewsletterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        // Pages live in resources/js/pages (lowercase); the package default is js/Pages.
        config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    }

    private function subscriber(array $overrides = []): NewsletterSubscriber
    {
        return NewsletterSubscriber::create(array_merge([
            'email' => 'reader@example.com',
            'status' => NewsletterSubscriber::STATUS_PENDING,
            'source' => NewsletterSubscriber::SOURCE_FOOTER,
            'confirmation_sent_at' => now(),
        ], $overrides));
    }

    // ------------------------------------------------------------------
    // Footer sign-up
    // ------------------------------------------------------------------

    public function test_footer_signup_creates_pending_subscriber_and_sends_confirmation(): void
    {
        $this->from('/')->post(route('newsletter.subscribe'), ['email' => '  Reader@Example.com '])
            ->assertRedirect('/')
            ->assertSessionHas('success', NewsletterController::MSG_CONFIRMATION_SENT);

        $subscriber = NewsletterSubscriber::firstOrFail();
        $this->assertSame('reader@example.com', $subscriber->email);
        $this->assertTrue($subscriber->isPending());
        $this->assertSame('footer', $subscriber->source);
        $this->assertNotNull($subscriber->ip_address);

        Mail::assertSent(NewsletterConfirmation::class, fn ($mail) => $mail->hasTo('reader@example.com'));
    }

    public function test_invalid_email_is_rejected(): void
    {
        $this->post(route('newsletter.subscribe'), ['email' => 'not-an-email'])
            ->assertSessionHasErrors('email');

        $this->assertSame(0, NewsletterSubscriber::count());
    }

    public function test_honeypot_submission_is_silently_ignored(): void
    {
        $this->post(route('newsletter.subscribe'), ['email' => 'bot@example.com', 'website' => 'http://spam'])
            ->assertSessionHas('success');

        $this->assertSame(0, NewsletterSubscriber::count());
        Mail::assertNothingSent();
    }

    public function test_already_subscribed_email_gets_no_new_mail(): void
    {
        $this->subscriber(['status' => NewsletterSubscriber::STATUS_SUBSCRIBED, 'confirmed_at' => now()]);

        $this->post(route('newsletter.subscribe'), ['email' => 'reader@example.com'])
            ->assertSessionHas('success', NewsletterController::MSG_ALREADY_SUBSCRIBED);

        Mail::assertNothingSent();
    }

    public function test_confirmation_is_not_resent_within_cooldown_but_is_after_it(): void
    {
        $this->subscriber(['confirmation_sent_at' => now()->subMinutes(2)]);

        $this->post(route('newsletter.subscribe'), ['email' => 'reader@example.com']);
        Mail::assertNothingSent();

        $this->travel(15)->minutes();

        $this->post(route('newsletter.subscribe'), ['email' => 'reader@example.com']);
        Mail::assertSent(NewsletterConfirmation::class, 1);
    }

    public function test_unsubscribed_email_can_subscribe_again(): void
    {
        $this->subscriber(['status' => NewsletterSubscriber::STATUS_UNSUBSCRIBED, 'unsubscribed_at' => now()]);

        $this->post(route('newsletter.subscribe'), ['email' => 'reader@example.com']);

        $this->assertTrue(NewsletterSubscriber::firstOrFail()->isPending());
        Mail::assertSent(NewsletterConfirmation::class, 1);
    }

    public function test_signup_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('newsletter.subscribe'), ['email' => "r{$i}@example.com"]);
        }

        $this->from('/')->post(route('newsletter.subscribe'), ['email' => 'r6@example.com'])
            ->assertRedirect('/')
            ->assertSessionHas('error');

        $this->assertSame(5, NewsletterSubscriber::count());
    }

    // ------------------------------------------------------------------
    // Confirm / unsubscribe links
    // ------------------------------------------------------------------

    public function test_signed_link_confirms_subscription_and_notifies(): void
    {
        $subscriber = $this->subscriber();

        $this->get($subscriber->confirmUrl())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('newsletter/Status')->where('state', 'confirmed'));

        $subscriber->refresh();
        $this->assertTrue($subscriber->isSubscribed());
        $this->assertNotNull($subscriber->confirmed_at);

        Mail::assertSent(NewsletterWelcome::class, fn ($mail) => $mail->hasTo('reader@example.com'));
        Mail::assertSent(NewsletterSubscribedAdminNotification::class, 1);
    }

    public function test_tampered_or_expired_link_does_not_confirm(): void
    {
        $subscriber = $this->subscriber();

        $this->get($subscriber->confirmUrl() . 'x')
            ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));

        $expired = URL::temporarySignedRoute('newsletter.confirm', now()->subMinute(), ['subscriber' => $subscriber->id]);
        $this->get($expired)
            ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));

        $this->assertTrue($subscriber->fresh()->isPending());
        Mail::assertNothingSent();
    }

    public function test_old_confirm_link_does_not_resubscribe_an_unsubscribed_address(): void
    {
        $subscriber = $this->subscriber(['status' => NewsletterSubscriber::STATUS_UNSUBSCRIBED]);

        $this->get($subscriber->confirmUrl())
            ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));

        $this->assertTrue($subscriber->fresh()->isUnsubscribed());
    }

    public function test_unsubscribe_link_shows_prompt_and_post_unsubscribes(): void
    {
        $subscriber = $this->subscriber(['status' => NewsletterSubscriber::STATUS_SUBSCRIBED]);

        $this->get($subscriber->unsubscribeUrl())
            ->assertInertia(fn (Assert $page) => $page
                ->where('state', 'unsubscribe_prompt')
                ->has('unsubscribeAction'));

        // Viewing the page alone must not unsubscribe (mail scanners prefetch links).
        $this->assertTrue($subscriber->fresh()->isSubscribed());

        $action = URL::signedRoute('newsletter.unsubscribe.store', ['subscriber' => $subscriber->id]);
        $this->post($action)->assertRedirect($subscriber->unsubscribeUrl());

        $this->assertTrue($subscriber->fresh()->isUnsubscribed());

        // Unsigned POST is refused.
        $other = $this->subscriber(['email' => 'other@example.com', 'status' => NewsletterSubscriber::STATUS_SUBSCRIBED]);
        $this->post(route('newsletter.unsubscribe.store', $other))
            ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
        $this->assertTrue($other->fresh()->isSubscribed());
    }

    // ------------------------------------------------------------------
    // Registration & checkout opt-in
    // ------------------------------------------------------------------

    public function test_registration_checkbox_creates_linked_pending_subscriber(): void
    {
        app(SettingsService::class)->set('allow_public_registration', true, 'boolean');

        $this->post(route('register'), [
            'name' => 'New Customer',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'newsletter' => true,
        ])->assertRedirect(route('welcome', absolute: false));

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $subscriber = NewsletterSubscriber::firstOrFail();
        $this->assertSame($user->id, $subscriber->user_id);
        $this->assertSame('registration', $subscriber->source);
        $this->assertTrue($subscriber->isPending());
        Mail::assertSent(NewsletterConfirmation::class, 1);
    }

    public function test_registration_without_checkbox_does_not_subscribe(): void
    {
        app(SettingsService::class)->set('allow_public_registration', true, 'boolean');

        $this->post(route('register'), [
            'name' => 'New Customer',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertSame(0, NewsletterSubscriber::count());
    }

    public function test_checkout_checkbox_subscribes_billing_email(): void
    {
        app(SettingsService::class)->set('pricing_config', [
            'poster_framed' => [['size' => '50x70', 'price' => 100]],
        ]);

        $user = User::factory()->create(['email' => 'jane@example.com']);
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

        $this->actingAs($user)->post('/checkout', [
            'billingInfo' => [
                'firstName' => 'Jane', 'lastName' => 'Doe', 'email' => 'jane@example.com', 'country' => 'GR',
                'streetAddress' => 'Street 1', 'city' => 'Athens', 'postalCode' => '10431',
            ],
            'wantsInvoice' => false,
            'shippingIsDifferent' => false,
            'paymentMethod' => 'bank_transfer',
            'subscribeNewsletter' => true,
        ])->assertRedirect();

        $subscriber = NewsletterSubscriber::firstOrFail();
        $this->assertSame('jane@example.com', $subscriber->email);
        $this->assertSame('checkout', $subscriber->source);
        $this->assertSame($user->id, $subscriber->user_id);
        Mail::assertSent(NewsletterConfirmation::class, 1);
    }

    // ------------------------------------------------------------------
    // Admin
    // ------------------------------------------------------------------

    public function test_admin_pages_require_admin(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        // AdminMiddleware redirects non-admins to the homepage.
        $this->actingAs($customer)->get(route('dashboard.newsletter.index'))->assertRedirect(route('welcome'));
        $this->actingAs($customer)->get(route('dashboard.newsletter.export'))->assertRedirect(route('welcome'));
    }

    public function test_admin_can_list_filter_unsubscribe_and_delete(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $subscribed = $this->subscriber(['email' => 'a@example.com', 'status' => NewsletterSubscriber::STATUS_SUBSCRIBED]);
        $this->subscriber(['email' => 'b@example.com']);

        $this->actingAs($admin)->get(route('dashboard.newsletter.index', ['status' => 'subscribed']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/newsletter/Index')
                ->has('subscribers.data', 1)
                ->where('subscribers.data.0.email', 'a@example.com')
                ->where('counts.subscribed', 1)
                ->where('counts.pending', 1));

        $this->actingAs($admin)->patch(route('dashboard.newsletter.unsubscribe', $subscribed))->assertRedirect();
        $this->assertTrue($subscribed->fresh()->isUnsubscribed());

        $this->actingAs($admin)->delete(route('dashboard.newsletter.destroy', $subscribed))->assertRedirect();
        $this->assertNull($subscribed->fresh());
    }

    public function test_admin_can_export_subscribers(): void
    {
        Excel::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->subscriber(['email' => 'a@example.com', 'status' => NewsletterSubscriber::STATUS_SUBSCRIBED]);
        $this->subscriber(['email' => 'b@example.com']);

        $this->actingAs($admin)->get(route('dashboard.newsletter.export', ['format' => 'csv']))->assertOk();

        Excel::assertDownloaded(
            'newsletter-subscribers-' . now()->format('Y-m-d') . '.csv',
            function (NewsletterSubscribersExport $export) {
                $emails = $export->query()->pluck('email')->all();

                return $emails === ['a@example.com'];
            }
        );
    }

    // ------------------------------------------------------------------
    // Pruning
    // ------------------------------------------------------------------

    public function test_old_pending_signups_are_pruned(): void
    {
        $old = $this->subscriber(['email' => 'old@example.com']);
        $old->forceFill(['created_at' => now()->subDays(31)])->save();
        $fresh = $this->subscriber(['email' => 'fresh@example.com']);
        $confirmed = $this->subscriber(['email' => 'kept@example.com', 'status' => NewsletterSubscriber::STATUS_SUBSCRIBED]);
        $confirmed->forceFill(['created_at' => now()->subDays(90)])->save();

        $this->artisan('model:prune', ['--model' => [NewsletterSubscriber::class]])->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertNotNull($fresh->fresh());
        $this->assertNotNull($confirmed->fresh());
    }
}
