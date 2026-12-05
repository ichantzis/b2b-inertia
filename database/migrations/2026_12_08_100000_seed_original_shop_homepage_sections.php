<?php

use App\Models\Shop;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The homepage client logos and curated-lists heading are per shop now
 * (App\Services\HomepageSections). Give the original shop the values that were hard-coded in
 * Welcome.vue; its trust icons and clients heading are the code defaults.
 */
return new class () extends Migration {
    private const VALUES = [
        'client_logos' => [
            'type' => 'json',
            'value' => [
                ['image' => '/images/clients/hilton.png', 'name' => 'Hilton', 'url' => null],
                ['image' => '/images/clients/the-royal-senses.png', 'name' => 'The Royal Senses', 'url' => null],
                ['image' => '/images/clients/kakkos-bay.png', 'name' => 'Kakkos Bay', 'url' => null],
            ],
        ],
        'lists_title' => [
            'type' => 'string',
            'value' => 'Curated by Art Collectors',
        ],
    ];

    public function up(): void
    {
        if (! DB::table('shops')->where('id', Shop::DEFAULT_ID)->exists()) {
            return;
        }

        foreach (self::VALUES as $key => $setting) {
            $exists = DB::table('settings')
                ->where('shop_id', Shop::DEFAULT_ID)
                ->where('key', $key)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('settings')->insert([
                'shop_id' => Shop::DEFAULT_ID,
                'key' => $key,
                'type' => $setting['type'],
                'value' => is_array($setting['value'])
                    ? json_encode($setting['value'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : $setting['value'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Cache::forget('shop_' . Shop::DEFAULT_ID . "_setting_{$key}");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::VALUES) as $key) {
            DB::table('settings')
                ->where('shop_id', Shop::DEFAULT_ID)
                ->where('key', $key)
                ->delete();

            Cache::forget('shop_' . Shop::DEFAULT_ID . "_setting_{$key}");
        }
    }
};
