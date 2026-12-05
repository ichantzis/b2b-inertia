<?php

use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\ArtworkListController;
use App\Http\Controllers\Auth\AccessRequestController;
use App\Http\Controllers\Admin\PricingTierController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\HomepageSectionsController;
use App\Http\Controllers\Admin\OrderProductionController;
use App\Http\Controllers\Admin\ProductionOrderController;
use App\Http\Controllers\Admin\ProductionSettingsController;
use App\Http\Controllers\Admin\ShopController;
use App\Http\Controllers\StripeWebhookController;
// --- NEW CONTROLLERS ---
use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\ArtistController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\ListController;
use App\Http\Controllers\MockupController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\Admin\NewsletterSubscriberController;
// -----------------------
use App\Services\HomepageSections;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// --- Homepage ---
// You can keep this closure or move it to HomeController
Route::get('/', function (SettingsService $settingsService, HomepageSections $sections) {
    // Fetch generic lists for homepage (e.g., 'best-sellers') or just pass empty
    // If you need specific lists for the homepage slider, fetch them here using Models.
    $curatedLists = \App\Models\ArtworkList::orderBy('sort_order')->orderByDesc('last_change')->get();
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'curatedLists' => $curatedLists,
        'heroSettings' => [
            'image' => $settingsService->get('hero_image', '/images/hero-bg.jpg.png'),
            'mobile_image' => $settingsService->get('hero_mobile_image', null),
            'title' => $settingsService->get('hero_title', 'Premium Art on Canvas Custom Made by hand with Love'),
            'subtitle' => $settingsService->get('hero_subtitle', 'Art Prints for Every Personality'),
            'button1_text' => $settingsService->get('hero_button1_text', 'Shop Prints'),
            'button1_link' => $settingsService->get('hero_button1_link', '/artworks?category=prints'),
            'button2_text' => $settingsService->get('hero_button2_text', 'Shop Frames'),
            'button2_link' => $settingsService->get('hero_button2_link', '/artworks?category=frames'),
        ],
        'featuredColumns' => [
            'col1' => [
                'title' => $settingsService->get('col1_title', 'Featured Title 1'),
                'link'  => $settingsService->get('col1_link', '#'),
                'image' => $settingsService->get('col1_image', '/images/column_1.webp'),
            ],
            'col2' => [
                'title' => $settingsService->get('col2_title', 'Featured Title 2'),
                'link'  => $settingsService->get('col2_link', '#'),
                'image' => $settingsService->get('col2_image', '/images/column_2.webp'),
            ],
            'col3' => [
                'title' => $settingsService->get('col3_title', 'Featured Title 3'),
                'link'  => $settingsService->get('col3_link', '#'),
                'image' => $settingsService->get('col3_image', '/images/column_3.webp'),
            ]
        ],
        'editorSettings' => [
            'title'       => $settingsService->get('editor_title', 'THE EDITOR\'S PICK - MAY'),
            'description' => $settingsService->get('editor_description', 'Discover the world\'s top posters, handpicked by our editors. Curated from recent bestsellers and fresh favorites.'),
            'button_text' => $settingsService->get('editor_button_text', 'Shop Collection'),
            'button_link' => $settingsService->get('editor_button_link', '/artworks'),
            'image'       => $settingsService->get('editor_image', null), // Προαιρετικά, μπορείς να βάλεις ένα placeholder image link εδώ
        ],
        // Trust icons, client logos and the curated lists heading (per shop).
        ...$sections->forHomepage(),
    ]);
})->name('welcome');

// --- Static Pages ---
Route::get('/contact-us', [ContactController::class, 'index'])->name('contact.index');
Route::post('/contact-us', [ContactController::class, 'store'])->name('contact.store');
Route::post('/request-access', [AccessRequestController::class, 'store'])
    ->middleware('throttle:5,1') // each request emails the shop admin
    ->name('access.request');

// --- Newsletter (double opt-in; confirm/unsubscribe links are signed URLs checked in the controller) ---
Route::post('/newsletter', [NewsletterController::class, 'store'])
    ->middleware('throttle:newsletter')
    ->name('newsletter.subscribe');
