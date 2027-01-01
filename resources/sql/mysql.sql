-- jardissupport/audit: append-only log table for AuditStore (MySQL / MariaDB)
-- One row = one save of one record; the rows of one operation_id are read as one entry, ordered by id, never by time.
-- event: 1 = created, 2 = changed, 3 = deleted (the record itself, never a part or companion of it),
-- 4 = changed, access grants only (written and read by the package alone; shown as changed).
-- changes is a JSON list; cleared rows hold NULL in changes and record_key. Times are UTC. Default name: audit_entries.
CREATE TABLE IF NOT EXISTS audit_entries (
    id           BIGINT NOT NULL AUTO_INCREMENT,
    tenant       VARCHAR(191) NOT NULL,
    kind         VARCHAR(191) NOT NULL,
    record_id    VARCHAR(191) NOT NULL,
    record_key   TEXT         NULL,
    event        SMALLINT     NOT NULL,
    operation_id VARCHAR(36)  NOT NULL,
    action       VARCHAR(255) NOT NULL,
    actor        VARCHAR(191) NULL,
    occurred_at  DATETIME(6)  NOT NULL,
    changes      JSON         NULL,
    cleared_at   DATETIME(6)  NULL,
    cleared_by   VARCHAR(191) NULL,
    PRIMARY KEY (id),
    KEY idx_audit_entries_record (tenant, kind, record_id, id),
    KEY idx_audit_entries_event (tenant, kind, event, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
