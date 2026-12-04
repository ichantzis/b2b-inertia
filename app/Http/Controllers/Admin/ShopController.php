<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductionOrder;
use App\Models\Shop;
use App\Models\ShopDomain;
use App\Models\User;
use App\Services\ShopProvisioner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard > Shops (platform admins): create retail shops, manage their domains and admins,
 * take them offline. Shops are never deleted.
 */
class ShopController extends Controller
{
    /** "shop.gr", "my-shop.co.uk": lowercase labels, at least one dot (normalized first). */
    private const DOMAIN_PATTERN = '/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/';

    public function __construct(private ShopProvisioner $provisioner)
    {
    }

    public function index(): Response
    {
        $shops = $this->withCounts(Shop::query())
            ->with('domains', 'primaryDomain')
            ->orderBy('id')
            ->get()
            ->map(fn (Shop $shop) => [
                'id' => $shop->id,
                'name' => $shop->name,
                'is_active' => $shop->is_active,
                'is_platform' => $shop->id === Shop::DEFAULT_ID,
                'primary_domain' => $shop->domains->firstWhere('is_primary', true)?->domain,
                'other_domains' => $shop->domains->where('is_primary', false)->pluck('domain')->values(),
                'url' => $shop->url(),
                ...$this->counts($shop),
                'created_at' => $shop->created_at?->toDateString(),
            ]);

        return Inertia::render('dashboard/shops/Index', ['shops' => $shops]);
    }

