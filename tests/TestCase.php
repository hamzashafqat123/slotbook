<?php

namespace Tests;

use App\Models\Business;
use App\Models\Service;
use App\Models\StaffMember;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Fixed clock for feature tests: Monday 2 March 2026, 08:00 UTC (GMT, so London = UTC). */
    protected const NOW = '2026-03-02 08:00:00';

    /**
     * A London salon open Mon-Sat 09:00-17:00 (Sunday closed), 60-minute slots,
     * with one 60-minute service. Pass staff names to give the service staff lanes.
     *
     * @param  list<string>  $staff
     * @return array{0: Business, 1: Service, 2: list<StaffMember>}
     */
    protected function salon(array $staff = [], array $businessOverrides = []): array
    {
        $business = Business::factory()
            ->withHours(array_fill_keys(range(1, 6), ['09:00', '17:00']))
            ->create($businessOverrides + ['timezone' => 'Europe/London', 'slot_length_minutes' => 60]);

        $service = Service::factory()->for($business)->create(['name' => 'Cut', 'duration_minutes' => 60]);

        $members = [];
        foreach ($staff as $name) {
            $members[] = StaffMember::factory()->for($business)->create(['name' => $name]);
        }
        $service->staffMembers()->sync(array_map(fn (StaffMember $m) => $m->id, $members));

        return [$business->fresh(), $service, $members];
    }

    protected function bookingPayload(Service $service, string $startAt = '2026-03-02T10:00:00Z', array $overrides = []): array
    {
        return $overrides + [
            'service_id' => $service->id,
            'start_at' => $startAt,
            'customer_name' => 'Ada Lovelace',
            'customer_email' => 'ada@example.com',
            'customer_phone' => '+44 7700 900123',
        ];
    }
}
