<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\BookingRefused;
use App\Domain\ClinicTime;
use App\Domain\Role;
use App\Service\BookingCommand;
use App\Service\BookingService;
use DateTimeImmutable;
use DateTimeInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class AppointmentController
{
    public function __construct(private readonly BookingService $booking)
    {
    }

    public function __invoke(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args,
    ): ResponseInterface {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $doctorId = filter_var($data['doctorId'] ?? null, FILTER_VALIDATE_INT);
        $patientId = filter_var($data['patientId'] ?? null, FILTER_VALIDATE_INT);
        $start = $this->parseStart($data['start'] ?? null);
        $roleValue = $data['actorRole'] ?? 'patient';
        $actorRole = is_string($roleValue) ? Role::tryFrom(strtolower($roleValue)) : null;

        if ($doctorId === false || $doctorId < 1) {
            return Json::error($response, 'doctorId must be a positive integer', 422);
        }

        if ($patientId === false || $patientId < 1) {
            return Json::error($response, 'patientId must be a positive integer', 422);
        }

        if ($start === null) {
            return Json::error($response, 'start must be an ISO 8601 date-time', 422);
        }

        if ($actorRole === null) {
            return Json::error($response, 'actorRole must be patient or receptionist', 422);
        }

        try {
            $appointment = $this->booking->book(
                new BookingCommand($patientId, $doctorId, $start, $actorRole),
            );
        } catch (BookingRefused $exception) {
            return Json::error(
                $response,
                $exception->getMessage(),
                $this->statusFor($exception->reason),
            );
        }

        return Json::write($response, ['appointment' => $appointment->toArray()], 201);
    }

    private function parseStart(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        foreach ([DateTimeInterface::ATOM, 'Y-m-d H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value, ClinicTime::zone());
            if ($date !== false) {
                return $date->setTimezone(ClinicTime::zone());
            }
        }

        return null;
    }

    private function statusFor(string $reason): int
    {
        return match ($reason) {
            'doctor_not_found', 'patient_not_found' => 404,
            'no_show' => 403,
            'slot_taken', 'overlap' => 409,
            default => 422,
        };
    }
}
