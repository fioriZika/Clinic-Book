<?php

declare(strict_types=1);

namespace App\Repository\InMemory;

use App\Domain\Appointment;
use App\Domain\AppointmentStatus;
use App\Domain\BlockedPeriod;
use App\Domain\BookingRefused;
use App\Repository\AppointmentRepository;
use DateTimeImmutable;

final class InMemoryAppointmentRepository implements AppointmentRepository
{
    /** @var Appointment[] */
    private array $appointments = [];
    /** @var BlockedPeriod[] */
    private array $blocked = [];
    private int $nextId = 1;

    public function addBlockedPeriod(BlockedPeriod $period): void
    {
        $this->blocked[] = $period;
    }

    public function findByDoctorAndStart(int $doctorId, DateTimeImmutable $start): ?Appointment
    {
        foreach ($this->appointments as $appointment) {
            if (
                $appointment->doctorId === $doctorId
                && $appointment->status === AppointmentStatus::BOOKED
                && $appointment->start->getTimestamp() === $start->getTimestamp()
            ) {
                return $appointment;
            }
        }

        return null;
    }

    public function occupiedStarts(int $doctorId, DateTimeImmutable $day): array
    {
        [$from, $to] = $this->range($day);
        $starts = [];

        foreach ($this->appointments as $appointment) {
            if (
                $appointment->doctorId === $doctorId
                && $appointment->status === AppointmentStatus::BOOKED
                && $appointment->start >= $from
                && $appointment->start < $to
            ) {
                $starts[] = $appointment->start;
            }
        }

        usort($starts, static fn (DateTimeImmutable $a, DateTimeImmutable $b): int => $a <=> $b);

        return $starts;
    }

    public function blockedPeriods(int $doctorId, DateTimeImmutable $day): array
    {
        [$from, $to] = $this->range($day);
        $result = [];

        foreach ($this->blocked as $period) {
            if ($period->end > $from && $period->start < $to) {
                $result[] = $period;
            }
        }

        return $result;
    }

    public function patientHasOverlap(int $patientId, DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        foreach ($this->appointments as $appointment) {
            if (
                $appointment->patientId === $patientId
                && $appointment->status === AppointmentStatus::BOOKED
                && $appointment->start < $end
                && $appointment->end > $start
            ) {
                return true;
            }
        }

        return false;
    }

    public function countFutureBooked(int $patientId, DateTimeImmutable $now): int
    {
        $count = 0;
        foreach ($this->appointments as $appointment) {
            if (
                $appointment->patientId === $patientId
                && $appointment->status === AppointmentStatus::BOOKED
                && $appointment->start > $now
            ) {
                $count++;
            }
        }

        return $count;
    }

    public function countNoShowsSince(int $patientId, DateTimeImmutable $since): int
    {
        $count = 0;
        foreach ($this->appointments as $appointment) {
            if (
                $appointment->patientId === $patientId
                && $appointment->status === AppointmentStatus::NO_SHOW
                && $appointment->start >= $since
            ) {
                $count++;
            }
        }

        return $count;
    }

    public function save(Appointment $appointment): Appointment
    {
        if ($appointment->status === AppointmentStatus::BOOKED
            && $this->findByDoctorAndStart($appointment->doctorId, $appointment->start) !== null) {
            throw BookingRefused::slotTaken();
        }

        $saved = new Appointment(
            $this->nextId++,
            $appointment->doctorId,
            $appointment->patientId,
            $appointment->start,
            $appointment->end,
            $appointment->status,
        );
        $this->appointments[] = $saved;

        return $saved;
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private function range(DateTimeImmutable $day): array
    {
        return [$day->setTime(0, 0), $day->modify('+1 day')->setTime(0, 0)];
    }
}
