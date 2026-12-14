# Architecture — ClinicBook

**Author:** Dajana Bardhi  
**Week 7 deliverable:** architecture, Slim skeleton and an architecture test for the availability and booking part.

**Scope of this slice:** FR-02, FR-03, FR-04 and FR-05 (Must); FR-09 and FR-17 (Should) are enforced by the service; FR-16 (Could) is modelled but not routed yet. Cancellation, the doctor's daily schedule, attendance, reminders and reports belong to other team members and are outside this slice.

## 1. What kind of system is this?

ClinicBook is a **transaction-processing information system** (Sommerville, Chapter 6): each user request reads or updates shared data in a database. It is not a batch system, an event system or a language processor.

The qualities that shape the design are:

| Quality | Why it matters here | What the architecture does |
| --- | --- | --- |
| Maintainability — high | The team adds a new feature every week | Four layers with small, replaceable classes |
| Testability — high | Booking rules depend on time | Service depends on interfaces and an injected `Clock` |
| NFR-01 efficiency | A week of free slots in under 2 s with 5,000 appointments | Day-range queries and database indexes |
| NFR-02 usability | Receptionist books a phone appointment in under 60 s | One `POST /appointments` call does the whole booking |
| NFR-04 organisational | PSR-12, PHPUnit, CI | PSR-4 structure, PHPUnit and an architecture test |
| NFR-03 security — later | Login and roles are taught later in the course | `actorRole` is a request field for now; real authentication will replace it |

## 2. Styles used

The system combines three of the patterns from the lecture:

- **Layered** — the main structure: presentation → application → domain, with infrastructure behind interfaces.
- **MVC on the web** — Slim routes and controllers are the Controller, the domain plus `BookingService` is the Model, and JSON is the View.
- **Repository** — the domain and service see `AppointmentRepository`, `DoctorRepository` and `PatientRepository`; SQLite is only one implementation.

Client–server and pipe-and-filter are not used: one clinic runs on one server, and booking is an interactive transaction rather than a data-processing pipeline.

```mermaid
flowchart TB
    Client["Browser / curl"] --> Front["public/index.php<br/>front controller + composition root"]

    subgraph ClinicBook["ClinicBook"]
        Http["Presentation<br/>src/Http<br/>Slim routes + controllers"]
        Service["Application<br/>src/Service<br/>BookingService"]
        Domain["Domain<br/>src/Domain<br/>Appointment, TimeSlot, rules"]
        Interfaces["Repository interfaces<br/>src/Repository"]
        Sqlite["Infrastructure<br/>src/Repository/Sqlite"]

        Http --> Service
        Service --> Domain
        Service --> Interfaces
        Sqlite -. "implements" .-> Interfaces
        Sqlite --> Domain
    end

    Front --> Http
    Sqlite --> DB[("SQLite<br/>var/clinic.sqlite")]
```

## 3. Layers and the dependency rule

| Layer | Code | May use |
| --- | --- | --- |
| Presentation | `public/index.php`, `src/Http` | Service, Domain |
| Application | `src/Service` | Domain, repository interfaces |
| Domain | `src/Domain` | nothing above it |
| Infrastructure | `src/Repository`, `src/Repository/Sqlite` | Domain (it implements the interfaces) |

The rule is: **dependencies point inward, and each layer only uses the layer below it.**

- `src/Domain` contains no Slim, PSR, PDO or HTTP code.
- `src/Service` does not know that the web exists.
- `src/Http` does not know that SQLite exists.
- `public/index.php` is the only place that chooses concrete classes.

`tests/ArchitectureTest.php` enforces this. It fails with a message such as `src/Domain must not depend on App\Http` if a forbidden import is added.

## 4. The 4+1 views

### 4.1 Logical view

The key abstractions are the same ones as the Week 6 class diagram: [models/class-diagram.svg](models/class-diagram.svg).

