<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Observer: notified when an appointment is booked (see Week 7 patterns).
 */
interface AppointmentBookedListener
{
    public function appointmentBooked(Appointment $appointment): void;
}
