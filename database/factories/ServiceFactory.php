<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => fake()->randomElement(['Haircut', 'Colour', 'Manicure', 'Massage']),
            'description' => null,
            'duration_minutes' => 60,
            'price_cents' => 4500,
            'active' => true,
        ];
    }
}
