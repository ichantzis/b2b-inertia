<?php

use App\Models\Shop;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Branding is per shop now (App\Services\ShopBranding). Give the original shop the values that
 * were hard-coded in the templates, so it looks the same.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (! DB::table('shops')->where('id', Shop::DEFAULT_ID)->exists()) {
            return;
        }

        $exists = DB::table('settings')
            ->where('shop_id', Shop::DEFAULT_ID)
            ->where('key', 'branding')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('settings')->insert([
            'shop_id' => Shop::DEFAULT_ID,
            'key' => 'branding',
            'type' => 'json',
            'value' => json_encode([
                'tagline' => implode("\n", [
                    '|| artcollector.gr - Gallery ||',
                    'Paintings on canvas or poster',
                    'Discover Unique Art for your space!',
                    'Handmade • Free Shipping • Made in Greece',
                ]),
                'topbar_text' => 'Premium Art on Canvas - Custom Made by hand with Love',
                'header_text' => 'ART Collector',
                'header_logo' => false,
                'logo' => '/images/PInakothiki-Logo-Header.png',
                'favicon' => null,
                'primary_color' => null,
                'contact_email' => 'info@pinakothiki.gr',
                'contact_phone' => null,
                'contact_address' => null,
                'social' => [
                    'facebook' => 'https://www.facebook.com/pinakothiki.FineArtPrints',
                    'instagram' => 'https://www.instagram.com/pinakothiki/',
                    'linkedin' => null,
                    'pinterest' => null,
                ],
                'legal' => [
                    'name' => 'TSOUTSIKOS NEKTARIOS FILIPPOS',
                    'address' => '15 Agiou Georgiou Street, Agrinio',
                    'vat' => '126657501',
                    'jurisdiction' => 'Agrinio',
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::forget('shop_' . Shop::DEFAULT_ID . '_setting_branding');
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('shop_id', Shop::DEFAULT_ID)
            ->where('key', 'branding')
            ->delete();

        Cache::forget('shop_' . Shop::DEFAULT_ID . '_setting_branding');
    }
};
