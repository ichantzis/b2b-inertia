<?php

namespace App\Providers;

use App\Models\Shop;
use App\Services\ShopBranding;
use App\Tenancy\CurrentShop;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Log\Context\Repository as ContextRepository;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: a queue worker resets it before every job.
        $this->app->scoped(CurrentShop::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Footer newsletter form: redirect back with a toast instead of a bare 429 page.
        RateLimiter::for('newsletter', function (Request $request) {
            return Limit::perMinute(5)
                ->by($request->ip())
                ->response(fn () => back()->with('error', 'Too many attempts. Please try again in a minute.'));
        });

        // A queued job carries the dispatching shop's id in its Context (CurrentShop::set());
        // run the job as that shop. A job without one (catalog commands) runs with no shop,
        // which also drops the root URL a previous job in the same worker forced.
        Context::hydrated(function (ContextRepository $context) {
            $shopId = $context->getHidden('shop_id');

            app(CurrentShop::class)->set($shopId ? Shop::findOrFail($shopId) : null);
        });

        // Emails show the sending shop's name and logo.
        View::composer('emails.*', function ($view) {
            $view->with('brand', app(ShopBranding::class)->forEmail());
        });
    }
}
