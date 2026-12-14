<?php

declare(strict_types=1);

use App\Domain\ClinicTime;

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set(ClinicTime::TIMEZONE);

$fresh = in_array('--fresh', $argv ?? [], true);
$database = getenv('DB_PATH') ?: __DIR__ . '/../var/clinic.sqlite';
$schema = file_get_contents(__DIR__ . '/../database/schema.sql');

if ($schema === false) {
    fwrite(STDERR, "Could not read database/schema.sql\n");
    exit(1);
}

if (!is_dir(dirname($database))) {
    mkdir(dirname($database), 0777, true);
}

if ($fresh && is_file($database)) {
    unlink($database);
}

$pdo = new PDO('sqlite:' . $database, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec($schema);

$doctors = [
    [1, 'Dr. Elira Berisha', 'Family medicine'],
    [2, 'Dr. Arben Hoxha', 'Paediatrics'],
    [3, 'Dr. Mira Krasniqi', 'Dermatology'],
    [4, 'Dr. Sokol Leka', 'Cardiology'],
];

$patients = [
    [1, 'Elira Hoxha', '+355 69 111 1111', 'elira@example.com', '1985-04-12'],
    [2, 'Arben Meta', '+355 69 222 2222', 'arben@example.com', '1978-09-03'],
];

$doctorStatement = $pdo->prepare(
    'INSERT OR IGNORE INTO doctors (id, name, specialty) VALUES (?, ?, ?)'
);
foreach ($doctors as $doctor) {
    $doctorStatement->execute($doctor);
}

$patientStatement = $pdo->prepare(
    'INSERT OR IGNORE INTO patients (id, name, phone, email, date_of_birth) VALUES (?, ?, ?, ?, ?)'
);
foreach ($patients as $patient) {
    $patientStatement->execute($patient);
}

// Deterministic FR-06 demonstration fixtures (reference "now": 2030-01-07 09:00:00 Europe/Tirane).
// Use INSERT OR IGNORE so existing non-demo rows are not overwritten.
$demoNow = '2030-01-07 09:00:00';
$appointments = [
    // #1 Patient 1, >24h before start -> cancellable by patient.
    [1, 1, 1, '2030-01-09 10:00:00', '2030-01-09 10:20:00', 'BOOKED', $demoNow],
    // #2 Patient 1, exactly 24h before start -> cancellable by patient (boundary).
    [2, 1, 1, '2030-01-08 09:00:00', '2030-01-08 09:20:00', 'BOOKED', $demoNow],
    // #3 Patient 1, <24h before start -> receptionist only.
    [3, 1, 1, '2030-01-07 12:00:00', '2030-01-07 12:20:00', 'BOOKED', $demoNow],
    // #4 Patient 2 appointment -> ownership refusal when Patient 1 tries to cancel.
    [4, 2, 2, '2030-01-09 11:00:00', '2030-01-09 11:20:00', 'BOOKED', $demoNow],
    // #5 Already cancelled example.
    [5, 1, 1, '2030-01-10 10:00:00', '2030-01-10 10:20:00', 'CANCELLED', $demoNow],
];

$appointmentStatement = $pdo->prepare(
    'INSERT OR IGNORE INTO appointments (id, doctor_id, patient_id, start_at, end_at, status, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
foreach ($appointments as $appointment) {
    $appointmentStatement->execute($appointment);
}

echo "Database ready: {$database}\n";
echo "Doctors: 1-4, patients: 1-2\n";
echo "Demo reference now (for cancellation fixtures): {$demoNow} Europe/Tirane\n";
echo "Seeded appointments: #1 patient >24h, #2 exactly 24h, #3 <24h (receptionist only), #4 other patient, #5 already cancelled\n";
echo "NOTE: --fresh deletes only the target DB file you pass via DB_PATH (or default var/clinic.sqlite). Use it only for local demo/reset.\n";
