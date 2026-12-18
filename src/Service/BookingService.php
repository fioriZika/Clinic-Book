<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Appointment;
use App\Domain\AppointmentBookedListener;
use App\Domain\AppointmentStatus;
use App\Domain\BookingRefused;
use App\Domain\ClinicTime;
use App\Domain\NoShowPolicy;
use App\Domain\Role;
use App\Domain\TimeSlot;
use App\Repository\AppointmentRepository;
use App\Repository\DoctorRepository;
use App\Repository\PatientRepository;
use DateTimeImmutable;

final class BookingService
{
    /** @var list<AppointmentBookedListener> */
    private array $listeners = [];

    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly DoctorRepository $doctors,
        private readonly PatientRepository $patients,
        private readonly Clock $clock,
        private readonly NoShowPolicy $noShowPolicy,
    ) {
    }

    public function attach(AppointmentBookedListener $listener): void
    {
        $this->listeners[] = $listener;
    }

    private function notify(Appointment $appointment): void
    {
        foreach ($this->listeners as $listener) {
            $listener->appointmentBooked($appointment);
        }
    }

    /**
     * Free 20-minute slots for one doctor and day (FR-02).
     *
     * @return TimeSlot[]
     */
    public function freeSlots(int $doctorId, DateTimeImmutable $date): array
    {
        if ($this->doctors->find($doctorId) === null) {
            throw BookingRefused::doctorNotFound();
        }

        $now = $this->clock->now();
        $occupied = array_map(
            static fn (DateTimeImmutable $start): int => $start->getTimestamp(),
            $this->appointments->occupiedStarts($doctorId, $date),
        );
        $blocked = $this->appointments->blockedPeriods($doctorId, $date);

        $free = [];
        foreach (TimeSlot::forDay($doctorId, $date) as $slot) {
            if ($slot->start <= $now) {
                continue;
            }

            if (in_array($slot->start->getTimestamp(), $occupied, true)) {
                continue;
            }

            foreach ($blocked as $period) {
                if ($period->overlaps($slot)) {
                    continue 2;
                }
            }

            $free[] = $slot;
        }

        return $free;
    }

    /**
     * Book one free slot for a patient (FR-03), enforcing FR-04, FR-05,
     * FR-09 and FR-17.
     */
    public function book(BookingCommand $command): Appointment
    {
        if ($this->doctors->find($command->doctorId) === null) {
            throw BookingRefused::doctorNotFound();
        }

        if ($this->patients->find($command->patientId) === null) {
            throw BookingRefused::patientNotFound();
        }

        $now = $this->clock->now();
        $start = $command->start->setTimezone(ClinicTime::zone());
        $end = $start->modify('+20 minutes');
        $slot = new TimeSlot($command->doctorId, $start, $end);

        if (!$this->isBookableSlot($command->doctorId, $slot, $now)) {
            throw BookingRefused::slotNotAvailable();
        }

        foreach ($this->appointments->blockedPeriods($command->doctorId, $start) as $period) {
            if ($period->overlaps($slot)) {
                throw BookingRefused::slotNotAvailable();
            }
        }

        if ($this->appointments->findByDoctorAndStart($command->doctorId, $start) !== null) {
            throw BookingRefused::slotTaken();
        }

        if ($this->appointments->countFutureBooked($command->patientId, $now) >= 2) {
            throw BookingRefused::patientLimitReached();
        }

        if ($this->appointments->patientHasOverlap($command->patientId, $start, $end)) {
            throw BookingRefused::patientOverlap();
        }

        if (
            $command->actorRole === Role::PATIENT
            && $this->noShowPolicy->blocksOnlineBooking($command->patientId, $now)
        ) {
            throw BookingRefused::noShowRestriction();
        }

        $saved = $this->appointments->save(
            new Appointment(
                null,
                $command->doctorId,
                $command->patientId,
                $start,
                $end,
                AppointmentStatus::BOOKED,
            ),
        );

        $this->notify($saved);

        return $saved;
    }

    private function isBookableSlot(int $doctorId, TimeSlot $slot, DateTimeImmutable $now): bool
    {
        if ($slot->start <= $now) {
            return false;
        }

        foreach (TimeSlot::forDay($doctorId, $slot->start) as $candidate) {
            if ($candidate->start->getTimestamp() === $slot->start->getTimestamp()) {
                return true;
            }
        }

        return false;
    }
}
