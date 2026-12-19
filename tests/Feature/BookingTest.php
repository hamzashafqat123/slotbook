<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\StaffMember;
use App\Notifications\BookingConfirmation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::NOW));
        Notification::fake();
    }

    #[Test]
    public function a_customer_can_book_a_free_slot(): void
    {
        [, $service] = $this->salon();

        $response = $this->postJson('/api/v1/bookings', $this->bookingPayload($service));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.start_at', '2026-03-02T10:00:00Z')
            ->assertJsonPath('data.end_at', '2026-03-02T11:00:00Z')
            ->assertJsonPath('data.customer.email', 'ada@example.com');
        $this->assertSame(48, strlen($response->json('data.cancellation_token')));
        $this->assertDatabaseCount('bookings', 1);

        Notification::assertSentTo(
            new AnonymousNotifiable,
            BookingConfirmation::class,
            fn (BookingConfirmation $n, array $channels, AnonymousNotifiable $notifiable) => array_key_exists('ada@example.com', $notifiable->routes['mail']),
        );
    }

    #[Test]
    public function the_confirmation_is_queued_and_contains_the_cancellation_link(): void
    {
        [, $service] = $this->salon();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertCreated();
        $booking = Booking::query()->sole();

        $notification = new BookingConfirmation($booking);
        $mail = $notification->toMail(new AnonymousNotifiable);

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertStringContainsString('?cancel='.$booking->cancellation_token, $mail->actionUrl);
        $this->assertStringContainsString('Monday 2 March 2026, 10:00', implode("\n", $mail->introLines));
    }

    #[Test]
    public function pending_status_is_used_when_the_business_does_not_auto_confirm(): void
    {
        [, $service] = $this->salon(businessOverrides: ['auto_confirm' => false]);

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    #[Test]
    public function booking_the_same_slot_twice_returns_409_and_keeps_one_booking(): void
    {
        [, $service] = $this->salon();

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertCreated();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, overrides: ['customer_email' => 'bob@example.com']))
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('title', 'Slot unavailable');

        $this->assertDatabaseCount('bookings', 1);
    }

    #[Test]
    public function overlapping_bookings_with_different_starts_are_rejected(): void
    {
        [$business, $service] = $this->salon(businessOverrides: ['slot_length_minutes' => 30]);
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T10:00:00Z'))->assertCreated();

        // 10:30 is on the 30-minute grid but overlaps the 60-minute 10:00 booking.
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T10:30:00Z'))->assertStatus(409);
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T11:00:00Z'))->assertCreated();
    }

    #[Test]
    public function the_buffer_is_enforced_when_booking(): void
    {
        [, $service] = $this->salon(businessOverrides: ['slot_length_minutes' => 30, 'buffer_minutes' => 15]);
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T10:00:00Z'))->assertCreated();

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T11:00:00Z'))->assertStatus(409);
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T11:30:00Z'))->assertCreated();
    }

    #[Test]
    public function times_that_are_never_bookable_return_422(): void
    {
        [, $service] = $this->salon();

        foreach ([
            '2026-03-01T10:00:00Z', // Sunday: closed
            '2026-03-02T07:00:00Z', // before opening (and in the past)
            '2026-03-02T10:15:00Z', // off the slot grid
            '2026-03-02T16:30:00Z', // would run past closing
            '2026-05-04T10:00:00Z', // beyond the 30-day booking window
        ] as $start) {
            $this->postJson('/api/v1/bookings', $this->bookingPayload($service, $start))
                ->assertStatus(422)
                ->assertJsonPath('title', 'Slot not bookable');
        }

        $this->assertDatabaseCount('bookings', 0);
    }

    #[Test]
    public function offsets_are_honoured_in_start_at(): void
    {
        [, $service] = $this->salon();

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T12:00:00+02:00'))
            ->assertCreated()
            ->assertJsonPath('data.start_at', '2026-03-02T10:00:00Z');
    }

    #[Test]
    public function validation_errors_are_problem_details(): void
    {
        [, $service] = $this->salon();

        $this->postJson('/api/v1/bookings', ['service_id' => $service->id, 'start_at' => '2026-03-02 10:00', 'customer_email' => 'nope'])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', url('/problems/validation-failed'))
            ->assertJsonValidationErrors(['start_at', 'customer_name', 'customer_email']);
    }

    #[Test]
    public function any_free_staff_member_is_assigned_when_none_is_requested(): void
    {
        [, $service, [$amara, $jonas]] = $this->salon(['Amara', 'Jonas']);

        $first = $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertCreated();
        $second = $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertCreated();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertStatus(409);

        $this->assertSame($amara->id, $first->json('data.staff_member.id'));
        $this->assertSame($jonas->id, $second->json('data.staff_member.id'));
    }

    #[Test]
    public function a_requested_staff_member_must_perform_the_service(): void
    {
        [$business, $service, [$amara]] = $this->salon(['Amara']);
        $outsider = StaffMember::factory()->for($business)->create();

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, overrides: ['staff_member_id' => $outsider->id]))
            ->assertStatus(422);
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, overrides: ['staff_member_id' => $amara->id]))
            ->assertCreated()
            ->assertJsonPath('data.staff_member.name', 'Amara');
    }

    #[Test]
    public function a_cancelled_slot_can_be_booked_again(): void
    {
        [, $service] = $this->salon();
        $token = $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->json('data.cancellation_token');

        $this->postJson("/api/v1/bookings/manage/{$token}/cancel")->assertOk();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service))->assertCreated();

        $this->assertSame(1, Booking::query()->active()->count());
    }

    #[Test]
    public function the_database_rejects_a_second_active_booking_for_the_same_lane_and_start(): void
    {
        // Proves the last line of defence works even if application checks were bypassed.
        [$business, $service] = $this->salon();
        $row = [
            'business_id' => $business->id, 'service_id' => $service->id, 'staff_member_id' => null,
            'customer_name' => 'A', 'customer_email' => 'a@example.com',
            'start_at' => '2026-03-02 10:00:00', 'end_at' => '2026-03-02 11:00:00',
            'status' => BookingStatus::Confirmed->value,
        ];
        Booking::query()->insert($row + ['cancellation_token' => Str::random(48)]);

        $this->expectException(UniqueConstraintViolationException::class);
        Booking::query()->insert($row + ['cancellation_token' => Str::random(48)]);
    }

    #[Test]
    public function the_unique_index_ignores_cancelled_bookings(): void
    {
        [$business, $service] = $this->salon();
        $start = CarbonImmutable::parse('2026-03-02 10:00');
        Booking::factory()->for($service)->at($start)->cancelled()->create(['business_id' => $business->id]);
        Booking::factory()->for($service)->at($start)->cancelled()->create(['business_id' => $business->id]);
        Booking::factory()->for($service)->at($start)->create(['business_id' => $business->id]);

        $this->assertDatabaseCount('bookings', 3);
    }

    #[Test]
    public function public_booking_is_rate_limited(): void
    {
        config(['slotbook.booking_rate_limit' => 2]);
        [, $service] = $this->salon();

        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T10:00:00Z'))->assertCreated();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T11:00:00Z'))->assertCreated();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T12:00:00Z'))
            ->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertHeader('Retry-After');
    }
}
