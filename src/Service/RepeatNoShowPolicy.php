<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\NoShowPolicy;
use App\Repository\AppointmentRepository;
use DateTimeImmutable;

/**
 * FR-09: 3 or more no-shows in the last 90 days blocks online booking.
 */
final class RepeatNoShowPolicy implements NoShowPolicy
{
    public function __construct(private readonly AppointmentRepository $appointments)
    {
    }

    public function blocksOnlineBooking(int $patientId, DateTimeImmutable $now): bool
    {
        return $this->appointments->countNoShowsSince($patientId, $now->modify('-90 days')) >= 3;
    }
}
