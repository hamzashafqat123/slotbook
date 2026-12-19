<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Availability\AvailabilityService;
use App\Domain\Availability\Interval;
use App\Domain\Availability\Schedule;
use App\Domain\Availability\Slot;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AvailabilityServiceTest extends TestCase
{
    private AvailabilityService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AvailabilityService;
        // Fixed clock: Monday 2 March 2026, 06:00 UTC (= 06:00 in London, GMT).
        CarbonImmutable::setTestNow('2026-03-02 06:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function schedule(
        array $hours = [1 => ['09:00', '12:00']],
        int $slot = 60,
        int $buffer = 0,
        int $window = 30,
        string $tz = 'UTC',
    ): Schedule {
        return new Schedule($tz, $hours, $slot, $buffer, $window);
    }

    private function utc(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'UTC');
    }

    /** @param list<Slot> $slots @return list<string> */
    private function starts(array $slots, string $tz = 'UTC', string $format = 'Y-m-d H:i'): array
    {
        return array_map(fn (Slot $s) => $s->start->setTimezone($tz)->format($format), $slots);
    }

    #[Test]
    public function it_generates_slots_on_the_slot_grid_within_opening_hours(): void
    {
        $slots = $this->service->slots($this->schedule(), 60, '2026-03-02', '2026-03-02', [0 => []], CarbonImmutable::now());

        $this->assertSame(['2026-03-02 09:00', '2026-03-02 10:00', '2026-03-02 11:00'], $this->starts($slots));
        $this->assertSame('2026-03-02 10:00', $slots[0]->end->format('Y-m-d H:i'));
        $this->assertSame([0], $slots[0]->resourceIds);
    }

    #[Test]
    public function a_service_longer_than_the_slot_length_must_still_finish_before_closing(): void
    {
        $slots = $this->service->slots($this->schedule(slot: 30), 90, '2026-03-02', '2026-03-02', [0 => []], CarbonImmutable::now());

        $this->assertSame(
            ['2026-03-02 09:00', '2026-03-02 09:30', '2026-03-02 10:00', '2026-03-02 10:30'],
            $this->starts($slots),
        );
    }

    #[Test]
    public function closed_days_have_no_slots(): void
    {
        // Open Monday only; Tuesday 3 March to Sunday 8 March are closed.
        $slots = $this->service->slots($this->schedule(), 60, '2026-03-03', '2026-03-08', [0 => []], CarbonImmutable::now());

        $this->assertSame([], $slots);
    }

    #[Test]
    public function past_slots_and_a_slot_starting_right_now_are_excluded(): void
    {
        $now = $this->utc('2026-03-02 10:00');

        $slots = $this->service->slots($this->schedule(), 60, '2026-03-02', '2026-03-02', [0 => []], $now);

        $this->assertSame(['2026-03-02 11:00'], $this->starts($slots));
    }

    #[Test]
    public function dates_entirely_in_the_past_return_nothing(): void
    {
        $slots = $this->service->slots($this->schedule(), 60, '2026-02-23', '2026-02-23', [0 => []], CarbonImmutable::now());

        $this->assertSame([], $slots);
    }

    #[Test]
    public function slots_overlapping_an_existing_booking_are_excluded(): void
    {
        $busy = [new Interval($this->utc('2026-03-02 10:00'), $this->utc('2026-03-02 11:00'))];

        $slots = $this->service->slots($this->schedule(), 60, '2026-03-02', '2026-03-02', [0 => $busy], CarbonImmutable::now());

        $this->assertSame(['2026-03-02 09:00', '2026-03-02 11:00'], $this->starts($slots));
    }

    #[Test]
    public function back_to_back_bookings_are_allowed_without_a_buffer(): void
    {
        $busy = [new Interval($this->utc('2026-03-02 09:30'), $this->utc('2026-03-02 10:00'))];

        $slots = $this->service->slots($this->schedule(slot: 30), 30, '2026-03-02', '2026-03-02', [0 => $busy], CarbonImmutable::now());

        $this->assertContains('2026-03-02 09:00', $this->starts($slots));
        $this->assertContains('2026-03-02 10:00', $this->starts($slots));
        $this->assertNotContains('2026-03-02 09:30', $this->starts($slots));
    }

    #[Test]
    public function the_buffer_keeps_time_clear_before_and_after_existing_bookings(): void
    {
        $busy = [new Interval($this->utc('2026-03-02 10:00'), $this->utc('2026-03-02 10:30'))];

        $slots = $this->service->slots(
            $this->schedule(hours: [1 => ['09:00', '12:00']], slot: 30, buffer: 15),
            30, '2026-03-02', '2026-03-02', [0 => $busy], CarbonImmutable::now(),
        );

        // 09:30 would end at 10:00 with no gap; 10:30 would start with no gap.
        $this->assertSame(['2026-03-02 09:00', '2026-03-02 11:00', '2026-03-02 11:30'], $this->starts($slots));
    }

    #[Test]
    public function the_booking_window_limits_how_far_ahead_slots_are_offered(): void
    {
        $slots = $this->service->slots(
            $this->schedule(hours: array_fill_keys(range(1, 7), ['09:00', '10:00']), window: 2),
            60, '2026-03-02', '2026-03-20', [0 => []], CarbonImmutable::now(),
        );

        $this->assertSame(['2026-03-02 09:00', '2026-03-03 09:00', '2026-03-04 09:00'], $this->starts($slots));
    }

    #[Test]
    public function local_opening_hours_shift_in_utc_after_spring_forward(): void
    {
        // UK clocks go forward on Sunday 29 March 2026.
        $schedule = $this->schedule(hours: array_fill_keys(range(1, 7), ['09:00', '10:00']), tz: 'Europe/London');

        $slots = $this->service->slots($schedule, 60, '2026-03-28', '2026-03-30', [0 => []], CarbonImmutable::now());

        $this->assertSame(['2026-03-28 09:00', '2026-03-29 08:00', '2026-03-30 08:00'], $this->starts($slots));
        $this->assertSame(['09:00', '09:00', '09:00'], $this->starts($slots, 'Europe/London', 'H:i'));
    }

    #[Test]
    public function local_opening_hours_shift_in_utc_after_fall_back(): void
    {
        // UK clocks go back on Sunday 25 October 2026.
        $schedule = $this->schedule(hours: array_fill_keys(range(1, 7), ['09:00', '10:00']), tz: 'Europe/London', window: 365);

        $slots = $this->service->slots($schedule, 60, '2026-10-24', '2026-10-25', [0 => []], CarbonImmutable::now());

        $this->assertSame(['2026-10-24 08:00', '2026-10-25 09:00'], $this->starts($slots));
    }

    #[Test]
    public function a_dst_jump_inside_opening_hours_produces_no_nonexistent_or_duplicate_times(): void
    {
        // Open 00:00-04:00 local on spring-forward night: 01:00-02:00 does not exist,
        // so only three real hours are available.
        $schedule = $this->schedule(hours: [7 => ['00:00', '04:00']], tz: 'Europe/London');

        $slots = $this->service->slots($schedule, 60, '2026-03-29', '2026-03-29', [0 => []], CarbonImmutable::now());

        $this->assertSame(['00:00', '02:00', '03:00'], $this->starts($slots, 'Europe/London', 'H:i'));
        $this->assertSame(['2026-03-29 00:00', '2026-03-29 01:00', '2026-03-29 02:00'], $this->starts($slots));
    }

    #[Test]
    public function local_dates_ahead_of_utc_map_to_the_previous_utc_day(): void
    {
        // Auckland is UTC+13 in March: 09:00 local on 3 March is 20:00 UTC on 2 March.
        $schedule = $this->schedule(hours: [2 => ['09:00', '10:00']], tz: 'Pacific/Auckland');

        $slots = $this->service->slots($schedule, 60, '2026-03-03', '2026-03-03', [0 => []], CarbonImmutable::now());

        $this->assertSame(['2026-03-02 20:00'], $this->starts($slots));
    }

    #[Test]
    public function today_is_evaluated_in_the_business_timezone(): void
    {
        // 23:30 UTC on 2 March is already 12:30 on 3 March in Auckland, so the
        // 09:00 slot on the 3rd is in the past.
        $schedule = $this->schedule(hours: [2 => ['09:00', '14:00']], tz: 'Pacific/Auckland');

        $slots = $this->service->slots($schedule, 60, '2026-03-03', '2026-03-03', [0 => []], $this->utc('2026-03-02 23:30'));

        $this->assertSame(['13:00'], $this->starts($slots, 'Pacific/Auckland', 'H:i'));
    }

    #[Test]
    public function a_slot_is_offered_if_any_resource_is_free_and_lists_the_free_ones(): void
    {
        $busy = [
            7 => [new Interval($this->utc('2026-03-02 09:00'), $this->utc('2026-03-02 10:00'))],
            8 => [],
        ];

        $slots = $this->service->slots($this->schedule(), 60, '2026-03-02', '2026-03-02', $busy, CarbonImmutable::now());

        $this->assertSame([8], $slots[0]->resourceIds);
        $this->assertSame([7, 8], $slots[1]->resourceIds);
    }

    #[Test]
    public function is_available_only_accepts_starts_on_the_slot_grid(): void
    {
        $schedule = $this->schedule();
        $now = CarbonImmutable::now();

        $this->assertTrue($this->service->isAvailable($schedule, 60, $this->utc('2026-03-02 10:00'), 0, [], $now));
        $this->assertFalse($this->service->isAvailable($schedule, 60, $this->utc('2026-03-02 10:15'), 0, [], $now));
        $this->assertFalse($this->service->isAvailable($schedule, 60, $this->utc('2026-03-03 10:00'), 0, [], $now));
    }

    #[Test]
    public function it_rejects_inverted_or_oversized_ranges(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->slots($this->schedule(), 60, '2026-03-10', '2026-03-01', [0 => []], CarbonImmutable::now());
    }

    #[Test]
    public function it_rejects_ranges_longer_than_the_maximum(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->slots($this->schedule(), 60, '2026-03-01', '2026-04-15', [0 => []], CarbonImmutable::now());
    }

    #[Test]
    public function schedules_validate_their_inputs(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Schedule('Mars/Olympus', [1 => ['09:00', '17:00']], 30);
    }

    #[Test]
    public function schedules_reject_hours_that_close_before_they_open(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Schedule('UTC', [1 => ['17:00', '09:00']], 30);
    }
}
