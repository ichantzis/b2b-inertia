# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

B2B art-print shop (Pinakothiki) built on the connorabbas Laravel 12 + Inertia v2 + Vue 3.5 + PrimeVue 4 + Tailwind 4 starter kit. The artwork catalog (artworks, artists, categories, collections, curated lists) is mirrored from the external **Pictufy API** into local tables. Customers browse, customize prints (size/frame/print type), add to cart and check out; admins manage orders, users, coupons, pricing tiers and site settings under `/dashboard`.

Code comments and some UI strings are partly in Greek.

## Commands

```bash
composer dev                 # serve + queue:listen + pail logs + vite, all at once
npm run dev                  # vite only
npm run build                # production assets
npm run lint                 # eslint (JS/TS/Vue)
./vendor/bin/pint            # PHP formatting (pint.json)

php artisan test                                  # all PHPUnit tests
php artisan test --filter=AuthenticationTest      # single test class/method
php artisan test tests/Feature/ProfileTest.php    # single file
```

Tests are only the starter kit's auth/profile tests; `phpunit.xml` sets `DB_DATABASE=testing` (no sqlite override), so a `testing` database must exist on the configured connection (MySQL per `.env.example`).

### Pictufy sync commands (scheduled in `routes/console.php`)

```bash
php artisan pictufy:sync-all [--fresh] [--recent] [--limit=N] [--start-page=N] [--skip-artworks]
                             [--update-metadata|--update-artists|--update-categories|--update-collections|--update-lists] [--prune-low-grade]
php artisan pictufy:update-ranks --type=recommended|best_selling|trending --limit=N
php artisan pictufy:prune-expired
php artisan pictufy:refresh-cache
```

Admins can also trigger commands from the UI via `dashboard.settings.command` (`Admin\SettingsController::runCommand`). These buttons use `Artisan::queue` (database queue), so they do nothing unless a queue worker is running (`composer dev` starts one; `php artisan serve` alone does not). Exception: "Sync Lists" runs `pictufy:sync-all --lists-only` synchronously (add/update/delete lists) and only queues the slow `--update-lists` contents sync.

## Architecture

### Data flow: Pictufy → local DB → Inertia
- `app/Services/PictufyService.php` wraps the Pictufy HTTP API (`config/services.pictufy`, env `PICTUFY_API_URL` / `PICTUFY_API_KEY`, form-POST with `X-AUTH-KEY`).
- Console commands in `app/Console/Commands/` copy API data into `artworks`, `artists`, `categories`, `collections`, `artwork_lists`. Models key on `pictufy_id` (the external ID), not the local `id` — e.g. cart validation uses `exists:artworks,pictufy_id`, and categories are related via `category_id` = `Category.pictufy_id`.
- Public browsing controllers (`ArtworkController`, `ArtistController`, `CollectionController`, `ListController`) query the **local DB**, not the API. `PictufyController` is legacy and not routed.
- Ranking columns (`recommended_rank`, best-selling, trending) are populated by `pictufy:update-ranks` and drive sort orders.

### Path-segment filters
Browsing routes take a catch-all `{filters?}` (`->where('filters', '.*')`), e.g. `/artworks/cat_abstract/horizontal/red/trending`. `app/Traits/BuildsArtworkQueries.php` parses these segments (order keyword, `cat_<slug>` or `cat_<parent>_<child>`, geometry, colors incl. `highkey`/`lowkey`) plus `?search=` / `?order=` and applies them to the Artwork query. Reuse this trait for any new filtered listing. Infinite scroll uses `/fetch-artworks`.