| Element | Responsibility |
| --- | --- |
| `Appointment` | One booked appointment; status `BOOKED`, `CANCELLED`, `ATTENDED` or `NO_SHOW` |
| `TimeSlot` | A 20-minute slot; generates 08:00–15:40, Monday to Friday |
| `BlockedPeriod` | A doctor's holiday or other unavailable period |
| `Doctor`, `Patient` | The people involved in a booking |
| `BookingService` | `freeSlots()` and `book()`; applies FR-02 to FR-05, FR-09 and FR-17 |
| `AppointmentRepository` | Finds clashes and stores appointments |
| `Clock` | Supplies "now" so time rules can be tested |

### 4.2 Process view

One PHP process handles one HTTP request and then forgets everything. There is no background worker.

- `GET /doctors/{id}/slots` asks `BookingService::freeSlots()`, which reads the day's booked starts and blocked periods, then removes past, booked and blocked slots.
- `POST /appointments` asks `BookingService::book()`, which checks the rules in order and inserts one row.
- Two people booking the same slot at the same time are separated by the database, not by PHP: the partial unique index lets exactly one insert succeed.

The detailed interaction is in [models/sequence-book-slot.svg](models/sequence-book-slot.svg).

### 4.3 Development view

```text
public/index.php                 front controller and composition root
bin/setup.php                    creates and seeds the SQLite database
database/schema.sql              tables, indexes and the FR-04 unique index
src/
├── Http/                        AppBuilder, controllers, JSON helper
├── Service/                     BookingService, BookingCommand, Clock
├── Domain/                      Appointment, TimeSlot, Doctor, Patient, Role, ...
└── Repository/                  interfaces
    └── Sqlite/                  SQLite implementations
tests/ArchitectureTest.php       layer test
var/clinic.sqlite                local database (not committed)
```

### 4.4 Physical view

```text
Browser or curl
      │ HTTP
      ▼
PHP 8.5 web server  ──  Slim application
      │
      ▼
var/clinic.sqlite  (one file on the same machine)
```

This is the same layered system on one machine. In a larger deployment the web server, application server and database server could be split into tiers without changing the layers.

### 4.5 +1 Scenarios

The two scenarios for this slice are:

1. **A patient sees free slots** — US-03: choose a doctor and a day, receive only future, unbooked, unblocked 20-minute slots (FR-02).
2. **A patient or receptionist books a slot** — US-04/US-05: choose a free slot, receive a `BOOKED` appointment or one clear refusal (FR-03, FR-04, FR-05, FR-09, FR-17).

The use case diagram is [models/use-case.svg](models/use-case.svg).

## 5. Architectural decisions

### AD-01 — Use a layered architecture with MVC on top

**Decision:** split the code into Presentation, Application, Domain and Infrastructure, and use Slim routes plus controllers for MVC.

**Why:** the project changes every week. A layer can be replaced without rewriting the booking rules, and each layer can be tested on its own. MVC also separates the JSON representation from the model, so a future HTML or mobile view can reuse the same service.

**Alternatives:** one `index.php` with PDO calls (fast to start, but the rules become untestable), or a full framework with its own ORM (more features than this project needs).

### AD-02 — Put repository interfaces between the service and SQLite

**Decision:** `BookingService` depends on `AppointmentRepository`, `DoctorRepository` and `PatientRepository`; `src/Repository/Sqlite` implements them.

**Why:** storage is an infrastructure detail. The service can be tested with an in-memory repository later, and SQLite can be replaced by MySQL without touching the booking rules.

**Alternatives:** SQL inside `BookingService` (couples rules to the database), or the file repositories used by the Library Manager (simple, but the FR-04 unique constraint is harder to guarantee).

### AD-03 — Enforce FR-04 with a partial unique index

**Decision:** the database has `UNIQUE (doctor_id, start_at) WHERE status = 'BOOKED'`.

**Why:** an application check followed by an insert has a race: two requests can both pass the check. The database makes the second insert fail, and the repository turns that failure into `slot no longer available`.

**Alternatives:** `SELECT` then `INSERT` without a constraint (not safe under concurrency), or locking the whole table (correct but slower and unnecessary here).

