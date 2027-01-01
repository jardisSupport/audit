# Changelog

All notable changes to `jardissupport/audit` are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versioning follows [SemVer](https://semver.org/).

## [Unreleased]

## [1.0.0] - 2027-01-01

First stable release. No code change against 0.1.5: the public API and the table `audit_entries` are now fixed and
follow SemVer.

## [0.1.5] - 2027-01-01

### Added

- `AuditStore::entriesOf()` takes `bool $grants = true`. With `false` the changes of access grants are left out without
  a trace: an operation that changed nothing else is missing from items and total, also after clearing.

### Changed

- A change made of access grants only is stored with `event` 4 and still read as `RecordEvent::Changed`. Rows written
  before keep 2: without grants they appear as an entry without changes.
- `AuditStore::deletedRecord()` runs one query instead of two.

## [0.1.4] - 2027-01-01

### Added

- `DeletedRecord::$entry`, the number of the delete entry, and `AuditStore::deletedRecord()`, which finds a deleted
  record by it. One operation can delete several records, so its id is no address; the number is, also after clearing.

## [0.1.3] - 2027-01-01

### Added

- `Handler\Entry\DescribeEntry`: turns a read `Entry` into the answer for the outside, with names and labels instead of
  columns and values in wire format. Secrets, references and columns hidden today come without values.
- Requires `jardissupport/data` ^1.6 (`ProjectWire`).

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
