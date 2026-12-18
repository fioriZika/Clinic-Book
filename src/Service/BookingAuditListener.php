<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Appointment;
use App\Domain\AppointmentBookedListener;
use Closure;

/**
 * Concrete Observer: writes one line whenever an appointment is booked.
 * The service does not know where the line goes — the composition root decides.
 */
final class BookingAuditListener implements AppointmentBookedListener
{
    public function __construct(private readonly Closure $log)
    {
    }

    public function appointmentBooked(Appointment $appointment): void
    {
        ($this->log)(sprintf(
            'BOOKED appointment %d: doctor %d, patient %d at %s',
            $appointment->id,
            $appointment->doctorId,
            $appointment->patientId,
            $appointment->start->format(DATE_ATOM),
        ));
    }
}
