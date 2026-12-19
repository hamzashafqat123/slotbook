<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use Carbon\CarbonImmutable;

/**
 * A bookable slot, in UTC, plus the resources (staff lanes) that are free for it.
 */
final readonly class Slot
{
    /**
     * @param  list<int>  $resourceIds
     */
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public array $resourceIds,
    ) {}
}
