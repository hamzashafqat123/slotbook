<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent on the queue once the booking transaction has committed. */
class BookingConfirmation extends Notification implements ShouldQueue
{
    use BookingMailContent, Queueable;

    public function __construct(public Booking $booking)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pending = $this->booking->status === BookingStatus::Pending;

        return $this->bookingMail(
            $this->booking,
            subject: $pending ? 'We received your booking request' : 'Your booking is confirmed',
            intro: $pending
                ? 'Thanks! Your request is waiting for the salon to confirm it.'
                : 'Your appointment is confirmed. We look forward to seeing you.',
        );
    }
}
