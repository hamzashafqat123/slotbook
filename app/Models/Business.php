<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Availability\Schedule;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $timezone
 * @property string $currency
 * @property int $slot_length_minutes
 * @property int $buffer_minutes
 * @property int $booking_window_days
 * @property bool $auto_confirm
 */
#[Fillable(['name', 'slug', 'timezone', 'currency', 'slot_length_minutes', 'buffer_minutes', 'booking_window_days', 'auto_confirm'])]
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'slot_length_minutes' => 'integer',
            'buffer_minutes' => 'integer',
            'booking_window_days' => 'integer',
            'auto_confirm' => 'boolean',
        ];
    }

    /** @return HasMany<OpeningHour, $this> */
    public function openingHours(): HasMany
    {
        return $this->hasMany(OpeningHour::class)->orderBy('weekday');
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** @return HasMany<StaffMember, $this> */
    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Map the persisted settings onto the framework-free domain object. */
    public function toSchedule(): Schedule
    {
        $hours = [];
        foreach ($this->openingHours as $row) {
            $hours[$row->weekday] = [$row->opens_at, $row->closes_at];
        }

        return new Schedule(
            timezone: $this->timezone,
            openingHours: $hours,
            slotLengthMinutes: $this->slot_length_minutes,
            bufferMinutes: $this->buffer_minutes,
            bookingWindowDays: $this->booking_window_days,
        );
    }
}
