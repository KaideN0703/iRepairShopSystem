<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $mobile = '0917'.fake()->numerify('#######');

        return [
            'name' => fake()->name(),
            'mobile' => $mobile,
            'mobile_last4' => substr($mobile, -4),
            'email' => fake()->safeEmail(),
            'address' => fake()->streetAddress(),
        ];
    }
}
