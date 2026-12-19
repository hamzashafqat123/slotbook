<?php

namespace Tests\Feature;

use App\Models\IdempotencyKey;
use App\Notifications\BookingConfirmation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::NOW));
        Notification::fake();
    }

    #[Test]
    public function a_retry_with_the_same_key_replays_the_first_response_without_booking_twice(): void
    {
        [, $service] = $this->salon();
        $headers = ['Idempotency-Key' => 'b3f1c1f2-1d55-4c58-9a0e-5c9bb7e6b001'];

        $first = $this->postJson('/api/v1/bookings', $this->bookingPayload($service), $headers)->assertCreated();
        $second = $this->postJson('/api/v1/bookings', $this->bookingPayload($service), $headers);

        $second->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json(), $second->json());
        $this->assertDatabaseCount('bookings', 1);
        Notification::assertSentTimes(BookingConfirmation::class, 1);
    }

    #[Test]
    public function key_order_in_the_body_does_not_matter(): void
    {
        [, $service] = $this->salon();
        $headers = ['Idempotency-Key' => 'order-test'];
        $payload = $this->bookingPayload($service);

        $this->postJson('/api/v1/bookings', $payload, $headers)->assertCreated();
        $this->postJson('/api/v1/bookings', array_reverse($payload, true), $headers)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');
    }

    #[Test]
    public function reusing_a_key_with_a_different_body_is_rejected(): void
    {
        [, $service] = $this->salon();
        $headers = ['Idempotency-Key' => 'reused-key'];

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service), $headers)->assertCreated();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T11:00:00Z'), $headers)
            ->assertStatus(422)
            ->assertJsonPath('type', url('/problems/idempotency-key-reused'));

        $this->assertDatabaseCount('bookings', 1);
    }

    #[Test]
    public function without_a_key_a_retry_is_a_new_request_and_conflicts(): void
    {
        [, $service] = $this->salon();

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertCreated();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertStatus(409);
    }

    #[Test]
    public function error_responses_are_replayed_too(): void
    {
        [, $service] = $this->salon();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertCreated();

        $headers = ['Idempotency-Key' => 'conflict-key'];
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, overrides: ['customer_email' => 'x@example.com']), $headers)->assertStatus(409);
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, overrides: ['customer_email' => 'x@example.com']), $headers)
            ->assertStatus(409)
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    #[Test]
    public function a_request_still_in_flight_returns_409(): void
    {
        [, $service] = $this->salon();
        $payload = $this->bookingPayload($service);
        // Simulate the first request having claimed the key but not finished.
        IdempotencyKey::query()->create([
            'key' => 'in-flight',
            'route' => 'POST api/v1/bookings',
            'request_hash' => hash('sha256', json_encode($this->canonical($payload))),
        ]);

        $this->postJson('/api/v1/bookings', $payload, ['Idempotency-Key' => 'in-flight'])
            ->assertStatus(409)
            ->assertJsonPath('type', url('/problems/idempotency-request-in-progress'));
        $this->assertDatabaseCount('bookings', 0);
    }

    #[Test]
    public function malformed_keys_are_rejected(): void
    {
        [, $service] = $this->salon();

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service), ['Idempotency-Key' => str_repeat('a', 256)])
            ->assertStatus(400)
            ->assertJsonPath('type', url('/problems/idempotency-key-invalid'));
    }

    private function canonical(array $value): array
    {
        ksort($value);

        return $value;
    }
}
