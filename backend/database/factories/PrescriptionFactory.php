<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Prescription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prescription>
 */
class PrescriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'label' => 'وصفتي',
            'values' => ['right' => ['sph' => -1.5, 'cyl' => -0.5, 'axis' => 90, 'add' => null], 'left' => ['sph' => -1.0, 'cyl' => 0, 'axis' => null, 'add' => null], 'pd' => 62],
            'status' => 'pending',
        ];
    }
}
