<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\BookingReminder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

#[Signature('bookings:send-reminders')]
#[Description('Queue reminder emails for confirmed bookings starting within the reminder window (default 24h).')]
class SendBookingReminders extends Command
{
    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $until = $now->addHours((int) config('slotbook.reminder_hours_before'));
        $sent = 0;

        Booking::query()
            ->where('status', BookingStatus::Confirmed->value)
            ->whereNull('reminder_sent_at')
            ->where('start_at', '>', $now)
            ->where('start_at', '<=', $until)
            ->orderBy('id')
            ->chunkById(200, function ($bookings) use ($now, &$sent): void {
                foreach ($bookings as $booking) {
                    // Claim the row atomically so overlapping scheduler runs on
                    // several servers can never send the same reminder twice.
                    $claimed = Booking::query()
                        ->whereKey($booking->id)
                        ->whereNull('reminder_sent_at')
                        ->update(['reminder_sent_at' => $now]);

                    if ($claimed === 1) {
                        Notification::route('mail', [$booking->customer_email => $booking->customer_name])
                            ->notify(new BookingReminder($booking));
                        $sent++;
                    }
                }
            });

        $this->info("Queued {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
