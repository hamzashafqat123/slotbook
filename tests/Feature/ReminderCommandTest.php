<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\BookingReminder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReminderCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::NOW));
        Notification::fake();
    }

    private function bookingAt(string $start, array $attributes = []): Booking
    {
        [$business, $service] = $this->salon();

        return Booking::factory()->for($service)->at(CarbonImmutable::parse($start))->create(['business_id' => $business->id] + $attributes);
    }

    #[Test]
    public function it_reminds_confirmed_bookings_in_the_next_24_hours_once(): void
    {
        $soon = $this->bookingAt('2026-03-03 07:59:00');      // 23h59m away
        $later = $this->bookingAt('2026-03-03 08:01:00');     // just over 24h away
        $cancelled = $this->bookingAt('2026-03-02 12:00:00', ['status' => BookingStatus::Cancelled]);
        $pending = $this->bookingAt('2026-03-02 13:00:00', ['status' => BookingStatus::Pending]);
        $past = $this->bookingAt('2026-03-02 07:00:00');

        $this->artisan('bookings:send-reminders')->expectsOutput('Queued 1 reminder(s).')->assertSuccessful();

        Notification::assertSentTimes(BookingReminder::class, 1);
        Notification::assertSentTo(new AnonymousNotifiable, BookingReminder::class, fn (BookingReminder $n) => $n->booking->is($soon));
        $this->assertNotNull($soon->fresh()->reminder_sent_at);
        foreach ([$later, $cancelled, $pending, $past] as $booking) {
            $this->assertNull($booking->fresh()->reminder_sent_at);
        }

        // Running again sends nothing new.
        $this->artisan('bookings:send-reminders')->expectsOutput('Queued 0 reminder(s).');
        Notification::assertSentTimes(BookingReminder::class, 1);
    }

    #[Test]
    public function the_next_run_picks_up_bookings_that_enter_the_window(): void
    {
        $this->bookingAt('2026-03-03 09:00:00');

        $this->artisan('bookings:send-reminders');
        Notification::assertNothingSent();

        $this->travelTo(CarbonImmutable::parse('2026-03-02 09:15:00'));
        $this->artisan('bookings:send-reminders');
        Notification::assertSentTimes(BookingReminder::class, 1);
    }

    #[Test]
    public function short_notice_bookings_do_not_get_a_separate_reminder(): void
    {
        [, $service] = $this->salon();
        $this->postJson('/api/v1/bookings', $this->bookingPayload($service, '2026-03-02T10:00:00Z'))->assertCreated();

        $this->artisan('bookings:send-reminders')->expectsOutput('Queued 0 reminder(s).');
    }

    #[Test]
    public function the_command_is_scheduled(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'bookings:send-reminders'));

        $this->assertCount(1, $events);
        $this->assertSame('*/15 * * * *', $events->first()->expression);
    }

    #[Test]
    public function the_reminder_email_has_the_appointment_and_cancel_link(): void
    {
        $booking = $this->bookingAt('2026-03-03 07:00:00');

        $mail = (new BookingReminder($booking))->toMail(new AnonymousNotifiable);

        $this->assertStringContainsString('Reminder', $mail->subject);
        $this->assertStringContainsString('?cancel='.$booking->cancellation_token, $mail->actionUrl);
    }
}
