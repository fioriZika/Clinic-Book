<?php

declare(strict_types=1);

namespace App\Repository\InMemory;

use App\Domain\Patient;
use App\Repository\PatientRepository;

final class InMemoryPatientRepository implements PatientRepository
{
    /** @param Patient[] $patients */
    public function __construct(private array $patients = [])
    {
    }

    public function find(int $id): ?Patient
    {
        return $this->patients[$id] ?? null;
    }

    public function add(Patient $patient): void
    {
        $this->patients[$patient->id] = $patient;
    }
}
