<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\ClinicTime;
use DateTimeImmutable;

final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return ClinicTime::now();
    }
}
