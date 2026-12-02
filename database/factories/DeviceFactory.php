<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'type' => 'Phone',
            'brand_model' => 'Samsung Galaxy A54',
            'serial_imei' => fake()->numerify('35#############'),
            'accessories' => 'Case',
        ];
    }
}
