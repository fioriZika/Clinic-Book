<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\AppointmentStatus;
use App\Domain\ClinicTime;
use App\Domain\Role;
use App\Repository\Sqlite\SqliteAppointmentRepository;
use App\Repository\Sqlite\SqliteDoctorRepository;
use App\Repository\Sqlite\SqlitePatientRepository;
use App\Service\BookingCommand;
use App\Service\BookingService;
use App\Service\CancellationCommand;
use App\Service\CancellationService;
use App\Service\FixedClock;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

final class CancellationBookingIntegrationTest extends TestCase
{
    private PDO $pdo;
    private SqliteAppointmentRepository $appointments;
    private BookingService $booking;
    private CancellationService $cancellation;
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
        $clock = new FixedClock($this->now);
        $this->booking = new BookingService(
            $this->appointments,
            new SqliteDoctorRepository($this->pdo),
            new SqlitePatientRepository($this->pdo),
            $clock,
        );
        $this->cancellation = new CancellationService($this->appointments, $clock);
    }

    public function test_cancelled_slot_can_be_booked_again_using_booking_service(): void
    {
        $start = new DateTimeImmutable('2030-01-09 10:00:00', ClinicTime::zone()); // Wednesday

        $original = $this->booking->book(new BookingCommand(1, 1, $start, Role::PATIENT));
        self::assertNotNull($original->id);

        // Same slot is occupied before cancellation.
        $freeBefore = $this->booking->freeSlots(1, new DateTimeImmutable('2030-01-09', ClinicTime::zone()));
        self::assertFalse($this->containsSlot($freeBefore, $start));

        $cancelled = $this->cancellation->cancel(new CancellationCommand($original->id, 1, Role::PATIENT));
        self::assertSame(AppointmentStatus::CANCELLED, $cancelled->status);

        // Cancelled appointment is retained but slot is free again.
        $freeAfter = $this->booking->freeSlots(1, new DateTimeImmutable('2030-01-09', ClinicTime::zone()));
        self::assertTrue($this->containsSlot($freeAfter, $start));

        // Another patient can book the released slot through the existing booking service.
        $rebooked = $this->booking->book(new BookingCommand(2, 1, $start, Role::PATIENT));
        self::assertSame(AppointmentStatus::BOOKED, $rebooked->status);
        self::assertSame(2, $rebooked->patientId);
        self::assertSame($start->getTimestamp(), $rebooked->start->getTimestamp());

        $storedOld = $this->appointments->findById($original->id);
        self::assertNotNull($storedOld);
        self::assertSame(AppointmentStatus::CANCELLED, $storedOld->status);
    }

    public function test_cancelled_appointment_no_longer_counts_towards_future_limit(): void
    {
        $first = new DateTimeImmutable('2030-01-09 10:00:00', ClinicTime::zone());
        $second = new DateTimeImmutable('2030-01-10 10:00:00', ClinicTime::zone());
        $third = new DateTimeImmutable('2030-01-11 10:00:00', ClinicTime::zone()); // Friday

        $appt1 = $this->booking->book(new BookingCommand(1, 1, $first, Role::PATIENT));
        $this->booking->book(new BookingCommand(1, 1, $second, Role::PATIENT));
        self::assertSame(2, $this->appointments->countFutureBooked(1, $this->now));

        // Third booking is refused while 2 future BOOKED appointments exist.
        try {
            $this->booking->book(new BookingCommand(1, 1, $third, Role::PATIENT));
            self::fail('Expected limit refusal.');
        } catch (\App\Domain\BookingRefused $e) {
            self::assertSame('maximum of 2 future appointments', $e->getMessage());
        }

        // Cancel one appointment, then booking the third becomes allowed.
        $this->cancellation->cancel(new CancellationCommand($appt1->id ?? 0, 1, Role::PATIENT));
        self::assertSame(1, $this->appointments->countFutureBooked(1, $this->now));

        $thirdBooked = $this->booking->book(new BookingCommand(1, 1, $third, Role::PATIENT));
        self::assertSame(AppointmentStatus::BOOKED, $thirdBooked->status);
        self::assertSame(2, $this->appointments->countFutureBooked(1, $this->now));
    }

    /**
     * @param \App\Domain\TimeSlot[] $slots
     */
    private function containsSlot(array $slots, DateTimeImmutable $start): bool
    {
        foreach ($slots as $slot) {
            if ($slot->start->getTimestamp() === $start->getTimestamp()) {
                return true;
            }
        }
        return false;
    }
}
