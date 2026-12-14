<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Doctor;

interface DoctorRepository
{
    public function find(int $id): ?Doctor;
}
