<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;

/** Validated input for creating a booking. */
final readonly class NewBooking
{
    public function __construct(
        public int $serviceId,
        public ?int $staffMemberId,
        public CarbonImmutable $startAt,
        public string $customerName,
        public string $customerEmail,
        public ?string $customerPhone,
    ) {}
}
