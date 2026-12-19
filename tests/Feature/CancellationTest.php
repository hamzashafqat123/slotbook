<?php

namespace Tests\Feature;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CancellationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::NOW));
        Notification::fake();
    }

    private function book(): string
    {
        [, $service] = $this->salon();

        return $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertCreated()->json('data.cancellation_token');
    }

    #[Test]
    public function the_token_shows_the_booking_without_leaking_the_token_again(): void
    {
        $token = $this->book();

        $this->getJson("/api/v1/bookings/manage/{$token}")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonMissingPath('data.cancellation_token');
    }

    #[Test]
    public function the_token_cancels_the_booking(): void
    {
        $token = $this->book();

        $this->postJson("/api/v1/bookings/manage/{$token}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_at', '2026-03-02T08:00:00Z');

        $this->assertSame(0, Booking::query()->active()->count());
    }

    #[Test]
    public function cancelling_twice_is_a_conflict(): void
    {
        $token = $this->book();
        $this->postJson("/api/v1/bookings/manage/{$token}/cancel")->assertOk();

        $this->postJson("/api/v1/bookings/manage/{$token}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('title', 'Booking cannot be cancelled');
    }

    #[Test]
    public function a_booking_that_has_started_cannot_be_cancelled(): void
    {
        $token = $this->book();
        $this->travelTo(CarbonImmutable::parse('2026-03-02 10:05:00'));

        $this->postJson("/api/v1/bookings/manage/{$token}/cancel")->assertStatus(409);
    }

    #[Test]
    public function an_unknown_token_is_404(): void
    {
        $this->book();

        $this->getJson('/api/v1/bookings/manage/not-a-real-token')->assertNotFound();
        $this->postJson('/api/v1/bookings/manage/not-a-real-token/cancel')->assertNotFound();
    }
}
