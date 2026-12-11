<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeInterface;

final class Appointment
{
    public function __construct(
        public readonly ?int $id,
        public readonly int $doctorId,
        public readonly int $patientId,
        public readonly DateTimeImmutable $start,
        public readonly DateTimeImmutable $end,
        public readonly AppointmentStatus $status,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'doctorId' => $this->doctorId,
            'patientId' => $this->patientId,
            'start' => $this->start->format(DateTimeInterface::ATOM),
            'end' => $this->end->format(DateTimeInterface::ATOM),
            'status' => $this->status->value,
        ];
    }
}
