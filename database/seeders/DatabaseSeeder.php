<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo data: "Glow Studio", a London salon, with services, staff, weekly hours
 * and a spread of bookings from today onwards so every screen has content.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $business = Business::query()->create([
            'name' => 'Glow Studio',
            'slug' => 'glow-studio',
            'timezone' => 'Europe/London',
            'currency' => 'GBP',
            'slot_length_minutes' => 30,
            'buffer_minutes' => 10,
            'booking_window_days' => 30,
            'auto_confirm' => true,
        ]);

        // ISO weekdays; Sunday (7) is closed.
        foreach ([1 => ['09:00', '18:00'], 2 => ['09:00', '18:00'], 3 => ['09:00', '20:00'], 4 => ['09:00', '20:00'], 5 => ['09:00', '18:00'], 6 => ['09:00', '16:00']] as $weekday => [$opens, $closes]) {
            $business->openingHours()->create(['weekday' => $weekday, 'opens_at' => $opens, 'closes_at' => $closes]);
        }

        $amara = $business->staffMembers()->create(['name' => 'Amara']);
        $jonas = $business->staffMembers()->create(['name' => 'Jonas']);
        $priya = $business->staffMembers()->create(['name' => 'Priya']);

        $cut = $this->service($business, 'Cut & style', 'Wash, cut and blow-dry.', 60, 5500, [$amara->id, $priya->id]);
        $mens = $this->service($business, 'Men\'s cut', 'Clipper or scissor cut, hot towel finish.', 30, 2800, [$jonas->id, $amara->id]);
        $colour = $this->service($business, 'Colour & gloss', 'Full colour with gloss treatment.', 90, 9500, [$priya->id]);
        // No staff: booked on the salon's single shared nail station.
        $nails = $this->service($business, 'Express manicure', 'Shape, cuticles and polish at the nail bar.', 30, 2200, []);

        User::query()->create([
            'name' => 'Glow Studio Admin',
            'email' => config('slotbook.demo_admin_email'),
            'password' => config('slotbook.demo_admin_password'),
            'business_id' => $business->id,
        ]);

        $this->seedBookings($business, [
            // [day offset among open days, local time, service, staff, customer]
            [0, '09:00', $cut, $amara->id, 'Olivia Bennett'],
            [0, '10:30', $mens, $jonas->id, 'Noah Clarke'],
            [0, '11:00', $colour, $priya->id, 'Mia Thompson'],
            [0, '13:00', $nails, null, 'Ava Patel'],
            [0, '14:30', $cut, $amara->id, 'Leo Harris'],
            [0, '15:30', $mens, $jonas->id, 'Ethan Wright'],
            [1, '10:00', $cut, $priya->id, 'Grace Lewis'],
            [1, '12:00', $nails, null, 'Ruby Walker'],
            [2, '09:30', $colour, $priya->id, 'Isla Young'],
            [2, '11:00', $mens, $jonas->id, 'Jack King'],
        ]);
    }

    /** @param list<int> $staffIds */
    private function service(Business $business, string $name, string $description, int $minutes, int $priceCents, array $staffIds): Service
    {
        $service = $business->services()->create([
            'name' => $name, 'description' => $description, 'duration_minutes' => $minutes, 'price_cents' => $priceCents,
        ]);
        $service->staffMembers()->sync($staffIds);

        return $service;
    }

    /** @param list<array{0:int,1:string,2:Service,3:int|null,4:string}> $rows */
    private function seedBookings(Business $business, array $rows): void
    {
        $business->load('openingHours');
        $openDays = $business->openingHours->pluck('weekday')->all();

        // The next three open local dates, starting today.
        $dates = [];
        for ($d = CarbonImmutable::now($business->timezone)->startOfDay(); count($dates) < 3; $d = $d->addDay()) {
            if (in_array($d->dayOfWeekIso, $openDays, true)) {
                $dates[] = $d->format('Y-m-d');
            }
        }

        foreach ($rows as $i => [$dayIndex, $time, $service, $staffId, $customer]) {
            $start = CarbonImmutable::parse("{$dates[$dayIndex]} {$time}", $business->timezone)->utc();
            Booking::query()->create([
                'business_id' => $business->id,
                'service_id' => $service->id,
                'staff_member_id' => $staffId,
                'customer_name' => $customer,
                'customer_email' => Str::slug($customer, '.').'@example.com',
                'customer_phone' => '+44 7700 900'.str_pad((string) (100 + $i), 3, '0', STR_PAD_LEFT),
                'start_at' => $start,
                'end_at' => $start->addMinutes($service->duration_minutes),
                'status' => $i === 7 ? BookingStatus::Pending : BookingStatus::Confirmed,
                'cancellation_token' => Str::random(48),
                // Historic demo data: do not email these customers.
                'reminder_sent_at' => CarbonImmutable::now(),
            ]);
        }
    }
}
