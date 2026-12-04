<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-shop: every retail shop is a row in `shops`, reached through its domains.
 * The existing site becomes shop 1, on the host of APP_URL.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            // null = use MAIL_FROM_ADDRESS / MAIL_FROM_NAME from .env
            $table->string('mail_from_address')->nullable();
            $table->string('mail_from_name')->nullable();
            $table->timestamps();
        });

        Schema::create('shop_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete();
            // Lowercase, without "www." (see ShopDomain::normalize()).
            $table->string('domain')->unique();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        $now = now();

        DB::table('shops')->insert([
            'id' => 1,
            'name' => config('app.name'),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', rtrim($host, '.'));

        if ($host !== '') {
            DB::table('shop_domains')->insert([
                'shop_id' => 1,
                'domain' => $host,
                'is_primary' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_domains');
        Schema::dropIfExists('shops');
    }
};
