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

echo "Database ready: {$database}\n";
echo "Doctors: 1-4, patients: 1-2\n";
