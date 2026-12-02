<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A placed bank-transfer order awaiting payment. order_number comes from the Order model.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = fake()->firstName();
        $lastName = fake()->lastName();

        return [
            'user_id' => User::factory(),
            'total_amount' => fake()->randomFloat(2, 20, 500),
            'status' => 'pending',
            'billing_first_name' => $firstName,
            'billing_last_name' => $lastName,
            'billing_email' => fake()->safeEmail(),
            'billing_address' => fake()->streetAddress(),
            'billing_city' => 'Athens',
            'billing_country' => 'GR',
            'billing_postal_code' => '10431',
            'shipping_first_name' => $firstName,
            'shipping_last_name' => $lastName,
            'shipping_address' => fake()->streetAddress(),
            'shipping_city' => 'Athens',
            'shipping_country' => 'GR',
            'shipping_postal_code' => '10431',
            'payment_method' => 'bank_transfer',
            'payment_status' => 'pending',
        ];
    }
}
