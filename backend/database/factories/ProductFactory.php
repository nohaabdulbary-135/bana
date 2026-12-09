<?php

namespace Database\Factories;

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'brand_id' => Brand::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'shape' => fake()->randomElement(['round', 'square', 'rectangle', 'cat-eye', 'aviator']),
            'material' => fake()->randomElement(['acetate', 'metal']),
            'lens_width' => fake()->numberBetween(45, 58),
            'bridge_width' => fake()->numberBetween(15, 22),
            'temple_length' => fake()->randomElement([135, 140, 145]),
            'is_new' => true,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
