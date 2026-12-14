<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\AppointmentStatus;
use App\Domain\CancellationRefused;
use App\Domain\ClinicTime;
use App\Domain\Role;
use App\Repository\Sqlite\SqliteAppointmentRepository;
use App\Service\CancellationCommand;
use App\Service\CancellationService;
use App\Service\FixedClock;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

final class CancellationServiceTest extends TestCase
{
    private PDO $pdo;
    private SqliteAppointmentRepository $appointments;
    private CancellationService $service;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2030-01-07 09:00:00', ClinicTime::zone());
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $schema = file_get_contents(__DIR__ . '/../database/schema.sql');
        self::assertIsString($schema);
        $this->pdo->exec($schema);

        $this->pdo->exec("INSERT INTO doctors (id, name, specialty) VALUES (1, 'Dr. Elira Berisha', 'Family medicine')");
        $this->pdo->exec("INSERT INTO doctors (id, name, specialty) VALUES (2, 'Dr. Arben Hoxha', 'Paediatrics')");
        $this->pdo->exec("INSERT INTO patients (id, name, phone, email, date_of_birth) VALUES (1, 'Elira Hoxha', '+355 69 111 1111', 'elira@example.com', '1985-04-12')");
        $this->pdo->exec("INSERT INTO patients (id, name, phone, email, date_of_birth) VALUES (2, 'Arben Meta', '+355 69 222 2222', 'arben@example.com', '1978-09-03')");

