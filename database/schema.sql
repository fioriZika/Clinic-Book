CREATE TABLE IF NOT EXISTS doctors (
    id        INTEGER PRIMARY KEY,
    name      TEXT NOT NULL,
    specialty TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS patients (
    id            INTEGER PRIMARY KEY,
    name          TEXT NOT NULL,
    phone         TEXT NOT NULL,
    email         TEXT NOT NULL,
    date_of_birth TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS appointments (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    doctor_id  INTEGER NOT NULL REFERENCES doctors (id),
    patient_id INTEGER NOT NULL REFERENCES patients (id),
    start_at   TEXT NOT NULL,
    end_at     TEXT NOT NULL,
    status     TEXT NOT NULL CHECK (status IN ('BOOKED', 'CANCELLED', 'ATTENDED', 'NO_SHOW')),
    created_at TEXT NOT NULL
);

-- FR-04: at most one BOOKED appointment per doctor and slot.
CREATE UNIQUE INDEX IF NOT EXISTS ux_appointment_booked_slot
    ON appointments (doctor_id, start_at)
    WHERE status = 'BOOKED';

CREATE INDEX IF NOT EXISTS ix_appointment_doctor_day
    ON appointments (doctor_id, status, start_at);

CREATE INDEX IF NOT EXISTS ix_appointment_patient
    ON appointments (patient_id, status, start_at);

CREATE TABLE IF NOT EXISTS blocked_periods (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    doctor_id INTEGER NOT NULL REFERENCES doctors (id),
    start_at  TEXT NOT NULL,
    end_at    TEXT NOT NULL,
    reason    TEXT NOT NULL DEFAULT ''
);
