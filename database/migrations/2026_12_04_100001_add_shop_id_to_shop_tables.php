<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-shop: shop-specific tables get shop_id, and every existing row goes to shop 1.
 * The catalog tables (artworks, artists, categories, collections, lists) stay shared.
 */
return new class () extends Migration {
    /** Tables whose rows belong to one shop (models use App\Tenancy\BelongsToShop). */
    private const TABLES = [
        'users',
        'orders',
        'order_items',
        'carts',
        'cart_items',
        'coupons',
        'settings',
        'pricing_tiers',
        'newsletter_subscribers',
    ];

    /** Unique per shop instead of across the whole site: table => column. */
    private const UNIQUE_PER_SHOP = [
        'users' => 'email',
        'settings' => 'key',
        'coupons' => 'code',
        'newsletter_subscribers' => 'email',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('shop_id')->nullable()->after('id');
            });

            DB::table($table)->update(['shop_id' => 1]);

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('shop_id')->nullable(false)->change();
                $blueprint->foreign('shop_id')->references('id')->on('shops')->restrictOnDelete();
            });
        }

        foreach (self::UNIQUE_PER_SHOP as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropUnique([$column]);
                $blueprint->unique(['shop_id', $column]);
            });
        }
    }

    public function down(): void
    {
        // Foreign keys first: MySQL uses the (shop_id, column) unique index for the shop_id
        // foreign key and refuses to drop the index while the key exists.
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['shop_id']);
            });
        }

        // Fails if the same email/key/code now exists in more than one shop.
        foreach (self::UNIQUE_PER_SHOP as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropUnique(['shop_id', $column]);
                $blueprint->unique([$column]);
            });
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('shop_id');
            });
        }
    }
};
