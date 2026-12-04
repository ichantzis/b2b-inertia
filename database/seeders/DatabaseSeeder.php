<?php

namespace Database\Seeders;

use App\Models\Shop;
use App\Models\User;
use App\Tenancy\CurrentShop;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(CurrentShop $currentShop): void
    {
        // User::factory(10)->create();

        // Users belong to a shop: seed them into the original shop.
        $currentShop->run(Shop::findOrFail(Shop::DEFAULT_ID), function () {
            // Create admin user
            User::factory()->create([
                'name' => 'Admin User',
                'email' => 'chantzis84@gmail.com',
                'password' => Hash::make('password'),
                'role' => 'admin',
            ]);

            // Create customer user
            User::factory()->create([
                'name' => 'Customer User',
                'email' => 'customer@example.com',
                'password' => Hash::make('password'),
                'role' => 'customer',
            ]);
        });

        // Call other seeders
        $this->call([
            SettingsSeeder::class,
        ]);
    }
}
