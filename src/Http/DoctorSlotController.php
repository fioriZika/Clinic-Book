<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\BookingRefused;
use App\Domain\ClinicTime;
use App\Service\BookingService;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class DoctorSlotController
{
    public function __construct(private readonly BookingService $booking)
    {
    }

    public function __invoke(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args,
    ): ResponseInterface {
        $doctorId = (int) $args['doctorId'];
        $dateString = (string) ($request->getQueryParams()['date'] ?? '');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateString, ClinicTime::zone());

        if ($date === false || $date->format('Y-m-d') !== $dateString) {
            return Json::error($response, 'date must be YYYY-MM-DD', 422);
        }

        try {
            $slots = $this->booking->freeSlots($doctorId, $date);
        } catch (BookingRefused $exception) {
            return Json::error($response, $exception->getMessage(), 404);
        }

        return Json::write($response, [
            'doctorId' => $doctorId,
            'date' => $dateString,
            'slots' => array_map(
                static fn ($slot): array => $slot->toArray(),
                $slots,
            ),
        ]);
    }
}
