<?php

namespace Database\Factories;

use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'timezone' => 'UTC',
            'currency' => 'GBP',
            'slot_length_minutes' => 60,
            'buffer_minutes' => 0,
            'booking_window_days' => 30,
            'auto_confirm' => true,
        ];
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $hours  ISO weekday => [opens, closes]
     */
    public function withHours(array $hours): static
    {
        return $this->afterCreating(function (Business $business) use ($hours): void {
            foreach ($hours as $weekday => [$opens, $closes]) {
                $business->openingHours()->create(['weekday' => $weekday, 'opens_at' => $opens, 'closes_at' => $closes]);
            }
        });
    }

    /** Open every day of the week, 09:00-17:00 local. */
    public function openDaily(string $opens = '09:00', string $closes = '17:00'): static
    {
        return $this->withHours(array_fill_keys(range(1, 7), [$opens, $closes]));
    }
}
