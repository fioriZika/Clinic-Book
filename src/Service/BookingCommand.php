<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Role;
use DateTimeImmutable;

final class BookingCommand
{
    public function __construct(
        public readonly int $patientId,
        public readonly int $doctorId,
        public readonly DateTimeImmutable $start,
        public readonly Role $actorRole,
    ) {
    }
}
