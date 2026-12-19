<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AvailabilityEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::NOW));
    }

    #[Test]
    public function it_lists_free_slots_with_utc_and_local_times(): void
    {
        [$business, $service] = $this->salon();

        $response = $this->getJson("/api/v1/businesses/{$business->slug}/availability?service_id={$service->id}&from=2026-03-02");

        $response->assertOk()
            ->assertJsonPath('meta.timezone', 'Europe/London')
            ->assertJsonPath('meta.count', 8)
            ->assertJsonPath('data.0.start', '2026-03-02T09:00:00Z')
            ->assertJsonPath('data.0.local_time', '09:00')
            ->assertJsonPath('data.7.end', '2026-03-02T17:00:00Z');
    }

    #[Test]
    public function booked_and_cancelled_slots_are_handled_correctly(): void
    {
        [$business, $service] = $this->salon();
        Booking::factory()->for($service)->at(CarbonImmutable::parse('2026-03-02 10:00'))->create(['business_id' => $business->id]);
        Booking::factory()->for($service)->at(CarbonImmutable::parse('2026-03-02 11:00'))->cancelled()->create(['business_id' => $business->id]);

        $starts = collect($this->getJson("/api/v1/businesses/{$business->slug}/availability?service_id={$service->id}&from=2026-03-02")
            ->assertOk()->json('data'))->pluck('local_time');

        $this->assertNotContains('10:00', $starts);
        $this->assertContains('11:00', $starts); // cancelled frees the slot
    }

    #[Test]
    public function closed_days_are_empty_and_summer_time_is_reflected(): void
    {
        [$business, $service] = $this->salon();

        // Sunday 29 March is closed; Monday 30 March is after the clocks go forward.
        $data = $this->getJson("/api/v1/businesses/{$business->slug}/availability?service_id={$service->id}&from=2026-03-29&to=2026-03-30")
            ->assertOk()->json('data');

        $this->assertSame('2026-03-30', $data[0]['local_date']);
        $this->assertSame('09:00', $data[0]['local_time']);
        $this->assertSame('2026-03-30T08:00:00Z', $data[0]['start']);
    }

    #[Test]
    public function staff_services_report_which_staff_are_free(): void
    {
        [$business, $service, [$amara, $jonas]] = $this->salon(['Amara', 'Jonas']);
        Booking::factory()->for($service)->at(CarbonImmutable::parse('2026-03-02 09:00'))
            ->create(['business_id' => $business->id, 'staff_member_id' => $amara->id]);

        $this->getJson("/api/v1/businesses/{$business->slug}/availability?service_id={$service->id}&from=2026-03-02")
            ->assertOk()
            ->assertJsonPath('data.0.staff_member_ids', [$jonas->id])
            ->assertJsonPath('data.1.staff_member_ids', [$amara->id, $jonas->id]);

        $this->getJson("/api/v1/businesses/{$business->slug}/availability?service_id={$service->id}&from=2026-03-02&staff_member_id={$amara->id}")
            ->assertOk()
            ->assertJsonPath('data.0.local_time', '10:00');
    }

    #[Test]
    public function invalid_queries_return_problem_details(): void
    {
        [$business, $service] = $this->salon();
        $otherService = Service::factory()->create();

        $this->getJson("/api/v1/businesses/{$business->slug}/availability?service_id={$otherService->id}&from=2026-03-02")
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 422)
            ->assertJsonPath('title', 'Validation failed')
            ->assertJsonValidationErrors(['service_id']);

        $this->getJson("/api/v1/businesses/{$business->slug}/availability?service_id={$service->id}&from=2026-03-01&to=2026-05-01")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);

        $this->getJson("/api/v1/businesses/{$business->slug}/availability?service_id={$service->id}&from=02-03-2026")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from']);
    }

    #[Test]
    public function unknown_businesses_are_404_problems(): void
    {
        $this->getJson('/api/v1/businesses/nope/availability?service_id=1&from=2026-03-02')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('title', 'Not Found');
    }

    #[Test]
    public function the_business_profile_lists_active_services_staff_and_hours(): void
    {
        [$business, $service] = $this->salon(['Amara']);
        Service::factory()->for($business)->create(['name' => 'Retired', 'active' => false]);

        $this->getJson("/api/v1/businesses/{$business->slug}")
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Europe/London')
            ->assertJsonCount(1, 'data.services')
            ->assertJsonPath('data.services.0.id', $service->id)
            ->assertJsonCount(1, 'data.staff')
            ->assertJsonCount(6, 'data.opening_hours');
    }
}
