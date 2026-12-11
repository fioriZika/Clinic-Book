<?php

declare(strict_types=1);

namespace App\Domain;

enum AppointmentStatus: string
{
    case BOOKED = 'BOOKED';
    case CANCELLED = 'CANCELLED';
    case ATTENDED = 'ATTENDED';
    case NO_SHOW = 'NO_SHOW';
}