### AD-04 — Inject a `Clock` instead of calling `date()` in the rules

**Decision:** `BookingService` receives `Clock` and asks it for `now()`.

**Why:** FR-09 (90 days), FR-05 (future appointments) and the later 24-hour cancellation rule all depend on time. A fixed clock makes those rules repeatable in tests, as recommended for Weeks 9–10.

**Alternatives:** call `new DateTimeImmutable()` inside the service (simple, but tests would depend on the real clock).

### AD-05 — Expose a JSON API for the checkpoint

**Decision:** the skeleton returns JSON instead of server-rendered HTML.

**Why:** the same endpoints can be demonstrated with `curl` and reused later by a web or mobile view. It keeps this slice small enough for the Week 7 checkpoint.

**Alternatives:** Twig templates now (more work before the booking rules are proven), or a full SPA (out of scope).

## 6. Routes

The skeleton has two routes; both call `BookingService`.

| Method | Path | Purpose | Requirements | Responses |
| --- | --- | --- | --- | --- |
| `GET` | `/doctors/{doctorId}/slots?date=YYYY-MM-DD` | List the doctor's free 20-minute slots | FR-02 | `200` slots · `404` doctor not found · `422` bad date |
| `POST` | `/appointments` | Book a free slot for a patient | FR-03, FR-04, FR-05, FR-09, FR-17 | `201` appointment · `403` no-show rule · `409` slot taken/overlap · `422` limit or invalid slot · `404` unknown doctor/patient |

Example request and response:

```http
GET /doctors/1/slots?date=2030-01-07
```

```json
{
  "doctorId": 1,
  "date": "2030-01-07",
  "slots": [
    { "start": "2030-01-07T08:00:00+01:00", "end": "2030-01-07T08:20:00+01:00" }
  ]
}
```

```http
POST /appointments
Content-Type: application/json

{
  "doctorId": 1,
  "patientId": 1,
  "start": "2030-01-07T10:00:00+01:00",
  "actorRole": "patient"
}
```

`actorRole` is `patient` or `receptionist`. A receptionist may book for a patient with three recent no-shows; a patient booking online is refused with `please call reception`.

## 7. Traceability

| Requirement | Code |
| --- | --- |
| FR-02 — free slots | `TimeSlot::forDay()`, `BookingService::freeSlots()`, `DoctorSlotController` |
| FR-03 — book | `BookingService::book()`, `AppointmentController` |
| FR-04 — no double booking | `findByDoctorAndStart()`, `ux_appointment_booked_slot`, `BookingRefused::slotTaken()` |
| FR-05 — max 2 future | `AppointmentRepository::countFutureBooked()` |
| FR-09 — no-show rule | `AppointmentRepository::countNoShowsSince()`, `Role::PATIENT` check |
| FR-17 — no overlap | `AppointmentRepository::patientHasOverlap()` |
| NFR-01 — efficiency | day-range queries, `ix_appointment_doctor_day`, `ix_appointment_patient` |
| NFR-02 — usability | one `POST /appointments` request for the whole booking |
| NFR-04 — organisational | PSR-4, PHPUnit, `tests/ArchitectureTest.php` |

## 8. Running and testing

```bash
composer install
php bin/setup.php --fresh
php -S 127.0.0.1:8080 -t public
```

In another terminal:

```bash
# FR-02
curl "http://127.0.0.1:8080/doctors/1/slots?date=2030-01-07"

# FR-03 — book the 10:00 slot
curl -X POST http://127.0.0.1:8080/appointments \
  -H 'Content-Type: application/json' \
  -d '{"doctorId":1,"patientId":1,"start":"2030-01-07T10:00:00+01:00","actorRole":"patient"}'

# FR-04 — the same slot is refused with 409
curl -X POST http://127.0.0.1:8080/appointments \
  -H 'Content-Type: application/json' \
  -d '{"doctorId":1,"patientId":2,"start":"2030-01-07T10:00:00+01:00","actorRole":"patient"}'
```

