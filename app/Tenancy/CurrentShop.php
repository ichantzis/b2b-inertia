<?php

namespace App\Tenancy;

use App\Models\Shop;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\URL;

/**
 * The shop the current request or queued job runs as.
 *
 * Registered as a scoped singleton: a queue worker starts every job with none, and the
 * job's shop is restored from Context (see AppServiceProvider). Web requests get theirs
 * from the ResolveShop middleware. Plain console commands have none unless they use run().
 */
class CurrentShop
{
    private ?Shop $shop = null;

    /** app.name / mail.from as loaded from .env, before any shop overrode them. */
    private ?array $baseConfig = null;

    public function get(): ?Shop
    {
        return $this->shop;
    }

    public function id(): ?int
    {
        return $this->shop?->id;
    }

    public function set(?Shop $shop): void
    {
        $this->baseConfig ??= [
            'app.name' => config('app.name'),
            'mail.from.address' => config('mail.from.address'),
            'mail.from.name' => config('mail.from.name'),
        ];

        $this->shop = $shop;

        if (! $shop) {
            config($this->baseConfig);
            Context::forgetHidden('shop_id');

            if (app()->runningInConsole()) {
                URL::forceRootUrl(null);
            }

            return;
        }

        // A retail shop without its own From name sends as itself, never with the platform's .env name.
        $fromName = $shop->mail_from_name
            ?: ($shop->id === Shop::DEFAULT_ID ? $this->baseConfig['mail.from.name'] : $shop->name);

        config([
            'app.name' => $shop->name,
            'mail.from.address' => $shop->mail_from_address ?: $this->baseConfig['mail.from.address'],
            'mail.from.name' => $fromName,
        ]);

        // Serialized into every queued job's payload, so the job runs as this shop too.
        Context::addHidden('shop_id', $shop->id);

        // Web requests build links from the request host; jobs and commands have no request.
        if (app()->runningInConsole()) {
            URL::forceRootUrl($shop->url());
        }
    }

    /**
     * Run console/seeder/tinker code as the given shop, then restore the previous one.
     */
    public function run(Shop $shop, callable $callback): mixed
    {
        $previous = $this->shop;
        $this->set($shop);

        try {
            return $callback($shop);
        } finally {
            $this->set($previous);
        }
    }
}
