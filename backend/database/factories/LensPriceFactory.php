<?php

namespace Database\Factories;

use App\Models\LensPrice;
use App\Models\LensType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LensPrice>
 */
class LensPriceFactory extends Factory
{
    /**
     * Define the model's default state: an open band that applies to any power.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lens_type_id' => LensType::factory(),
            'sph_min' => null,
            'sph_max' => null,
            'cyl_min' => null,
            'cyl_max' => null,
            'price' => fake()->numberBetween(5, 40) * 100000,
        ];
    }
}
