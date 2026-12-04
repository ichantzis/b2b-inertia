<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Splits "admin" into a shop admin ("admin") and a platform admin ("platform_admin").
 * The original shop's admins had every power so far, so they become platform admins.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['customer', 'admin', 'platform_admin'])->default('customer')->change();
        });

        DB::table('users')->where('shop_id', 1)->where('role', 'admin')->update(['role' => 'platform_admin']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'platform_admin')->update(['role' => 'admin']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'customer'])->default('customer')->change();
        });
    }
};