Route::get('/newsletter/confirm/{subscriber}', [NewsletterController::class, 'confirm'])->name('newsletter.confirm');
Route::get('/newsletter/unsubscribe/{subscriber}', [NewsletterController::class, 'unsubscribeForm'])->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{subscriber}', [NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe.store');

// Content pages, editable per shop (Dashboard > Settings > Pages)
Route::get('/about-us', [PageController::class, 'show'])->defaults('page', 'about')->name('about');
Route::get('/collaborate', [PageController::class, 'show'])->defaults('page', 'collaborate')->name('collaborate');
Route::get('/shipping-policy', [PageController::class, 'show'])->defaults('page', 'shipping')->name('policy.shipping');
Route::get('/returns-refunds', [PageController::class, 'show'])->defaults('page', 'returns')->name('policy.returns');
Route::get('/terms-of-service', [PageController::class, 'show'])->defaults('page', 'terms')->name('policy.terms');
Route::get('/privacy-policy', [PageController::class, 'show'])->defaults('page', 'privacy')->name('policy.privacy');


// --- LISTS ---
Route::get('/lists', [ListController::class, 'index'])->name('lists.index');
Route::get('/lists/{slug}/{filters?}', [ListController::class, 'show'])
    ->where('filters', '.*')
    ->name('lists.show');


// --- ARTWORKS ---
// Main Shop Page
Route::get('/artworks/{filters?}', [ArtworkController::class, 'index'])
    ->where('filters', '.*')
    ->name('artworks'); // Kept name 'artworks' to match your old web.php

// Ajax Fetch (Infinite Scroll)
Route::get('/fetch-artworks', [ArtworkController::class, 'fetchData'])->name('artworks.fetch');

// Single Artwork Details
Route::get('/artwork/{id}/related', [ArtworkController::class, 'getRelatedContent'])->name('artwork.related');

// Room mockup images with the artwork composited in (no extension in the URL, so web servers
// with static-file rules for *.webp still hand the request to Laravel). Plain image responses:
// no session/cookies/Inertia needed.
Route::get('/mockups/{pictufyId}/{mockup}/{size}', [MockupController::class, 'show'])
    ->where(['pictufyId' => '[0-9]+', 'mockup' => '[a-z0-9-]+', 'size' => 'main|thumb'])
    ->middleware('throttle:120,1')
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        \App\Http\Middleware\HandleInertiaRequests::class,
        \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
    ])
    ->name('mockups.show');
Route::get('/artwork/{id}/{slug?}', [ArtworkController::class, 'show'])->name('artwork.details');


// --- COLLECTIONS ---
Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
Route::get('/collection/{collection_slug}/{filters?}', [CollectionController::class, 'show'])
    ->where('filters', '.*')
    ->name('collection.show');

// Note: "Collections by Category" is tricky if we don't have a CollectionCategory model.
// Only enable this if you have a way to query collections by a category SLUG.
// For now, we point it to the controller to handle or 404.
Route::get('/collections/category/{category_collection_slug}', [CollectionController::class, 'showByCategory'])
    ->name('collections.category.show');


// --- ARTISTS ---
Route::prefix('artists')->group(function () {
    Route::get('/', [ArtistController::class, 'overview'])->name('artists.overview');
    Route::get('/illustrators', [ArtistController::class, 'illustrators'])->name('artists.illustrators');
    Route::get('/photographers', [ArtistController::class, 'photographers'])->name('artists.photographers');
    Route::get('/by-country', [ArtistController::class, 'byCountry'])->name('artists.by_country');
    Route::get('/all', [ArtistController::class, 'index'])->name('artists.all');
});

Route::get('/artist/{artist_slug}/{filters?}', [ArtistController::class, 'show'])
    ->where('filters', '.*')
    ->name('artist.show');


// --- API (Categories for Menu) ---
Route::get('/api/categories', [ArtworkController::class, 'getCategories']);


