<?php

namespace Database\Factories;

use App\Models\LensType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LensType>
 */
class LensTypeFactory extends Factory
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
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->sentence(),
            'requires_prescription' => true,
            'icon' => 'single',
            'sort_order' => fake()->numberBetween(1, 50),
            'is_active' => true,
        ];
    }

    public function withoutPrescription(): static
    {
        return $this->state(['requires_prescription' => false, 'icon' => 'none']);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
