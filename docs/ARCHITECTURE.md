# Architecture — ClinicBook

**Author:** Dajana Bardhi  
**Week 7 deliverable:** architecture, Slim skeleton, two design patterns and tests for the availability and booking part.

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

Client–server and pipe-and-filter are not used: one clinic runs on one server, and booking is an interactive transaction rather than a data-processing pipeline. The Week 7 design patterns (Strategy and Observer) are described separately in §6.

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
├── Service/                     BookingService, Clock, RepeatNoShowPolicy,
│                                BookingAuditListener, BookingCommand
├── Domain/                      Appointment, TimeSlot, Doctor, Patient, Role,
│                                AppointmentBookedListener, NoShowPolicy, ...
└── Repository/                  interfaces
    ├── InMemory/                test implementations
    └── Sqlite/                  SQLite implementations
tests/
├── ArchitectureTest.php         layer test
└── BookingServiceTest.php       FR-02..FR-05, FR-09, FR-17 + observer spy
var/clinic.sqlite                local database (not committed)
var/bookings.log                 audit log written by the Observer (not committed)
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

## 6. Design patterns

Week 7 asks for **at least two patterns where they help**; the course hint for ClinicBook is Strategy + Observer. Both are small here and sit behind interfaces, so the booking rules stay unchanged.

| Pattern | Problem it solves here | Where it is | Trade-off |
| --- | --- | --- | --- |
| **Strategy** — `NoShowPolicy` | FR-09 is a rule that may change (e.g. the 90-day window) and receptionists must be able to override it. | `src/Domain/NoShowPolicy.php` (interface, operations only), `src/Service/RepeatNoShowPolicy.php` (the current rule), used by `BookingService::book()`. | The rule can be swapped without editing the service; the cost is one extra interface and class. |
| **Observer** — `AppointmentBookedListener` | After a booking, other parts may need to react (audit log now, reminders later) without `BookingService` knowing them. | `src/Domain/AppointmentBookedListener.php`, `BookingService::attach()` / `notify()`, concrete `BookingAuditListener` wired in `public/index.php`. | New listeners can be added freely; notifications are synchronous, so order matters if one listener depends on another. |

```php
// public/index.php — composition root wires both patterns in one place
$booking = new BookingService($appointments, $doctors, $patients, new SystemClock(),
    new RepeatNoShowPolicy($appointments));   // Strategy

$booking->attach(new BookingAuditListener($writeLine)); // Observer
```

We did **not** add Façade, Decorator or Iterator just to collect patterns (Week 7: "use a pattern where it helps"): `BookingService` is already the single door for the controllers, the audit log is added as an observer rather than by wrapping a repository, and PHP's built-in `foreach` handles collection traversal.

## 7. Routes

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

## 8. Traceability

| Requirement | Code |
| --- | --- |
| FR-02 — free slots | `TimeSlot::forDay()`, `BookingService::freeSlots()`, `DoctorSlotController` |
| FR-03 — book | `BookingService::book()`, `AppointmentController` |
| FR-04 — no double booking | `findByDoctorAndStart()`, `ux_appointment_booked_slot`, `BookingRefused::slotTaken()` |
| FR-05 — max 2 future | `AppointmentRepository::countFutureBooked()` |
| FR-09 — no-show rule | `AppointmentRepository::countNoShowsSince()`, `RepeatNoShowPolicy`, `Role::PATIENT` check |
| FR-17 — no overlap | `AppointmentRepository::patientHasOverlap()` |
| NFR-01 — efficiency | day-range queries, `ix_appointment_doctor_day`, `ix_appointment_patient` |
| NFR-02 — usability | one `POST /appointments` request for the whole booking |
| NFR-04 — organisational | PSR-4, PHPUnit, `tests/ArchitectureTest.php`, `tests/BookingServiceTest.php` |
| Patterns (Week 7) | `NoShowPolicy` (Strategy), `AppointmentBookedListener` (Observer) — see §6 |

## 9. Running and testing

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

Tests:

```bash
vendor/bin/phpunit
```

The suite is green (6 tests): the domain depends on no other layer, the service does not depend on the web layer, the booking rules pass with an in-memory repository and a fixed clock, and a spy proves the Observer fires after a booking.

## 10. What is intentionally not in this slice

- FR-06 cancellation, FR-07 doctor schedule, FR-08 attendance and FR-12 reports — other team members' features.
- FR-10 blocking periods: the table and the slot filter already support it, but there is no admin route yet.
- FR-16 reschedule: modelled in the Week 6 diagrams; not routed yet because it is a Could requirement.
- Login, password hashing and real role checks (NFR-03) — Week 14.
- HTML interface — the JSON API is enough for the Week 7 checkpoint.
