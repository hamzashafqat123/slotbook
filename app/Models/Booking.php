<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Availability\Interval;
use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $business_id
 * @property int $service_id
 * @property int|null $staff_member_id
 * @property string $customer_name
 * @property string $customer_email
 * @property string|null $customer_phone
 * @property CarbonImmutable $start_at UTC
 * @property CarbonImmutable $end_at UTC
 * @property BookingStatus $status
 * @property string $cancellation_token
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $reminder_sent_at
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'business_id', 'service_id', 'staff_member_id', 'customer_name', 'customer_email', 'customer_phone',
    'start_at', 'end_at', 'status', 'cancellation_token', 'cancelled_at', 'reminder_sent_at',
])]
#[Hidden(['cancellation_token'])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'start_at' => 'immutable_datetime',
            'end_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'reminder_sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'status' => BookingStatus::class,
        ];
    }

    /** @param Builder<Booking> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', BookingStatus::active());
    }

    /**
     * Active bookings in the same staff lane that overlap [from, to).
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeInLaneOverlapping(Builder $query, int $businessId, ?int $staffMemberId, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $query->where('business_id', $businessId)
            ->when(
                $staffMemberId === null,
                fn (Builder $q) => $q->whereNull('staff_member_id'),
                fn (Builder $q) => $q->where('staff_member_id', $staffMemberId),
            )
            ->whereIn('status', BookingStatus::active())
            ->where('start_at', '<', $to)
            ->where('end_at', '>', $from);
    }

    public function interval(): Interval
    {
        return new Interval($this->start_at, $this->end_at);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<StaffMember, $this> */
    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }
}
