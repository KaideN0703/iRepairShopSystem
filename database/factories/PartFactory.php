<?php

namespace Database\Factories;

use App\Models\Part;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Part>
 */
class PartFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $isBattery = fake()->boolean();
        $category = $isBattery ? Part::CATEGORY_BATTERY : Part::CATEGORY_LCD;
        $model = fake()->randomElement([
            'iPhone 12',
            'iPhone 13',
            'Samsung Galaxy A54',
            'Oppo A57',
            'Redmi Note 12',
        ]);

        return [
            'code' => 'P-'.fake()->unique()->numerify('###'),
            'barcode' => fake()->unique()->numerify('890##########'),
            'name' => ($isBattery ? 'Battery ' : 'LCD ').$model,
            'category' => $category,
            'compatible_model' => $model,
            'bin_location' => ($isBattery ? 'Rack B-' : 'Rack L-').fake()->numerify('0#'),
            'supplier_name' => 'MetroTech Parts PH',
            'unit_price' => $isBattery ? 1200.00 : 2800.00,
            'stock_quantity' => 5,
            'reorder_level' => 2,
            'reorder_requested' => false,
        ];
    }
}
