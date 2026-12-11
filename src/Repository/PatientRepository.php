<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Patient;

interface PatientRepository
{
    public function find(int $id): ?Patient;
}