Architecture test:

```bash
vendor/bin/phpunit
```

The suite is green: the domain depends on no other layer, and the service does not depend on the web layer.

## 9. What is intentionally not in this slice

- FR-06 cancellation, FR-07 doctor schedule, FR-08 attendance and FR-12 reports — other team members' features.
- FR-10 blocking periods: the table and the slot filter already support it, but there is no admin route yet.
- FR-16 reschedule: modelled in the Week 6 diagrams; not routed yet because it is a Could requirement.
- Login, password hashing and real role checks (NFR-03) — Week 14.
- HTML interface — the JSON API is enough for the Week 7 checkpoint.


## 10. FR-06 cancellation (Fioralba Zika) — request flow

This slice adds appointment cancellation (FR-06, US-08, US-09) on top of the existing layered Slim application.

**Request flow (layers):**
1. **Presentation (`src/Http/CancellationController.php`)** receives `GET /appointments/cancel` (demo page) or `POST /appointments/{appointmentId}/cancel` (actual cancellation action). It reads the selected demo actor and CSRF token, validates the request shape, and delegates to the service. It never decides permissions itself; it only translates HTTP input to a `CancellationCommand` and maps `CancellationRefused` to a user-visible message/redirect.
2. **Application (`src/Service/CancellationService.php`, `CancellationCommand.php`)** contains the FR-06 rules. It loads the appointment, checks status/time/ownership/role using the injected `Clock`, and asks the repository to perform a conditional cancellation update.
3. **Domain (`src/Domain/*`)** holds `Appointment`, `AppointmentStatus`, `Role`, `ClinicTime`, and `CancellationRefused` (reason + message). Domain has no HTTP/DB/Session code.
4. **Infrastructure (`src/Repository/Sqlite/SqliteAppointmentRepository.php`)** reads/writes SQLite. `cancelBooked()` performs a conditional `UPDATE ... WHERE id=? AND status='BOOKED'` inside a transaction and returns the fresh row only when the BOOKED row was actually changed.

**Responsibilities / dependencies:**
- Controller -> `CancellationService` + `AppointmentRepository` (read-only listing for the demo page).
- Service -> `AppointmentRepository` interface + `Clock` interface + Domain.
- Repository implements the interface; SQLite details stay in infrastructure.
- `public/index.php` is the composition root. For **normal application operation** it wires `SystemClock` (real clock) for both booking and cancellation. The fixed clock is enabled only when `DEMO_NOW` is explicitly set (local deterministic demo/testing aid).

**Time / permission / persistence decisions:**
- Time is compared in `Europe/Tirane` using `DateTimeImmutable` values; the service uses an injected `Clock` (`SystemClock` in normal operation; `FixedClock` in tests or when `DEMO_NOW` is explicitly configured). Reference demo "now" for seeded fixtures is `2030-01-07 09:00:00 Europe/Tirane`.
- Patient may cancel only own appointment, only when `now <= start - 24 hours` (exactly 24 hours allowed). Receptionist may cancel any future BOOKED appointment even inside 24 hours. Cancellation at/after start is refused.
- The acting user is derived server-side from a fixed demo identity selection (session-protected POST with CSRF token). This is **local demo identity only**, not production authentication (NFR-03 remains future work). No patient id/role from the browser is trusted as permission proof.
- Persistence is safe against races via conditional update (`WHERE status='BOOKED'`); if the row changed concurrently, service re-reads and returns the correct refusal. Successful cancellation stores status `CANCELLED` and keeps the record (audit/history).

