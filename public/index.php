<?php

declare(strict_types=1);

use App\Domain\ClinicTime;
use App\Http\AppBuilder;
use App\Repository\Sqlite\SqliteAppointmentRepository;
use App\Repository\Sqlite\SqliteDoctorRepository;
use App\Repository\Sqlite\SqlitePatientRepository;
use App\Service\BookingService;
use App\Service\CancellationService;
use App\Service\FixedClock;
use App\Service\SystemClock;

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set(ClinicTime::TIMEZONE);

$database = getenv('DB_PATH') ?: __DIR__ . '/../var/clinic.sqlite';

if (!is_file($database)) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'database not initialised; run: php bin/setup.php']);
    exit;
}

$pdo = new PDO('sqlite:' . $database, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$appointments = new SqliteAppointmentRepository($pdo);
$booking = new BookingService(
    $appointments,
    new SqliteDoctorRepository($pdo),
    new SqlitePatientRepository($pdo),
    new SystemClock(),
);

// Normal operation uses the real clock. For the deterministic local FR-06 demo only,
// set DEMO_NOW to a reference time, e.g. DEMO_NOW="2030-01-07 09:00:00".
$demoNow = getenv('DEMO_NOW');
$cancellationClock = is_string($demoNow) && trim($demoNow) !== ''
    ? new FixedClock(new DateTimeImmutable(trim($demoNow), ClinicTime::zone()))
    : new SystemClock();
$cancellation = new CancellationService($appointments, $cancellationClock);

AppBuilder::create($booking, $appointments, $cancellation)->run();
