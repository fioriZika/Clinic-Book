<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Appointment;
use App\Domain\BlockedPeriod;
use DateTimeImmutable;

interface AppointmentRepository
{
    public function findById(int $appointmentId): ?Appointment;

    public function findByDoctorAndStart(int $doctorId, DateTimeImmutable $start): ?Appointment;

    /**
     * @return DateTimeImmutable[]
     */
    public function occupiedStarts(int $doctorId, DateTimeImmutable $day): array;

    /**
     * @return BlockedPeriod[]
     */
    public function blockedPeriods(int $doctorId, DateTimeImmutable $day): array;

    public function patientHasOverlap(int $patientId, DateTimeImmutable $start, DateTimeImmutable $end): bool;

    public function countFutureBooked(int $patientId, DateTimeImmutable $now): int;

    public function countNoShowsSince(int $patientId, DateTimeImmutable $since): int;

    public function save(Appointment $appointment): Appointment;

    /**
     * Cancels a BOOKED appointment using a conditional update to avoid racing with other status changes.
     */
    public function cancelBooked(int $appointmentId): ?Appointment;

    /**
     * @return Appointment[]
     */
    public function listForDemonstration(): array;
}
