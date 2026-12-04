<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Models\ShopDomain;
use App\Tenancy\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the shop from the request host (shop_domains, "www." ignored) and makes it current.
 * Runs first in the web group, before sessions, auth and the Inertia shared props.
 */
class ResolveShop
{
    public function __construct(private CurrentShop $currentShop)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $shopId = $this->shopIdForHost($request->getHost()) ?? config('shops.fallback_id');
        $shop = $shopId ? Shop::find($shopId) : null;

        abort_if(! $shop || ! $shop->is_active, 404);

        $this->currentShop->set($shop);

        return $next($request);
    }

    private function shopIdForHost(string $host): ?int
    {
        // 0 caches "no such domain", so unknown hosts don't query on every request.
        $shopId = Cache::remember(ShopDomain::cacheKey($host), 600, fn () => (int) ShopDomain::query()
            ->where('domain', ShopDomain::normalize($host))
            ->value('shop_id'));

        return $shopId ?: null;
    }
}
