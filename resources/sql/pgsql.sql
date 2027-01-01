-- jardissupport/audit: append-only log table for AuditStore (PostgreSQL)
-- One row = one save of one record; the rows of one operation_id are read as one entry, ordered by id, never by time.
-- event: 1 = created, 2 = changed, 3 = deleted (the record itself, never a part or companion of it),
-- 4 = changed, access grants only (written and read by the package alone; shown as changed).
-- changes is a JSON list; cleared rows hold NULL in changes and record_key. Times are UTC. Default name: audit_entries.
CREATE TABLE IF NOT EXISTS audit_entries (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    tenant       VARCHAR(191) NOT NULL,
    kind         VARCHAR(191) NOT NULL,
    record_id    VARCHAR(191) NOT NULL,
    record_key   TEXT         NULL,
    event        SMALLINT     NOT NULL,
    operation_id VARCHAR(36)  NOT NULL,
    action       VARCHAR(255) NOT NULL,
    actor        VARCHAR(191) NULL,
    occurred_at  TIMESTAMP(6) NOT NULL,
    changes      JSON         NULL,
    cleared_at   TIMESTAMP(6) NULL,
    cleared_by   VARCHAR(191) NULL
);
CREATE INDEX IF NOT EXISTS idx_audit_entries_record ON audit_entries (tenant, kind, record_id, id);
CREATE INDEX IF NOT EXISTS idx_audit_entries_event ON audit_entries (tenant, kind, event, id);