    public function create(): Response
    {
        return Inertia::render('dashboard/shops/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizeDomain($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'domain' => $this->domainRules(),
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'string', 'email', 'max:255'],
            'allow_public_registration' => ['boolean'],
            'require_login_for_prices' => ['boolean'],
        ]);

        $result = $this->provisioner->create($validated);

        $redirect = redirect()->route('dashboard.shops.edit', $result['shop']);

        return $result['invited']
            ? $redirect->with('success', "Shop created. Invitation sent to {$result['admin']->email}.")
            : $redirect->with('error', 'Shop created, but the invitation email could not be sent. Use "Resend invitation" below.');
    }

    public function edit(Shop $shop): Response
    {
        $shop = $this->withCounts(Shop::query())->with('domains', 'primaryDomain')->findOrFail($shop->id);

        $admins = User::acrossShops()
            ->where('shop_id', $shop->id)
            ->whereIn('role', User::ADMIN_ROLES)
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'role', 'created_at'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'created_at' => $user->created_at?->toDateString(),
            ]);

        // Not "shop": that shared prop is the current shop's branding (layout, title, colours).
        return Inertia::render('dashboard/shops/Edit', [
            'managedShop' => [
                'id' => $shop->id,
                'name' => $shop->name,
                'is_active' => $shop->is_active,
                'is_platform' => $shop->id === Shop::DEFAULT_ID,
                'mail_from_address' => $shop->mail_from_address,
                'mail_from_name' => $shop->mail_from_name,
                'url' => $shop->url(),
                'created_at' => $shop->created_at?->toDateString(),
                ...$this->counts($shop),
                'production_count' => $shop->production_count,
            ],
            'domains' => $shop->domains
                ->sortByDesc('is_primary')
                ->values()
                ->map(fn (ShopDomain $domain) => [
                    'id' => $domain->id,
                    'domain' => $domain->domain,
                    'is_primary' => $domain->is_primary,
                ]),
            'admins' => $admins,
            'mailFrom' => [
                'address' => config('mail.from.address'),
                'name' => $shop->id === Shop::DEFAULT_ID ? config('mail.from.name') : null,
            ],
        ]);
    }

    public function update(Request $request, Shop $shop): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'mail_from_address' => ['nullable', 'string', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
        ]);

        if ($shop->id === Shop::DEFAULT_ID && ! $validated['is_active']) {
            return back()->with('error', 'The platform shop cannot be deactivated.');
        }

        $shop->update($validated);

        return back()->with('success', $shop->is_active ? 'Shop saved.' : 'Shop saved. It is offline: its domains answer "not found".');
    }

    // --- Domains -------------------------------------------------------------------------------

    public function storeDomain(Request $request, Shop $shop): RedirectResponse
    {
        $this->normalizeDomain($request);

        $validated = $request->validate(['domain' => $this->domainRules()]);

        $shop->domains()->create(['domain' => $validated['domain'], 'is_primary' => false]);

        return back()->with('success', "Domain {$validated['domain']} added.");
    }

    public function makePrimary(Shop $shop, ShopDomain $domain): RedirectResponse
    {
        DB::transaction(function () use ($shop, $domain) {
            // One by one, so ShopDomain's saved hook runs for each.
            $shop->domains()->where('is_primary', true)->get()->each->update(['is_primary' => false]);
            $domain->update(['is_primary' => true]);
        });

        return back()->with('success', "{$domain->domain} is now the primary domain.");
    }

    public function destroyDomain(Shop $shop, ShopDomain $domain): RedirectResponse
    {
        if ($domain->is_primary) {
            return back()->with('error', 'Make another domain primary before removing this one.');
        }

        if ($shop->domains()->count() <= 1) {
            return back()->with('error', 'A shop needs at least one domain.');
        }

        $domain->delete();

        return back()->with('success', "Domain {$domain->domain} removed.");
    }

    // --- Admins --------------------------------------------------------------------------------

    public function storeAdmin(Request $request, Shop $shop): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $result = $this->provisioner->inviteAdmin($shop, $validated['name'], $validated['email']);

        if (! $result['invited']) {
            return back()->with('error', "{$result['admin']->email} is an admin, but the invitation email could not be sent.");
        }

        return back()->with('success', $result['created']
            ? "Invitation sent to {$result['admin']->email}."
            : "{$result['admin']->email} already had an account here: it is now an admin, and an invitation was sent.");
    }

    public function resendInvitation(Shop $shop, int $user): RedirectResponse
    {
        $admin = User::acrossShops()
            ->where('shop_id', $shop->id)
            ->whereIn('role', User::ADMIN_ROLES)
            ->findOrFail($user);

        return $this->provisioner->sendInvitation($admin)
            ? back()->with('success', "Invitation sent again to {$admin->email}.")
            : back()->with('error', 'The invitation email could not be sent.');
    }

    // --- Helpers -------------------------------------------------------------------------------

    private function withCounts(Builder $query): Builder
    {
        return $query->withCount([
            'users as admins_count' => fn (Builder $q) => $q->whereIn('role', User::ADMIN_ROLES),
            'users as customers_count' => fn (Builder $q) => $q->where('role', User::ROLE_CUSTOMER),
            'orders as orders_count' => fn (Builder $q) => $q->withoutAbandoned(),
            'productionOrders as production_count',
            'productionOrders as open_production_count' => fn (Builder $q) => $q->whereIn('status', ProductionOrder::OPEN_STATUSES),
        ]);
    }

    private function counts(Shop $shop): array
    {
        return [
            'admins_count' => $shop->admins_count,
            'customers_count' => $shop->customers_count,
            'orders_count' => $shop->orders_count,
            'open_production_count' => $shop->open_production_count,
        ];
    }

    /** Validate the domain in its stored form, so "WWW.Shop.gr" clashes with "shop.gr". */
    private function normalizeDomain(Request $request): void
    {
        if (is_string($request->input('domain'))) {
            // Pasted URLs too: "https://www.Shop.gr/about" => "shop.gr".
            $domain = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', trim($request->input('domain')));

            $request->merge(['domain' => ShopDomain::normalize(explode('/', $domain)[0])]);
        }
    }

    private function domainRules(): array
    {
        return [
            'required',
            'string',
            'max:253',
            'regex:' . self::DOMAIN_PATTERN,
            Rule::unique('shop_domains', 'domain'),
        ];
    }
}
