-- jardissupport/audit: append-only log table for AuditStore (SQLite)
-- One row = one save of one record; the rows of one operation_id are read as one entry, ordered by id, never by time.
-- event: 1 = created, 2 = changed, 3 = deleted (the record itself, never a part or companion of it),
-- 4 = changed, access grants only (written and read by the package alone; shown as changed).
-- changes is a JSON list; cleared rows hold NULL in changes and record_key. Times are UTC. Default name: audit_entries.
CREATE TABLE IF NOT EXISTS audit_entries (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    tenant       TEXT         NOT NULL,
    kind         TEXT         NOT NULL,
    record_id    TEXT         NOT NULL,
    record_key   TEXT         NULL,
    event        INTEGER      NOT NULL,
    operation_id TEXT         NOT NULL,
    action       TEXT         NOT NULL,
    actor        TEXT         NULL,
    occurred_at  TEXT         NOT NULL,
    changes      TEXT         NULL,
    cleared_at   TEXT         NULL,
    cleared_by   TEXT         NULL
);
CREATE INDEX IF NOT EXISTS idx_audit_entries_record ON audit_entries (tenant, kind, record_id, id);
CREATE INDEX IF NOT EXISTS idx_audit_entries_event ON audit_entries (tenant, kind, event, id);