**Traceability:**
| Requirement/story | Implementation / evidence |
| --- | --- |
| FR-06 / US-08 patient cancels own appointment >=24h | `CancellationService` ownership + 24h rule; tests `test_patient_cancellation_more_than_24_hours_before_start_succeeds`, `test_patient_cancellation_exactly_24_hours_before_start_succeeds` |
| FR-06 / US-09 receptionist cancels, including <24h | `CancellationService` receptionist branch; test `test_receptionist_cancellation_inside_24_hours_succeeds` |
| Refuse <24h for patient | test `test_patient_cancellation_less_than_24_hours_before_start_is_refused` |
| Refuse other patient's appointment / unauthorised role | tests `test_patient_cannot_cancel_another_patients_appointment`, `test_unauthorised_role_is_refused` |
| Refuse at/after start | test `test_appointment_at_or_before_start_cannot_be_cancelled` |
| Missing/already cancelled handled | test `test_missing_and_already_cancelled_appointments_are_handled_correctly` |
| Success persists CANCELLED; failures preserve record | test `test_success_persists_cancelled_and_failure_preserves_previous_record` + conditional repo update |
| Cancelled slot becomes bookable again (integration) | `tests/CancellationBookingIntegrationTest.php::test_cancelled_slot_can_be_booked_again_using_booking_service` |
| Cancelled appointment no longer counts toward future-booked limit (integration) | `tests/CancellationBookingIntegrationTest.php::test_cancelled_appointment_no_longer_counts_towards_future_limit` |

**Integration contract (for teammates' features):**
- Cancelled appointments are never counted as occupying/freeing conflicts except by status: availability and future-limit queries must filter on `status = 'BOOKED'` and `start_at > now` (already true in existing booking queries). A cancelled row remains stored but does not count toward the 2-future-appointment limit and does not occupy a slot.
- The integration tests exercise the existing `BookingService` + SQLite repositories after `CancellationService` cancellation.
- No booking/registration/schedule/report feature was implemented here; only the cancellation contract is documented and integration-tested.

**Assumptions / limitations:**
- Demo identity selector is a temporary local mechanism; real login/roles are out of scope (Week 14 / NFR-03).
- "Exactly 24 hours before start" is allowed (documented assumption, per team rule in requirements notes).
- Timezone is Europe/Tirane; comparisons use timezone-aware DateTimeImmutable.
- Cancelled records are retained (not deleted).
- No email/SMS notification side effects.
- Demo fixtures are deterministic; use explicit `DEMO_NOW=2030-01-07 09:00:00` only for local demo/manual testing.

## 11. How to run FR-06 cancellation demo

```bash
composer install
php -dextension=pdo_sqlite -dextension=sqlite3 bin/setup.php --fresh
# Normal operation (real clock): do not set DEMO_NOW.
# Deterministic local demo only:
#   Windows PowerShell: $env:DEMO_NOW='2030-01-07 09:00:00'
#   bash: DEMO_NOW='2030-01-07 09:00:00'
php -dextension=pdo_sqlite -dextension=sqlite3 -S 127.0.0.1:8080 -t public
```

Open: `http://127.0.0.1:8080/appointments/cancel`

**Demo script (checkpoint, deterministic):** start server with `DEMO_NOW=2030-01-07 09:00:00`.
1. Select **Patient 1 (Elira Hoxha)**. Click Cancel on appointment **#1** (>24h, 2030-01-09 10:00). Expect green success and status becomes CANCELLED.
2. As Patient 1, click Cancel on **#2** (exactly 24h, 2030-01-08 09:00). Expect success (boundary allowed).
3. As Patient 1, click Cancel on **#3** (<24h, 2030-01-07 12:00). Expect refusal: "please contact reception to cancel this appointment".
4. Switch actor to **Receptionist (demo)**. Cancel **#3**. Expect success (receptionist can cancel inside 24h).
5. Switch to **Patient 1**. Try to cancel **#4** (belongs to Patient 2). Expect refusal: "you cannot cancel this appointment".
6. Try to cancel **#5** (already cancelled). Expect refusal: "this appointment is already cancelled".

**Actual POST route (used by the form):** `POST /appointments/{appointmentId}/cancel` with fields `appointment_id`, `actor`, `csrf_token`.

**Tests:**
```bash
php -dextension=pdo_sqlite -dextension=sqlite3 vendor/bin/phpunit --testdox
```
