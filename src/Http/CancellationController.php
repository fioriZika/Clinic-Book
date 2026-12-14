<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\CancellationRefused;
use App\Domain\ClinicTime;
use App\Domain\Role;
use App\Repository\AppointmentRepository;
use App\Service\CancellationCommand;
use App\Service\CancellationService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class CancellationController
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly CancellationService $cancellation,
    ) {
    }

    public function page(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->ensureSession();
        $query = $request->getQueryParams();
        $actor = $this->actorFromQuery($query);
        $appointments = $this->appointments->listForDemonstration();

        $message = isset($query['message']) && is_string($query['message']) ? $query['message'] : null;
        $error = isset($query['error']) && is_string($query['error']) ? $query['error'] : null;

        $html = $this->render($appointments, $actor, $message, $error, $this->csrfToken());
        $response->getBody()->write($html);
        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8');
    }

    public function cancel(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->ensureSession();
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $routeId = isset($args['appointmentId']) ? (int) $args['appointmentId'] : 0;
        $appointmentId = filter_var($data['appointment_id'] ?? null, FILTER_VALIDATE_INT);
        $actor = $this->actorFromPost($data);
        $redirectActor = $this->actorQuery($actor['userId'], $actor['role']);

        $token = isset($data['csrf_token']) && is_string($data['csrf_token']) ? $data['csrf_token'] : '';
        $sessionToken = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : '';
        if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
            return $this->redirect($response, $redirectActor, null, 'invalid request token');
        }

        if ($appointmentId === false || $appointmentId < 1 || $routeId !== $appointmentId) {
            return $this->redirect($response, $redirectActor, null, 'appointment_id must be a positive integer');
        }

        if ($actor['role'] === null || $actor['userId'] === null) {
            return $this->redirect($response, $redirectActor, null, 'invalid demonstration user');
        }

        try {
            $cancelled = $this->cancellation->cancel(new CancellationCommand($appointmentId, $actor['userId'], $actor['role']));
            $message = sprintf(
                'Appointment #%d cancelled (%s %s).',
                $cancelled->id ?? $appointmentId,
                $cancelled->start->setTimezone(ClinicTime::zone())->format('Y-m-d H:i'),
                ClinicTime::TIMEZONE
            );
            return $this->redirect($response, $redirectActor, $message, null);
        } catch (CancellationRefused $exception) {
            return $this->redirect($response, $redirectActor, null, $exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $query
     * @return array{userId:int, role:Role, label:string}
     */
    private function actorFromQuery(array $query): array
    {
        $key = isset($query['actor']) && is_string($query['actor']) ? $query['actor'] : 'patient1';
        return $this->actorFromKey($key);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{userId:?int, role:?Role, key:string}
     */
    private function actorFromPost(array $data): array
    {
        $key = isset($data['actor']) && is_string($data['actor']) ? $data['actor'] : '';
        $actor = $this->actorFromKey($key);
        $validKeys = ['patient1', 'patient2', 'receptionist'];
        if (!in_array($key, $validKeys, true)) {
            return ['userId' => null, 'role' => null, 'key' => $key];
        }

        return ['userId' => $actor['userId'], 'role' => $actor['role'], 'key' => $key];
    }

    /**
     * @return array{userId:int, role:Role, label:string}
     */
    private function actorFromKey(string $key): array
    {
        return match ($key) {
            'patient2' => ['userId' => 2, 'role' => Role::PATIENT, 'label' => 'Patient 2 (Arben Meta)'],
            'receptionist' => ['userId' => 900, 'role' => Role::RECEPTIONIST, 'label' => 'Receptionist (demo)'],
            default => ['userId' => 1, 'role' => Role::PATIENT, 'label' => 'Patient 1 (Elira Hoxha)'],
        };
    }

    private function actorQuery(?int $userId = null, ?Role $role = null): string
    {
        if ($role === Role::RECEPTIONIST) {
            return 'receptionist';
        }
        if ($role === Role::PATIENT && $userId === 2) {
            return 'patient2';
        }
        return 'patient1';
    }

    private function redirect(ResponseInterface $response, string $actor, ?string $message, ?string $error): ResponseInterface
    {
        $params = ['actor' => $actor];
        if ($message !== null) {
            $params['message'] = $message;
        }
        if ($error !== null) {
            $params['error'] = $error;
        }
        $location = '/appointments/cancel?' . http_build_query($params);
        return $response->withHeader('Location', $location)->withStatus(302);
    }

    /**
     * @param \App\Domain\Appointment[] $appointments
     * @param array{userId:int, role:Role, label:string} $actor
     */
    private function render(array $appointments, array $actor, ?string $message, ?string $error, string $csrfToken): string
    {
        $rows = '';
        foreach ($appointments as $appointment) {
            $start = $appointment->start->setTimezone(ClinicTime::zone());
            $rows .= sprintf(
                '<tr>
                    <td>%d</td>
                    <td>%s</td>
                    <td>%d</td>
                    <td>%d</td>
                    <td>%s (%s)</td>
                    <td>
                        <form method="post" action="/appointments/%d/cancel" style="margin:0">
                            <input type="hidden" name="appointment_id" value="%d">
                            <input type="hidden" name="actor" value="%s">
                            <input type="hidden" name="csrf_token" value="%s">
                            <button type="submit">Cancel</button>
                        </form>
                    </td>
                </tr>',
                $appointment->id ?? 0,
                htmlspecialchars($appointment->status->value, ENT_QUOTES, 'UTF-8'),
                $appointment->patientId,
                $appointment->doctorId,
                htmlspecialchars($start->format('Y-m-d H:i'), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars(ClinicTime::TIMEZONE, ENT_QUOTES, 'UTF-8'),
                $appointment->id ?? 0,
                $appointment->id ?? 0,
                htmlspecialchars($this->actorQuery($actor['userId'], $actor['role']), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8')
            );
        }

        $messageHtml = $message !== null
            ? '<p style="color:#0a6a2b;background:#e8f6ec;padding:10px;border:1px solid #9ad0aa;">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
            : '';
        $errorHtml = $error !== null
            ? '<p style="color:#8a1111;background:#fdecec;padding:10px;border:1px solid #e3a5a5;">' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</p>'
            : '';

        $actorKey = $this->actorQuery($actor['userId'], $actor['role']);
        $options = '';
        foreach ([
            'patient1' => 'Patient 1 (Elira Hoxha, id=1)',
            'patient2' => 'Patient 2 (Arben Meta, id=2)',
            'receptionist' => 'Receptionist (demo, can cancel any future BOOKED appointment)',
        ] as $key => $label) {
            $selected = $key === $actorKey ? ' selected' : '';
            $options .= sprintf('<option value="%s"%s>%s</option>', $key, $selected, htmlspecialchars($label, ENT_QUOTES, 'UTF-8'));
        }

        $refNow = (is_string(getenv('DEMO_NOW')) && trim((string) getenv('DEMO_NOW')) !== '')
            ? trim((string) getenv('DEMO_NOW')) . ' ' . ClinicTime::TIMEZONE
            : 'real server clock';

        return '<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ClinicBook - Cancel appointment (FR-06 demo)</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 24px; line-height: 1.4; }
    table { border-collapse: collapse; width: 100%; margin-top: 12px; }
    th, td { border: 1px solid #ccc; padding: 8px; text-align: left; vertical-align: top; }
    th { background: #f5f5f5; }
    .note { background: #fff8db; border: 1px solid #ecd27a; padding: 10px; }
    code { background: #f3f3f3; padding: 1px 4px; }
  </style>
</head>
<body>
  <h1>ClinicBook — Appointment cancellation (FR-06)</h1>
  <p class="note"><strong>Local demo identity only (not production authentication).</strong>
  Choose a fixed seeded user below. The server derives the acting user from this demo selection and applies FR-06 rules.
  Cancellation uses POST and a session CSRF token for basic request protection.
  Current cancellation clock: <code>' . htmlspecialchars($refNow, ENT_QUOTES, 'UTF-8') . '</code>.</p>

  ' . $messageHtml . $errorHtml . '

  <form method="get" action="/appointments/cancel">
    <label for="actor"><strong>Act as:</strong></label>
    <select id="actor" name="actor">' . $options . '</select>
    <button type="submit">Switch user</button>
  </form>

  <p>Current actor: <strong>' . htmlspecialchars($actor['label'], ENT_QUOTES, 'UTF-8') . '</strong></p>

  <table>
    <thead>
      <tr>
        <th>ID</th><th>Status</th><th>Patient ID</th><th>Doctor ID</th><th>Start</th><th>Action</th>
      </tr>
    </thead>
    <tbody>' . $rows . '</tbody>
  </table>

  <h2>Seeded demonstration cases (use DEMO_NOW=2030-01-07 09:00:00 for deterministic demo)</h2>
  <ul>
    <li><strong>Patient success (&gt;24h):</strong> as Patient 1 cancel appointment #1 (2030-01-09 10:00).</li>
    <li><strong>Exactly 24h boundary:</strong> as Patient 1 cancel appointment #2 (2030-01-08 09:00) — allowed.</li>
    <li><strong>Patient refused (&lt;24h):</strong> as Patient 1 cancel appointment #3 (2030-01-07 12:00) — told to contact reception.</li>
    <li><strong>Receptionist inside 24h:</strong> as Receptionist cancel appointment #3 — allowed.</li>
    <li><strong>Ownership refusal:</strong> as Patient 1 cancel appointment #4 (belongs to Patient 2) — refused.</li>
    <li><strong>Already cancelled:</strong> appointment #5 shows a non-cancellable cancelled record.</li>
  </ul>
</body>
</html>';
    }

    private function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || $_SESSION['csrf_token'] === '') {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
        }
    }

    private function csrfToken(): string
    {
        $this->ensureSession();
        $token = $_SESSION['csrf_token'];
        return is_string($token) ? $token : '';
    }
}
