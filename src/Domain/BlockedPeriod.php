<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final class BlockedPeriod
{
    public function __construct(
        public readonly DateTimeImmutable $start,
        public readonly DateTimeImmutable $end,
        public readonly string $reason = '',
    ) {
    }

    public function overlaps(TimeSlot $slot): bool
    {
        return $this->start < $slot->end && $this->end > $slot->start;
    }
}