Keep catalogue queries index-friendly. Every unindexed query reads all ~280k artworks and caused the production CPU/I-O peaks.
- **Sorting:** each order sorts on an indexed column plus `artworks.id`.
  - The columns are the stored generated sort keys `recommended_sort`, `trending_sort` and `best_seller_sort` (migration `add_sort_keys_to_artworks_table`), plus `artwork_published_at`.
  - Each key puts ranked artworks first, by rank, then the rest by grade.
  - The keys are hidden from JSON. A new sort needs its own indexed column; never `orderByRaw` an expression or `inRandomOrder()` on artworks.
  - For random picks, read ids with `toBase()->pluck('id')` (Eloquent's `pluck('id')` builds a model per id) and choose in PHP, as `ArtworkController@getRelatedContent` does.
- **Covering indexes:** each order's index is the sort column, `id`, then every filter column (15 columns; MySQL's limit is 16).
  - A new filter column must be added to these `artworks_catalogue_*` indexes, or sparse filters will read rows again.
- **Paging:**
  - `ArtworkController@index` and `@fetchData` page with `paginateArtworks()`: the page's ids come from a covering index first, then only those rows are read. So a sparse filter, such as one colour deep in infinite scroll, stays fast.
  - Collection, list and artist pages use `simplePaginate()`.
  - Neither runs a count query. `perPage()` caps `per_page` at 60.
- **Search:** FULLTEXT on title, artist and keywords (`whereFullText`, boolean mode).
  - Every word of 3 or more letters that isn't a stopword must start a word; a whole number also matches `pictufy_id`.
  - Tests need committed rows: see `tests/Feature/CatalogueSearchTest.php`.
- **Crawlers:** `public/robots.txt` keeps them off filter combinations, searches and paging.
- **Room mockups:** generation is capped site-wide at `mockups.max_concurrent` (default 2) by `MockupService::withGenerationSlot()`.

### Shared Inertia props (`app/Http/Middleware/HandleInertiaRequests.php`)
Every page gets `auth.user`, `flash.success|error`, `cartCount`/`cartItemsPreview` (from static `CartController::getSharedCartData()`), Ziggy routes, and `global_data` (categories + lists for menus, cached 1h under `global_menu_data` — forget this key when categories/lists change).

### Settings
`app/Services/SettingsService.php` is a key/value store over the `settings` table with typed casting (`string|boolean|json|integer`) and per-key cache (`shop_{id}_setting_{key}`); `set()` clears the cache. Settings are per shop (see Multi-shop) and the service throws without a current shop. Homepage hero/featured/editor content, `pricing_config`, `require_login_for_prices`, `allow_public_registration`, `admin_notification_email` etc. live here. The homepage is a closure in `routes/web.php` that reads these with defaults.

### Pricing & cart
- Base price matrix comes from the `pricing_config` setting (edited in `dashboard/settings/Pricing.vue` / `PricingListEditor.vue`) and is consumed client-side by `ArtworkCustomizer.vue`.
- Users can belong to a `PricingTier` (`users.pricing_tier_id`) giving a `discount_percentage`, applied server-side in `CartController::store`.
- Carts work for guests (session) and users; `CartController::mergeSessionCart` merges on login. `CartController::store` normalizes size strings (`WxH`) to the artwork's geometry.
- Checkout requires `auth` + `verified`; coupons are validated via `checkout.validate.coupon`. Orders are exported with `maatwebsite/excel` (`app/Exports/OrdersExport.php`); mails live in `app/Mail/`.

