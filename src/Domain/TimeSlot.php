<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeInterface;

final class TimeSlot
{
    public function __construct(
        public readonly int $doctorId,
        public readonly DateTimeImmutable $start,
        public readonly DateTimeImmutable $end,
    ) {
    }

    /**
     * 20-minute slots from 08:00 to 16:00, Monday to Friday (FR-02).
     *
     * @return self[]
     */
    public static function forDay(int $doctorId, DateTimeImmutable $day): array
    {
        if ((int) $day->format('N') > 5) {
            return [];
        }

        $slots = [];
        $cursor = $day->setTime(8, 0);
        $closes = $day->setTime(16, 0);

        while ($cursor < $closes) {
            $end = $cursor->modify('+20 minutes');
            $slots[] = new self($doctorId, $cursor, $end);
            $cursor = $end;
        }

        return $slots;
    }

    public function toArray(): array
    {
        return [
            'start' => $this->start->format(DateTimeInterface::ATOM),
            'end' => $this->end->format(DateTimeInterface::ATOM),
        ];
    }
}
