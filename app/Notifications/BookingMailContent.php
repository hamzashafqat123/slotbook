<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Messages\MailMessage;

trait BookingMailContent
{
    protected function bookingMail(Booking $booking, string $subject, string $intro): MailMessage
    {
        $booking->loadMissing('business', 'service', 'staffMember');
        $local = $booking->start_at->setTimezone($booking->business->timezone);

        $mail = (new MailMessage)
            ->subject($subject.' - '.$booking->business->name)
            ->greeting('Hi '.$booking->customer_name.',')
            ->line($intro)
            ->line('Service: '.$booking->service->name)
            ->line('When: '.$local->format('l j F Y, H:i').' ('.$booking->business->timezone.')');

        if ($booking->staffMember !== null) {
            $mail->line('With: '.$booking->staffMember->name);
        }

        return $mail
            ->action('Manage or cancel', self::cancellationUrl($booking))
            ->line('If you cannot make it, please cancel so someone else can have the slot.');
    }

    /** The link carries the booking's unguessable cancellation token. */
    public static function cancellationUrl(Booking $booking): string
    {
        return url('/').'?cancel='.urlencode($booking->cancellation_token);
    }
}