### Payments (Stripe)
- Methods: `bank_transfer` and `stripe`, toggled in Dashboard > Settings > Payments (`Admin\SettingsController::payments`). Keys are per mode (`stripe_mode` test|live) in settings: secrets encrypted (`SettingsService::getEncrypted`), with `.env` fallback (`config('services.stripe')`) **for shop 1 only** — other shops use only their saved keys, so they never charge into the platform's Stripe account. Stripe only shows at checkout when **both** the publishable and secret keys are set (`StripeService::isConfigured()`).
- The card is paid **on our site**: a Checkout Session with `ui_mode: elements` + Stripe's Payment Element (`@stripe/stripe-js`, `initCheckoutElementsSdk`). Flow: `CheckoutController::store` creates the order + session → `checkout.pay` (`pages/CheckoutPayment.vue`) mounts the Payment Element and calls `actions.confirm()` → Stripe redirects to the session's `return_url` = `checkout.stripe.success`, which verifies the session and redirects to `checkout.complete`. "Edit details" POSTs `checkout.stripe.cancel` (expires the session, order → cancelled, cart kept).
- `StripeWebhookController` (`checkout.session.*`, `charge.refunded`) is the source of truth; all state changes go through the idempotent `OrderPaymentService` (`markPaid`/`markFailed`/`markExpired`/`markCancelled`/`applyRefund`). The cart is cleared and the coupon is consumed only when payment succeeds.
- Abandoned card checkouts (`stripe` + payment status `cancelled`/`expired`; every "Edit details" leaves one, since resubmitting creates a new order) are kept for late webhooks but hidden via `Order::withoutAbandoned()` from the customer's order history, the admin dashboard and the admin orders list/exports (toggle `show_abandoned`). `model:prune` deletes them after 90 days (`Order::prunable`). Use `withoutAbandoned()` for any new order listing.
- Order numbers are `ORD-YYMMDD-XXXX` (Athens date + random, `Order::generateOrderNumber()` in a `creating` hook), so they don't reveal order volume; older orders keep `ORD-000xx`.

### Production (shops → platform)
- A shop admin sends an order to the platform's production queue with "Send to production" on the order page (`components/dashboard/OrderProductionCard.vue`, `Admin\OrderProductionController`), and may withdraw it while it is still `queued`. Every shop uses it, shop 1 included. `app/Services/ProductionService.php` is the single entry point: `send()` / `withdraw()` / `update()` / `recalculate()`, plus `preview()` and `cannotSendReason()`. It refuses cancelled or refunded orders, failed payments, unpaid card orders and orders already sent.
- `production_orders` (`ProductionOrder`, `BelongsToShop`, one row per order, unique `order_id`) stores snapshots taken when the order is sent: the items, the ship-to address and the wholesale prices. Statuses are `queued`, `in_production`, `shipped` and `cancelled`; a shipped order cannot be cancelled. Marking it shipped when it ships to the customer also moves the shop's order (looked up via `acrossShops()`) from pending/processing to `shipped`.
- Wholesale: `App\Services\WholesalePricing` holds the platform's price list, which retail shops pay. It has the same structure as `pricing_config` (`PriceCalculator::LISTS`, `configRules()`, `sortConfig()`) and is stored as shop 1's setting `wholesale_pricing_config`. It is edited in Dashboard > Settings > Wholesale prices (platform), and shops see it read-only on their Pricing page. Shop 1's own orders have no wholesale cost. If any item has no wholesale price, `wholesale_total` is null until the platform adds the size and presses "Recalculate".
- Ship-to: each retail shop's setting `production` (`default_ship_to` customer|shop, `ship_address`) is edited in Settings > General. Shipping to the shop needs the address; shop 1 always ships to the customer.
- The platform queue is at `/dashboard/production` (`Admin\ProductionOrderController`, `platform` middleware). It looks rows up with `acrossShops()` instead of route-model binding, filters by status (default: open, oldest first), shop, sent date and order number, and offers a high-res download per item (`Concerns\StreamsArtworkDownloads`, shared with `Admin\OrderController`) and an XLSX/CSV export (`ProductionOrdersExport`, one row per item, with totals; filter by shop and month for a statement).
- A retail shop's send emails the platform admin (`NewProductionOrder`). The mail is sent inside `CurrentShop::run(shop 1)`, so it uses the platform's branding, admin email and domain.

