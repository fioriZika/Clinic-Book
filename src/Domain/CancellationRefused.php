<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

final class CancellationRefused extends RuntimeException
{
    private function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self('appointment_not_found', 'appointment not found');
    }

    public static function forbidden(): self
    {
        return new self('forbidden', 'you cannot cancel this appointment');
    }

    public static function tooLateForPatient(): self
    {
        return new self('too_late', 'please contact reception to cancel this appointment');
    }

    public static function alreadyCancelled(): self
    {
        return new self('already_cancelled', 'this appointment is already cancelled');
    }

    public static function notCancellable(): self
    {
        return new self('not_cancellable', 'this appointment cannot be cancelled');
    }
}
