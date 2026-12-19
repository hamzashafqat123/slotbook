<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        $start = CarbonImmutable::now()->utc()->addDay()->setTime(10, 0);

        return [
            'service_id' => Service::factory(),
            'business_id' => fn (array $attributes) => Service::query()->findOrFail($attributes['service_id'])->business_id,
            'staff_member_id' => null,
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'customer_phone' => null,
            'start_at' => $start,
            'end_at' => fn (array $attributes) => CarbonImmutable::parse($attributes['start_at'])->addHour(),
            'status' => BookingStatus::Confirmed,
            'cancellation_token' => Str::random(48),
        ];
    }

    public function at(CarbonImmutable $start, int $minutes = 60): static
    {
        return $this->state(['start_at' => $start->utc(), 'end_at' => $start->utc()->addMinutes($minutes)]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => BookingStatus::Cancelled, 'cancelled_at' => CarbonImmutable::now()]);
    }
}