// --- ADMIN & AUTH ---
Route::middleware(['auth', 'verified', 'admin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::get('/', DashboardController::class)->name('index');
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/export', [AdminOrderController::class, 'exportOrders'])->name('orders.export');
    Route::get('/orders/{order:id}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::put('/orders/{order:id}', [AdminOrderController::class, 'update'])->name('orders.update');
    Route::post('/orders/{order:id}/refund', [AdminOrderController::class, 'refund'])->name('orders.refund');
    // High-res Pictufy files are for production only: platform admins.
    Route::get('/orders/{order}/items/{item}/download', [App\Http\Controllers\Admin\OrderController::class, 'downloadArtwork'])
        ->middleware('platform')
        ->name('orders.download-artwork');
    // A shop sends its order to the platform's production queue (or takes it back while queued).
    Route::post('/orders/{order:id}/production', [OrderProductionController::class, 'store'])->name('orders.production.store');
    Route::delete('/orders/{order:id}/production', [OrderProductionController::class, 'destroy'])->name('orders.production.destroy');
    // --- PRODUCTION QUEUE (every shop's sent orders: platform admins) ---
    Route::middleware('platform')->prefix('production')->name('production.')->group(function () {
        Route::get('/', [ProductionOrderController::class, 'index'])->name('index');
        Route::get('/export', [ProductionOrderController::class, 'export'])->name('export');
        Route::get('/{production}', [ProductionOrderController::class, 'show'])->whereNumber('production')->name('show');
        Route::put('/{production}', [ProductionOrderController::class, 'update'])->whereNumber('production')->name('update');
        Route::post('/{production}/recalculate', [ProductionOrderController::class, 'recalculate'])->whereNumber('production')->name('recalculate');
        Route::get('/{production}/items/{index}/download', [ProductionOrderController::class, 'download'])
            ->whereNumber(['production', 'index'])
            ->name('download');
    });
    // --- SHOPS (create retail shops, their domains and admins: platform admins) ---
    Route::middleware('platform')->prefix('shops')->name('shops.')->group(function () {
        Route::get('/', [ShopController::class, 'index'])->name('index');
        Route::get('/create', [ShopController::class, 'create'])->name('create');
        Route::post('/', [ShopController::class, 'store'])->name('store');
        Route::get('/{shop}', [ShopController::class, 'edit'])->whereNumber('shop')->name('edit');
        Route::put('/{shop}', [ShopController::class, 'update'])->whereNumber('shop')->name('update');
        Route::post('/{shop}/domains', [ShopController::class, 'storeDomain'])->whereNumber('shop')->name('domains.store');
        Route::patch('/{shop}/domains/{domain}/primary', [ShopController::class, 'makePrimary'])
            ->whereNumber(['shop', 'domain'])->scopeBindings()->name('domains.primary');
        Route::delete('/{shop}/domains/{domain}', [ShopController::class, 'destroyDomain'])
            ->whereNumber(['shop', 'domain'])->scopeBindings()->name('domains.destroy');
        Route::post('/{shop}/admins', [ShopController::class, 'storeAdmin'])->whereNumber('shop')->name('admins.store');
        Route::post('/{shop}/admins/{user}/invite', [ShopController::class, 'resendInvitation'])
            ->whereNumber(['shop', 'user'])->name('admins.invite');
    });
    Route::resource('users', AdminUserController::class)->except(['show']);
    Route::patch('/coupons/{coupon}/toggle', [App\Http\Controllers\Admin\CouponController::class, 'toggleStatus'])->name('coupons.toggle');
    Route::resource('coupons', \App\Http\Controllers\Admin\CouponController::class)->names('coupons');
    // --- NEWSLETTER ---
    Route::get('/newsletter', [NewsletterSubscriberController::class, 'index'])->name('newsletter.index');
    Route::get('/newsletter/export', [NewsletterSubscriberController::class, 'export'])->name('newsletter.export');
    Route::patch('/newsletter/{subscriber}/unsubscribe', [NewsletterSubscriberController::class, 'unsubscribe'])->name('newsletter.unsubscribe');
    Route::delete('/newsletter/{subscriber}', [NewsletterSubscriberController::class, 'destroy'])->name('newsletter.destroy');
    // --- SETTINGS ---
    Route::prefix('settings')->name('settings.')->group(function () {
        // GET Routes για τις 3 νέες σελίδες ρυθμίσεων
        Route::get('/general', [App\Http\Controllers\Admin\SettingsController::class, 'general'])->name('general');
        Route::get('/homepage', [App\Http\Controllers\Admin\SettingsController::class, 'homepage'])->name('homepage');
        Route::post('/homepage/trust-icons', [HomepageSectionsController::class, 'updateTrustIcons'])->name('homepage.trust-icons');
        Route::post('/homepage/clients', [HomepageSectionsController::class, 'updateClients'])->name('homepage.clients');
        Route::get('/pricing', [App\Http\Controllers\Admin\SettingsController::class, 'pricing'])->name('pricing');
        Route::get('/branding', [BrandingController::class, 'edit'])->name('branding');
        Route::post('/branding', [BrandingController::class, 'update'])->name('branding.update');
        Route::get('/pages', [BrandingController::class, 'pages'])->name('pages');
        Route::post('/pages/{page}', [BrandingController::class, 'updatePage'])
            ->whereIn('page', array_keys(App\Services\ShopBranding::PAGES))
            ->name('pages.update');
        Route::get('/payments', [App\Http\Controllers\Admin\SettingsController::class, 'payments'])->name('payments');
        Route::post('/payments', [App\Http\Controllers\Admin\SettingsController::class, 'updatePayments'])->name('payments.update');
        Route::post('/payments/test', [App\Http\Controllers\Admin\SettingsController::class, 'testStripe'])->name('payments.test');
        Route::post('/production', [ProductionSettingsController::class, 'update'])->name('production.update');
        Route::post('/pricing-tiers', [PricingTierController::class, 'store'])->name('pricing-tiers.store');
        Route::put('/pricing-tiers/{pricingTier}', [PricingTierController::class, 'update'])->name('pricing-tiers.update');
        Route::delete('/pricing-tiers/{pricingTier}', [PricingTierController::class, 'destroy'])->name('pricing-tiers.destroy');

        // POST Routes για αποθήκευση και εκτέλεση εντολών
        Route::post('/', [App\Http\Controllers\Admin\SettingsController::class, 'update'])->name('update');

        // Shared catalog (every shop sees it): Pictufy sync and curated lists are platform-only.
        Route::middleware('platform')->group(function () {
            Route::post('/run-command', [App\Http\Controllers\Admin\SettingsController::class, 'runCommand'])->name('command');

            Route::get('/lists', [ArtworkListController::class, 'index'])->name('lists.index');
            Route::post('/lists/reorder', [ArtworkListController::class, 'reorder'])->name('lists.reorder');
            Route::post('/lists/{artworkList}', [ArtworkListController::class, 'update'])->name('lists.update');

            Route::get('/wholesale', [ProductionSettingsController::class, 'wholesale'])->name('wholesale');
            Route::post('/wholesale', [ProductionSettingsController::class, 'updateWholesale'])->name('wholesale.update');
        });
    });
});

Route::middleware('auth')->group(function () {
    Route::prefix('account')->name('account.')->group(function () {
        Route::get('/orders', [App\Http\Controllers\AccountController::class, 'orders'])->name('orders.index');
        Route::get('/orders/{order}', [App\Http\Controllers\AccountController::class, 'show'])->name('orders.show');
        Route::get('/addresses', [App\Http\Controllers\AccountController::class, 'addresses'])->name('addresses.index');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile/address', [App\Http\Controllers\ProfileController::class, 'updateAddress'])->name('profile.update.address');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });
});

Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart', [CartController::class, 'store'])->name('cart.store');
Route::put('/cart/{cartItem}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cart/{cartItem}', [CartController::class, 'destroy'])->name('cart.destroy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::post('/checkout/validate-coupon', [App\Http\Controllers\CheckoutController::class, 'validateCoupon'])->name('checkout.validate.coupon');
    Route::get('/checkout/complete/{order}', [CheckoutController::class, 'complete'])->name('checkout.complete');
    // Stripe card payment on our own page (Payment Element); "success" is the Checkout Session's return_url.
    Route::get('/checkout/pay/{order}', [CheckoutController::class, 'pay'])->name('checkout.pay');
    Route::get('/checkout/stripe/success/{order}', [CheckoutController::class, 'stripeSuccess'])->name('checkout.stripe.success');
    Route::post('/checkout/stripe/cancel/{order}', [CheckoutController::class, 'stripeCancel'])->name('checkout.stripe.cancel');
});

// Stripe webhook (public; CSRF-exempt in bootstrap/app.php; verified by signature)
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

require __DIR__ . '/auth.php';
