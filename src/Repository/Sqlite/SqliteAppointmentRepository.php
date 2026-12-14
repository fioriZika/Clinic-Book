<?php

declare(strict_types=1);

namespace App\Repository\Sqlite;

use App\Domain\Appointment;
use App\Domain\AppointmentStatus;
use App\Domain\BlockedPeriod;
use App\Domain\BookingRefused;
use App\Domain\ClinicTime;
use App\Repository\AppointmentRepository;
use DateTimeImmutable;
use PDO;
use PDOException;

final class SqliteAppointmentRepository implements AppointmentRepository
{
    private const FORMAT = 'Y-m-d H:i:s';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(int $appointmentId): ?Appointment
    {
        $statement = $this->pdo->prepare('SELECT * FROM appointments WHERE id = ? LIMIT 1');
        $statement->execute([$appointmentId]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByDoctorAndStart(int $doctorId, DateTimeImmutable $start): ?Appointment
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM appointments
             WHERE doctor_id = ? AND start_at = ? AND status = ?
             LIMIT 1'
        );
        $statement->execute([$doctorId, $this->format($start), AppointmentStatus::BOOKED->value]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    public function occupiedStarts(int $doctorId, DateTimeImmutable $day): array
    {
        [$from, $to] = $this->dayRange($day);

        $statement = $this->pdo->prepare(
            'SELECT start_at FROM appointments
             WHERE doctor_id = ? AND status = ? AND start_at >= ? AND start_at < ?
             ORDER BY start_at'
        );
        $statement->execute([$doctorId, AppointmentStatus::BOOKED->value, $from, $to]);

        $starts = [];
        foreach ($statement->fetchAll() as $row) {
            $starts[] = $this->parse($row['start_at']);
        }

        return $starts;
    }

    public function blockedPeriods(int $doctorId, DateTimeImmutable $day): array
    {
        [$from, $to] = $this->dayRange($day);

        $statement = $this->pdo->prepare(
            'SELECT start_at, end_at, reason FROM blocked_periods
             WHERE doctor_id = ? AND end_at > ? AND start_at < ?
             ORDER BY start_at'
        );
        $statement->execute([$doctorId, $from, $to]);

        $periods = [];
        foreach ($statement->fetchAll() as $row) {
            $periods[] = new BlockedPeriod(
                $this->parse($row['start_at']),
                $this->parse($row['end_at']),
                $row['reason'],
            );
        }

        return $periods;
    }

    public function patientHasOverlap(int $patientId, DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM appointments
             WHERE patient_id = ? AND status = ? AND start_at < ? AND end_at > ?
             LIMIT 1'
        );
        $statement->execute([
            $patientId,
            AppointmentStatus::BOOKED->value,
            $this->format($end),
            $this->format($start),
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function countFutureBooked(int $patientId, DateTimeImmutable $now): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM appointments
             WHERE patient_id = ? AND status = ? AND start_at > ?'
        );
        $statement->execute([$patientId, AppointmentStatus::BOOKED->value, $this->format($now)]);

        return (int) $statement->fetchColumn();
    }

    public function countNoShowsSince(int $patientId, DateTimeImmutable $since): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM appointments
             WHERE patient_id = ? AND status = ? AND start_at >= ?'
        );
        $statement->execute([$patientId, AppointmentStatus::NO_SHOW->value, $this->format($since)]);

        return (int) $statement->fetchColumn();
    }

    public function save(Appointment $appointment): Appointment
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO appointments (doctor_id, patient_id, start_at, end_at, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );

        try {
            $statement->execute([
                $appointment->doctorId,
                $appointment->patientId,
                $this->format($appointment->start),
                $this->format($appointment->end),
                $appointment->status->value,
                $this->format(ClinicTime::now()),
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw BookingRefused::slotTaken();
            }

            throw $exception;
        }

        return new Appointment(
            (int) $this->pdo->lastInsertId(),
            $appointment->doctorId,
            $appointment->patientId,
            $appointment->start,
            $appointment->end,
            $appointment->status,
        );
    }

    public function cancelBooked(int $appointmentId): ?Appointment
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'UPDATE appointments SET status = ? WHERE id = ? AND status = ?'
            );
            $statement->execute([
                AppointmentStatus::CANCELLED->value,
                $appointmentId,
                AppointmentStatus::BOOKED->value,
            ]);

            $updated = $statement->rowCount() > 0;
            $appointment = $this->findById($appointmentId);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        if (!$updated) {
            return null;
        }

        return $appointment;
    }

    public function listForDemonstration(): array
    {
        $statement = $this->pdo->query(
            'SELECT * FROM appointments ORDER BY start_at, id'
        );

        $appointments = [];
        foreach ($statement === false ? [] : $statement->fetchAll() as $row) {
            $appointments[] = $this->hydrate($row);
        }

        return $appointments;
    }

    private function hydrate(array $row): Appointment
    {
        return new Appointment(
            (int) $row['id'],
            (int) $row['doctor_id'],
            (int) $row['patient_id'],
            $this->parse($row['start_at']),
            $this->parse($row['end_at']),
            AppointmentStatus::from($row['status']),
        );
    }

    private function format(DateTimeImmutable $value): string
    {
        return $value->setTimezone(ClinicTime::zone())->format(self::FORMAT);
    }

    private function parse(string $value): DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat(self::FORMAT, $value, ClinicTime::zone())
            ?: throw new \RuntimeException('Invalid date stored in the database: ' . $value);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function dayRange(DateTimeImmutable $day): array
    {
        return [
            $this->format($day->setTime(0, 0)),
            $this->format($day->modify('+1 day')->setTime(0, 0)),
        ];
    }
}
