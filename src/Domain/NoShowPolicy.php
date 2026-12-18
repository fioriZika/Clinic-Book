<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Strategy: decides whether a patient is blocked from booking online (FR-09).
 */
interface NoShowPolicy
{
    public function blocksOnlineBooking(int $patientId, DateTimeImmutable $now): bool;
}
