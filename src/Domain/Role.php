<?php

declare(strict_types=1);

namespace App\Domain;

enum Role: string
{
    case PATIENT = 'patient';
    case RECEPTIONIST = 'receptionist';
    case DOCTOR = 'doctor';
    case MANAGER = 'manager';
}
