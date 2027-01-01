# Changelog

All notable changes to `jardissupport/audit` are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versioning follows [SemVer](https://semver.org/).

## [Unreleased]

## [0.1.2] - 2027-01-01

### Added

- `Handler\Change\CollectChanges`: turns the values of one stored or deleted row into its list of `FieldChange`, each
  column by its form (`Value`, `Secret`, `Reference`, or not kept).

## [0.1.1] - 2027-01-01

### Added

- `AuditStore`: `write()` appends one entry per save, `entriesOf()` pages the log of a record with one entry per
  operation, `deletedOf()` pages the deleted records of a kind, `clear()` empties content and business key of a record.
- Value objects `Record`, `Operation`, `FieldChange`, `Part`, `Entry`, `DeletedRecord`, `Page` and the enums
  `RecordEvent`, `ChangeType`.
- Table `audit_entries` for MySQL / MariaDB, PostgreSQL and SQLite in `resources/sql/`. Until 1.0 the table may change.
