<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('??-###-???')),
            'color_name' => fake()->colorName(),
            'color_hex' => fake()->hexColor(),
            'image_path' => null,
            'price' => fake()->numberBetween(100, 400) * 10000,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