        $this->appointments = new SqliteAppointmentRepository($this->pdo);
        $this->service = new CancellationService($this->appointments, new FixedClock($this->now));
    }

    public function test_patient_cancellation_more_than_24_hours_before_start_succeeds(): void
    {
        $id = $this->seedAppointment('2030-01-09 10:00:00', 1, 1, AppointmentStatus::BOOKED);

        $result = $this->service->cancel(new CancellationCommand($id, 1, Role::PATIENT));

        self::assertSame(AppointmentStatus::CANCELLED, $result->status);
        self::assertSame(AppointmentStatus::CANCELLED, $this->appointments->findById($id)?->status);
    }

    public function test_patient_cancellation_exactly_24_hours_before_start_succeeds(): void
    {
        $id = $this->seedAppointment('2030-01-08 09:00:00', 1, 1, AppointmentStatus::BOOKED);

        $result = $this->service->cancel(new CancellationCommand($id, 1, Role::PATIENT));

        self::assertSame(AppointmentStatus::CANCELLED, $result->status);
    }

    public function test_patient_cancellation_less_than_24_hours_before_start_is_refused(): void
    {
        $id = $this->seedAppointment('2030-01-08 08:59:59', 1, 1, AppointmentStatus::BOOKED);

        $this->expectException(CancellationRefused::class);
        $this->expectExceptionMessage('please contact reception to cancel this appointment');

        try {
            $this->service->cancel(new CancellationCommand($id, 1, Role::PATIENT));
        } finally {
            self::assertSame(AppointmentStatus::BOOKED, $this->appointments->findById($id)?->status);
        }
    }

    public function test_receptionist_cancellation_inside_24_hours_succeeds(): void
    {
        $id = $this->seedAppointment('2030-01-07 12:00:00', 1, 1, AppointmentStatus::BOOKED);

        $result = $this->service->cancel(new CancellationCommand($id, 99, Role::RECEPTIONIST));

        self::assertSame(AppointmentStatus::CANCELLED, $result->status);
    }

    public function test_patient_cannot_cancel_another_patients_appointment(): void
    {
        $id = $this->seedAppointment('2030-01-09 10:00:00', 1, 2, AppointmentStatus::BOOKED);

        $this->expectException(CancellationRefused::class);
        $this->expectExceptionMessage('you cannot cancel this appointment');

        try {
            $this->service->cancel(new CancellationCommand($id, 1, Role::PATIENT));
        } finally {
            self::assertSame(AppointmentStatus::BOOKED, $this->appointments->findById($id)?->status);
        }
    }

    public function test_appointment_at_or_before_start_cannot_be_cancelled(): void
    {
        $id = $this->seedAppointment('2030-01-07 09:00:00', 1, 1, AppointmentStatus::BOOKED);

        $this->expectException(CancellationRefused::class);
        $this->expectExceptionMessage('this appointment cannot be cancelled');

        try {
            $this->service->cancel(new CancellationCommand($id, 99, Role::RECEPTIONIST));
        } finally {
            self::assertSame(AppointmentStatus::BOOKED, $this->appointments->findById($id)?->status);
        }
    }

    public function test_missing_and_already_cancelled_appointments_are_handled_correctly(): void
    {
        try {
            $this->service->cancel(new CancellationCommand(999, 1, Role::PATIENT));
            self::fail('Expected exception for missing appointment.');
        } catch (CancellationRefused $exception) {
            self::assertSame('appointment not found', $exception->getMessage());
        }

        $id = $this->seedAppointment('2030-01-09 10:00:00', 1, 1, AppointmentStatus::CANCELLED);
        try {
            $this->service->cancel(new CancellationCommand($id, 99, Role::RECEPTIONIST));
            self::fail('Expected exception for already cancelled appointment.');
        } catch (CancellationRefused $exception) {
            self::assertSame('this appointment is already cancelled', $exception->getMessage());
            self::assertSame(AppointmentStatus::CANCELLED, $this->appointments->findById($id)?->status);
        }
    }

    public function test_unauthorised_role_is_refused(): void
    {
        $id = $this->seedAppointment('2030-01-09 10:00:00', 1, 1, AppointmentStatus::BOOKED);

        $this->expectException(CancellationRefused::class);
        $this->expectExceptionMessage('you cannot cancel this appointment');

        try {
            $this->service->cancel(new CancellationCommand($id, 1, Role::DOCTOR));
        } finally {
            self::assertSame(AppointmentStatus::BOOKED, $this->appointments->findById($id)?->status);
        }
    }

    public function test_success_persists_cancelled_and_failure_preserves_previous_record(): void
    {
        $id = $this->seedAppointment('2030-01-09 10:00:00', 1, 1, AppointmentStatus::BOOKED);
        $before = $this->appointments->findById($id);
        self::assertNotNull($before);

        try {
            $this->service->cancel(new CancellationCommand($id, 2, Role::PATIENT));
            self::fail('Expected ownership refusal.');
        } catch (CancellationRefused $exception) {
            self::assertSame('you cannot cancel this appointment', $exception->getMessage());
        }

        $afterFailure = $this->appointments->findById($id);
        self::assertNotNull($afterFailure);
        self::assertSame($before->status, $afterFailure->status);
        self::assertSame($before->doctorId, $afterFailure->doctorId);
        self::assertSame($before->patientId, $afterFailure->patientId);
        self::assertSame($before->start->getTimestamp(), $afterFailure->start->getTimestamp());

        $result = $this->service->cancel(new CancellationCommand($id, 1, Role::PATIENT));
        self::assertSame(AppointmentStatus::CANCELLED, $result->status);
        self::assertSame(AppointmentStatus::CANCELLED, $this->appointments->findById($id)?->status);
    }

    private function seedAppointment(
        string $start,
        int $doctorId,
        int $patientId,
        AppointmentStatus $status,
    ): int {
        $startAt = new DateTimeImmutable($start, ClinicTime::zone());
        $endAt = $startAt->modify('+20 minutes');
        $statement = $this->pdo->prepare(
            'INSERT INTO appointments (doctor_id, patient_id, start_at, end_at, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $doctorId,
            $patientId,
            $startAt->format('Y-m-d H:i:s'),
            $endAt->format('Y-m-d H:i:s'),
            $status->value,
            $this->now->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }
}
