<?php

declare(strict_types=1);

namespace App\Repository\InMemory;

use App\Domain\Doctor;
use App\Repository\DoctorRepository;

final class InMemoryDoctorRepository implements DoctorRepository
{
    /** @param Doctor[] $doctors */
    public function __construct(private array $doctors = [])
    {
    }

    public function find(int $id): ?Doctor
    {
        return $this->doctors[$id] ?? null;
    }

    public function add(Doctor $doctor): void
    {
        $this->doctors[$doctor->id] = $doctor;
    }
}
