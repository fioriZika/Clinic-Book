<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Appointment;
use App\Domain\AppointmentBookedListener;
use App\Domain\AppointmentStatus;
use App\Domain\BookingRefused;
use App\Domain\ClinicTime;
use App\Domain\Doctor;
use App\Domain\Patient;
use App\Domain\Role;
use App\Repository\InMemory\InMemoryAppointmentRepository;
use App\Repository\InMemory\InMemoryDoctorRepository;
use App\Repository\InMemory\InMemoryPatientRepository;
use App\Service\BookingCommand;
use App\Service\BookingService;
use App\Service\RepeatNoShowPolicy;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class BookingServiceTest extends TestCase
{
    private const NOW = '2026-12-11 10:00:00';

    public function test_FR02_free_slots_exclude_past_booked_and_blocked_slots(): void
    {
        $appointments = new InMemoryAppointmentRepository();
        $service = $this->service($appointments);
        $day = new DateTimeImmutable('2026-12-14', ClinicTime::zone());

        $appointments->save(new Appointment(
            null, 1, 1,
            new DateTimeImmutable('2026-12-14 09:00:00', ClinicTime::zone()),
            new DateTimeImmutable('2026-12-14 09:20:00', ClinicTime::zone()),
            AppointmentStatus::BOOKED,
        ));
        $appointments->addBlockedPeriod(new \App\Domain\BlockedPeriod(
            new DateTimeImmutable('2026-12-14 09:20:00', ClinicTime::zone()),
            new DateTimeImmutable('2026-12-14 10:00:00', ClinicTime::zone()),
        ));

        $starts = array_map(
            static fn ($slot): string => $slot->start->format('H:i'),
            $service->freeSlots(1, $day),
        );

        self::assertNotContains('09:00', $starts);
        self::assertNotContains('09:40', $starts);
        self::assertContains('10:00', $starts);
        self::assertCount(21, $starts);
    }

    public function test_FR03_FR04_FR05_and_FR09_booking_rules(): void
    {
        $appointments = new InMemoryAppointmentRepository();
        $service = $this->service($appointments);
        $start = new DateTimeImmutable('2026-12-14 10:00:00', ClinicTime::zone());

        $appointment = $service->book(new BookingCommand(1, 1, $start, Role::PATIENT));
        self::assertSame(AppointmentStatus::BOOKED, $appointment->status);

        try {
            $service->book(new BookingCommand(2, 1, $start, Role::PATIENT));
            self::fail('FR-04 should refuse a double booking');
        } catch (BookingRefused $e) {
            self::assertSame('slot_taken', $e->reason);
        }

        $service->book(new BookingCommand(
            1, 1,
            new DateTimeImmutable('2026-12-14 11:00:00', ClinicTime::zone()),
            Role::RECEPTIONIST,
        ));

        try {
            $service->book(new BookingCommand(
                1, 1,
                new DateTimeImmutable('2026-12-14 12:00:00', ClinicTime::zone()),
                Role::RECEPTIONIST,
            ));
            self::fail('FR-05 should refuse a third future appointment');
        } catch (BookingRefused $e) {
            self::assertSame('patient_limit', $e->reason);
        }

        for ($i = 0; $i < 3; $i++) {
            $appointments->save(new Appointment(
                null, 1, 2,
                new DateTimeImmutable('2026-10-0' . ($i + 1) . ' 09:00:00', ClinicTime::zone()),
                new DateTimeImmutable('2026-10-0' . ($i + 1) . ' 09:20:00', ClinicTime::zone()),
                AppointmentStatus::NO_SHOW,
            ));
        }

        try {
            $service->book(new BookingCommand(
                2, 1,
                new DateTimeImmutable('2026-12-15 10:00:00', ClinicTime::zone()),
                Role::PATIENT,
            ));
            self::fail('FR-09 should refuse an online booking after 3 no-shows');
        } catch (BookingRefused $e) {
            self::assertSame('no_show', $e->reason);
        }

        $allowed = $service->book(new BookingCommand(
            2, 1,
            new DateTimeImmutable('2026-12-15 10:00:00', ClinicTime::zone()),
            Role::RECEPTIONIST,
        ));
        self::assertSame(AppointmentStatus::BOOKED, $allowed->status);
    }

    public function test_FR17_patient_cannot_hold_two_overlapping_appointments(): void
    {
        $appointments = new InMemoryAppointmentRepository();
        $service = $this->service($appointments);

        $service->book(new BookingCommand(
            1, 1,
            new DateTimeImmutable('2026-12-14 10:00:00', ClinicTime::zone()),
            Role::PATIENT,
        ));

        try {
            $service->book(new BookingCommand(
                1, 2,
                new DateTimeImmutable('2026-12-14 10:00:00', ClinicTime::zone()),
                Role::PATIENT,
            ));
            self::fail('FR-17 should refuse an overlapping appointment');
        } catch (BookingRefused $e) {
            self::assertSame('overlap', $e->reason);
        }
    }

    public function test_observer_is_notified_when_an_appointment_is_booked(): void
    {
        $appointments = new InMemoryAppointmentRepository();
        $service = $this->service($appointments);
        $spy = new class implements AppointmentBookedListener {
            /** @var string[] */
            public array $notified = [];

            public function appointmentBooked(Appointment $appointment): void
            {
                $this->notified[] = $appointment->start->format('Y-m-d H:i');
            }
        };
        $service->attach($spy);

        $service->book(new BookingCommand(
            1, 1,
            new DateTimeImmutable('2026-12-14 10:00:00', ClinicTime::zone()),
            Role::PATIENT,
        ));

        self::assertSame(['2026-12-14 10:00'], $spy->notified);
    }

    private function service(InMemoryAppointmentRepository $appointments): BookingService
    {
        $doctors = new InMemoryDoctorRepository();
        $doctors->add(new Doctor(1, 'Dr. Elira Berisha', 'Family medicine'));
        $doctors->add(new Doctor(2, 'Dr. Arben Hoxha', 'Paediatrics'));
        $patients = new InMemoryPatientRepository();
        $patients->add(new Patient(1, 'Elira Hoxha', '+355 69 111 1111', 'elira@example.com', '1985-04-12'));
        $patients->add(new Patient(2, 'Arben Meta', '+355 69 222 2222', 'arben@example.com', '1978-09-03'));

        return new BookingService(
            $appointments,
            $doctors,
            $patients,
            new FixedClock(new DateTimeImmutable(self::NOW, ClinicTime::zone())),
            new RepeatNoShowPolicy($appointments),
        );
    }
}
