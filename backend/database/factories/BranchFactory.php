<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'فرع '.fake()->unique()->city(),
            'city' => fake()->city(),
            'address' => fake()->streetAddress(),
            'phone' => fake()->numerify('05########'),
            'working_hours' => '9 ص - 10 م',
            'allows_pickup' => true,
            'sort_order' => fake()->numberBetween(1, 50),
            'is_active' => true,
        ];
    }
}
