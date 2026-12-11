<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

final class BookingRefused extends RuntimeException
{
    private function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function doctorNotFound(): self
    {
        return new self('doctor_not_found', 'doctor not found');
    }

    public static function patientNotFound(): self
    {
        return new self('patient_not_found', 'patient not found');
    }

    public static function slotNotAvailable(): self
    {
        return new self('slot_not_available', 'slot not available');
    }

    public static function slotTaken(): self
    {
        return new self('slot_taken', 'slot no longer available');
    }

    public static function patientLimitReached(): self
    {
        return new self('patient_limit', 'maximum of 2 future appointments');
    }

    public static function patientOverlap(): self
    {
        return new self('overlap', 'you already have an appointment at this time');
    }

    public static function noShowRestriction(): self
    {
        return new self('no_show', 'please call reception');
    }
}
