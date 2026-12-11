<?php

declare(strict_types=1);

namespace App\Repository\Sqlite;

use App\Domain\Patient;
use App\Repository\PatientRepository;
use PDO;

final class SqlitePatientRepository implements PatientRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(int $id): ?Patient
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, phone, email, date_of_birth FROM patients WHERE id = ?'
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return new Patient(
            (int) $row['id'],
            $row['name'],
            $row['phone'],
            $row['email'],
            $row['date_of_birth'],
        );
    }
}
