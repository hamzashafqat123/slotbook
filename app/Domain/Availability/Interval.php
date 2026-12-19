<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A half-open time range [start, end) in absolute (UTC) time.
 */
final readonly class Interval
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {
        if ($end <= $start) {
            throw new InvalidArgumentException('Interval end must be after its start.');
        }
    }

    public function overlaps(self $other): bool
    {
        return $this->start < $other->end && $other->start < $this->end;
    }

    /** Grow the interval by the given minutes on both sides. */
    public function expand(int $minutes): self
    {
        if ($minutes === 0) {
            return $this;
        }

        return new self($this->start->subMinutes($minutes), $this->end->addMinutes($minutes));
    }
}