### Newsletter
- Double opt-in, local only (no external provider): `app/Services/NewsletterService.php` is the single entry point (`subscribe()` / `confirm()` / `unsubscribe()`), used by the footer form (`NewsletterController@store`, `throttle:newsletter` limiter in `AppServiceProvider`, `website` honeypot), the registration checkbox and the checkout checkbox.
- `newsletter_subscribers.status` is `pending|subscribed|unsubscribed`; only confirmed rows count. Confirm/unsubscribe links are signed URLs (`NewsletterSubscriber::confirmUrl()` expires in 7 days, `unsubscribeUrl()` never), validated in the controller and rendered by `pages/newsletter/Status.vue`. Signed URLs break if `APP_URL`/scheme don't match the request (configure trusted proxies).
- Admin is notified (`admin_notification_email`) on confirmation, not on sign-up. Admin list/export at `dashboard.newsletter.*` (`Admin\NewsletterSubscriberController`, `app/Exports/NewsletterSubscribersExport.php`, CSV/XLSX incl. per-row unsubscribe URL).
- Unconfirmed rows older than 30 days are deleted by the scheduled `model:prune` (`NewsletterSubscriber::prunable`).

### Multi-shop (one database, `shop_id`)
The site is becoming a platform of white-label retail shops on their own domains; the original site is **shop 1** (`Shop::DEFAULT_ID`). So far: shop scoping, admin roles (see Access control), per-shop branding (see Branding), the production queue (see Production) and creating shops from the platform dashboard (below).
- `shops` + `shop_domains` (domain stored lowercase without `www.`, `ShopDomain::normalize()`). `App\Http\Middleware\ResolveShop` runs first in the `web` group and picks the shop from the request host; an unknown host uses `config('shops.fallback_id')` (`SHOP_FALLBACK_ID`, 1 locally and in production while there is one shop) or 404s.
- Shops are created and managed at Dashboard > Shops (`Admin\ShopController`, `platform` middleware, `dashboard.shops.*`); `App\Services\ShopProvisioner` is the single entry point. A new shop gets its primary domain, a one-time copy of shop 1's `pricing_config` and homepage settings (`ShopProvisioner::HOMEPAGE_KEYS`, incl. trust icons but not the client logos or lists heading; images shared by path, which is safe because homepage uploads never delete old files), `admin_notification_email`, the registration/price-visibility flags and an `admin` account. The admin is invited by email (`ShopAdminInvitation`, sent synchronously as that shop) with a password-reset link built on the shop's own domain (`$shop->url()`, because `route()` in a web request uses the platform's host). Inviting an existing account of that shop promotes it to admin; the platform admin reaches a shop's dashboard by inviting their own email (a separate account there). Shops are never deleted: `is_active` = false makes their domains 404 (shop 1 can't be deactivated). A domain can't be removed while primary or when it is the shop's last. The domain must also be added by hand in hPanel (parked domain + SSL). `Shop::users()/orders()/productionOrders()` lift the `shop` scope so counts work from shop 1.
- `App\Tenancy\CurrentShop` (scoped singleton; `Shop::current()` / `Shop::currentId()`) holds the shop of the request or job. `set()` also sets `app.name`, `mail.from.*` (shop columns; null = `.env`, except that other shops' From name falls back to the shop name), a hidden Context `shop_id` (so queued jobs run as that shop via `Context::hydrated` in `AppServiceProvider`), and in console the root URL.
- **Shop-specific tables** carry `shop_id`: users, orders, order_items, carts, cart_items, coupons, settings, pricing_tiers, newsletter_subscribers, production_orders. Their models use `App\Tenancy\BelongsToShop` (global scope `shop`, `shop_id` filled on create, `Model::acrossShops()` to see every shop). Any new shop-specific table/model must do the same. Emails, setting keys and coupon codes are unique per shop; `orders.order_number` is unique across shops.
- **Shared catalog**: artworks, artists, categories, collections, lists, mockups and their caches (`global_menu_data`, Pictufy caches) have no `shop_id`.
- Validation rules hit the DB directly and bypass the scope: write `Rule::unique('users')->where('shop_id', Shop::currentId())` / `Rule::exists(...)->where(...)` for shop tables.
- Without a current shop, querying a shop model throws in a web request and is **unscoped** in the console (so `model:prune` covers all shops); creating one throws. Console code, seeders and tinker that touch shop data use `app(CurrentShop::class)->run(Shop::find(1), fn () => ...)`.
- Tests (`RefreshDatabase`) run as shop 1 (`tests/TestCase.php`); `tests/Feature/ShopIsolationTest.php` covers cross-shop isolation. Use absolute URLs when a test requests more than one shop's host.

### Branding (per shop)
- `App\Services\ShopBranding` is the single entry point: the shop name is `shops.name`; everything else is the JSON setting `branding` (tagline, top bar text, header text / logo-in-header, logo, favicon, `primary_color`, contact, social, legal). Shop 1's values were seeded by `2026_12_06_100000_seed_original_shop_branding`. Edited in Dashboard > Settings > Branding (`Admin\BrandingController`; uploads on the `public` disk under `branding/{shop_id}/`, png/jpg/webp only).
- Shared with every page as the `shop` prop (`HandleInertiaRequests`); in Vue use `composables/useShop.js` (`shop`, `socialLinks`). Never hard-code the shop name, email, logo or social links in templates, and never name a page prop `shop` (it would replace this one in the layout and title; Dashboard > Shops uses `managedShop`). The browser tab title is `{page} - {shop.name}` (`app.js`).
- Accent colour: `theme/shopTheme.js` builds the PrimeVue preset from `primary_color` (noir when null). `app.blade.php` prints `--brand-accent`, `--brand-accent-hover` and `--brand-accent-contrast`; hard-coded filled buttons use `var(--brand-accent, <default>)`. The same file picks the favicon (shop 1 keeps the static set; other shops get none until they upload one).
- Fonts: `branding.font_body` / `font_heading` hold keys of `App\Services\ShopFonts::FONTS`, a curated Google Fonts list (null: Inter; headings: the body font; display fonts are headings only). `app.blade.php` loads one stylesheet (`<link id="shop-fonts">`, Inter alone = the original URL) and prints `--shop-font-body` / `--shop-font-heading`, which feed `--font-sans` / `--font-heading` in `tailwind.css`; `h1`–`h6` (`custom-preflight.css`), the header wordmark and the Stripe Payment Element follow them, emails don't. Before adding a font, check that its Google Fonts CSS answers 200 for its `axes` string and has a `greek` block (see the class docblock).
- Weights and text size: `branding.font_body_weight` (300/400/500), `font_heading_weight` (300–700) and `text_size` (`standard` 14px / `large` 15px root). Weights are clamped to what the chosen font has (`ShopFonts::weightRange()`, parsed from `axes`). `app.blade.php` prints only values that differ from the defaults (`ShopFonts::cssOverrides()`): `--body-font-weight` / `--heading-font-weight` (defaults in `custom-preflight.css`, where the heading weight is forced on every `h1`–`h6`) and `--root-font-size` (`app.css`). Everything is rem, so the text size scales the whole site. At Larger the header menu bar collapses up to 1400px instead of 1300px (`menuBreakpoint` in `HeaderLayout.vue`, which passes it to `LinksMenuBar`), so it doesn't run under the centred logo. A new text size needs its own breakpoint there.
- Content pages (About, Collaborate, Shipping, Returns, Terms, Privacy) go through `PageController@show` (routes keep their names). A shop's own Markdown (settings `page_{key}`, Dashboard > Settings > Pages) is rendered by `ShopBranding::renderPage()` (raw HTML stripped, unsafe links removed, `{shop_name}`/`{legal_*}`/`{contact_email}`/`{domain}` replaced) into `pages/ContentPage.vue`. Without one, shop 1 shows its original Vue page and other shops the template in `resources/markdown/pages/` (Collaborate has none: 404 and no header link).
- Homepage trust icons, client logos and the clients/curated-lists headings: `App\Services\HomepageSections` (settings `trust_icons`, `client_logos`, `clients_title`, `lists_title`), edited in Settings > Homepage Design (`Admin\HomepageSectionsController`, rows via `components/dashboard/HomepageItemsEditor.vue`). An empty list hides its section. Shop 1's logos and heading were seeded by `2026_12_08_100000_seed_original_shop_homepage_sections`; the trust icons default to the four in `/images/trust_icons/`, which every shop can pick. A saved item may only keep a built-in icon or an image it already has, otherwise it needs an upload (`homepage/{shop_id}/` on the `public` disk). Uploads are never deleted, because new shops share shop 1's trust-icon paths.
- Emails: a view composer shares `$brand` (name, absolute logo URL) with `emails.*` (`emails/partials/logo.blade.php`); support emails use `ShopBranding::supportEmail()` (contact email, else `admin_notification_email`, else `mail.from`).

### Access control
`admin` middleware (`AdminMiddleware`) uses `User::isAdmin()`; all `/dashboard/*` routes are `auth + verified + admin` and named `dashboard.*`. Registration is gated per shop by the `allow_public_registration` setting (login gets `canRegister`). When it is off, the login page offers the request-access form instead (`AccessRequestController`, emails the shop admin): B2B wording with company and VAT required on shop 1 (login prop `b2b`), a plain account request with both optional on retail shops.

Roles (`users.role`, constants on `User`): `customer`, `admin` (runs their own shop's dashboard) and `platform_admin` (you: also the shared catalog and production files). `User::isAdmin()` = either admin role; `User::isPlatformAdmin()` = `platform_admin` **and** an account of shop 1, so the role grants nothing in another shop. Platform-only routes use the `platform` middleware (`PlatformAdminMiddleware`, 403): Pictufy commands (`dashboard.settings.command`), Curated Lists (`dashboard.settings.lists.*`), high-res downloads (`dashboard.orders.download-artwork`), the production queue (`dashboard.production.*`), wholesale prices (`dashboard.settings.wholesale*`) and shops (`dashboard.shops.*`). Pricing tiers, pricing, payments, homepage, users, coupons, orders and newsletter are per shop and open to shop admins. Inertia shares `auth.isAdmin` / `auth.isPlatformAdmin` for the UI (sidebar `platformOnly` items). In the users admin, roles offered come from `User::assignableRoles()` (only platform admins can grant `platform_admin` or edit/delete a platform admin), and a shop keeps at least one admin and the platform at least one platform admin. Role labels for the UI: `resources/js/composables/useRoles.js`.

### Frontend
- Entry `resources/js/app.js`; pages resolved from `resources/js/pages/**` by the name passed to `Inertia::render` (e.g. `'dashboard/settings/Lists'`).
- PrimeVue components are auto-imported (`unplugin-vue-components` + `PrimeVueResolver`; generated `components.d.ts`) — don't import them manually. `Container` and `PageTitleSection` are registered globally.
- Theme preset `resources/js/theme/noir-preset` (PrimeVue styled mode); Tailwind is used for layout around components, with CSS layer order `tailwind-theme, tailwind-base, primevue, tailwind-utilities`. Dark mode is forced off in `app.js`.
- Layouts: `HeaderLayout` (public), `FilteredLayout` (browsing with `FilterSidebar`), `UserLayout` (account), `AdminLayout` (dashboard), `GuestLayout` (auth).
- `route()` from Ziggy is available in Vue; `@/` aliases `resources/js`. Forms mix Inertia `useForm`, `@primevue/forms`, and vee-validate/yup.
- `components/primevue/Links*.vue` wrap PrimeVue menus/breadcrumbs with Inertia `Link`; `composables/usePaginatedData.ts` / `useLazyDataTable.ts` handle server-side pagination for `Paginator`/`DataTable`.
