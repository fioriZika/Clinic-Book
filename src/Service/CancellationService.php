<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Appointment;
use App\Domain\AppointmentStatus;
use App\Domain\CancellationRefused;
use App\Domain\Role;
use App\Repository\AppointmentRepository;

final class CancellationService
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly Clock $clock,
    ) {
    }

    public function cancel(CancellationCommand $command): Appointment
    {
        $appointment = $this->appointments->findById($command->appointmentId);
        if ($appointment === null) {
            throw CancellationRefused::notFound();
        }

        if ($appointment->status === AppointmentStatus::CANCELLED) {
            throw CancellationRefused::alreadyCancelled();
        }

        if ($appointment->status !== AppointmentStatus::BOOKED) {
            throw CancellationRefused::notCancellable();
        }

        $now = $this->clock->now()->setTimezone($appointment->start->getTimezone());
        $start = $appointment->start;

        if ($start <= $now) {
            throw CancellationRefused::notCancellable();
        }

        if ($command->actorRole === Role::PATIENT) {
            if ($command->actorUserId !== $appointment->patientId) {
                throw CancellationRefused::forbidden();
            }

            $deadline = $start->modify('-24 hours');
            if ($now > $deadline) {
                throw CancellationRefused::tooLateForPatient();
            }
        } elseif ($command->actorRole === Role::RECEPTIONIST) {
            // Receptionists may cancel future BOOKED appointments regardless of the 24-hour deadline.
        } else {
            throw CancellationRefused::forbidden();
        }

        $cancelled = $this->appointments->cancelBooked($appointment->id ?? 0);
        if ($cancelled === null) {
            $fresh = $this->appointments->findById($command->appointmentId);
            if ($fresh === null) {
                throw CancellationRefused::notFound();
            }
            if ($fresh->status === AppointmentStatus::CANCELLED) {
                throw CancellationRefused::alreadyCancelled();
            }
            throw CancellationRefused::notCancellable();
        }

        return $cancelled;
    }
}
