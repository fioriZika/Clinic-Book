<?php

declare(strict_types=1);

namespace App\Repository\Sqlite;

use App\Domain\Doctor;
use App\Repository\DoctorRepository;
use PDO;

final class SqliteDoctorRepository implements DoctorRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(int $id): ?Doctor
    {
        $statement = $this->pdo->prepare('SELECT id, name, specialty FROM doctors WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return new Doctor((int) $row['id'], $row['name'], $row['specialty']);
    }
}
