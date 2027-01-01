# Jardis Audit

![Build Status](https://github.com/jardisSupport/audit/actions/workflows/ci.yml/badge.svg)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE.md)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.3-777BB4.svg)](https://www.php.net/)
[![PHPStan Level](https://img.shields.io/badge/PHPStan-Level%208-brightgreen.svg)](phpstan.neon)
[![PSR-12](https://img.shields.io/badge/Code%20Style-PSR--12-blue.svg)](phpcs.xml)

> Part of **[Jardis](https://jardis.io)** — the Domain-Driven Design platform for PHP. You model your domain; Jardis generates the production-ready hexagonal code (DTOs, Command/Query handlers, repositories, persistence). This package is part of the open-source foundation that generated code runs on.

**An append-only audit log without framework coupling.** It keeps who changed what on a record and when, inside the transaction of the change: one entry per operation, paged per record, with a list of deleted records and a way to empty personal content. Built from `jardissupport/dbquery`, `jardissupport/repository` and `jardissupport/data`. No HTTP layer, no user model, no transaction of its own. Pure support package.

---

## Why This Package?

- **One class to learn** — `AuditStore` with four methods. `CollectChanges` turns a row into changes, `DescribeEntry` an entry into an answer, everything else is data
- **Complete or not at all** — the entry is written in the transaction of the save
- **One entry per operation** — several saves are read as one, first old and last new value per field
- **Append-only** — `clear()` empties content, nothing else touches a row
- **MySQL, MariaDB, PostgreSQL, SQLite** — one DDL file per dialect

---

## Installation

```bash
composer require jardissupport/audit
```

`jardissupport/migration` applies the table by itself. Without it, run the file of your dialect from `resources/sql/` (`mysql.sql`, `pgsql.sql`, `sqlite.sql`) once.

---

## Quick Start

```php
use JardisSupport\Audit\AuditStore;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Operation;
use JardisSupport\Audit\Data\Part;
use JardisSupport\Audit\Data\Record;
use JardisSupport\Audit\Data\RecordEvent;

$store = new AuditStore($connection);       // DbConnectionInterface; table name optional, default 'audit_entries'

$booking   = new Record('north', 'Hotel.booking', '1001');          // tenant, kind, id
$operation = new Operation($uuid7, 'Booking.Rebook', actor: '7');   // actor null: nobody signed in

// inside the transaction of the save, on its connection
$store->write($booking, $operation, RecordEvent::Changed, [
    FieldChange::value('departure', '2027-01-03', '2027-01-05'),
    FieldChange::value('extraBed', false, true, new Part('room', '12', 'Room 12')),
    FieldChange::secret('doorCode'),              // takes no value, so none is stored
    FieldChange::reference('guestId', 44, 45),    // stored, to be shown as "changed"
    FieldChange::grant('5', null, 'edit'),        // group 5: no access -> edit
], key: 'B-2027-1');

$page = $store->entriesOf($booking, limit: 20, offset: 0);          // Page: items, total, limit, offset
$page->items[0]->changes;                                           // list<FieldChange>, merged per field

$store->deletedOf('north', 'Hotel.booking', 20, 0, key: 'B-2027-1');  // Page of DeletedRecord
$store->deletedRecord('north', 'Hotel.booking', $entry);             // by DeletedRecord::$entry, or null
$store->clear($booking, actor: '9');                                // number of rows emptied
```

Instead of naming each change, let `CollectChanges` compare the values of a row:

```php
use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Handler\Change\CollectChanges;

$changes = (new CollectChanges())(
    ['departure' => '2027-01-05', 'door_code' => 'x2', 'updated_at' => $now],   // written columns; null: row deleted
    ['departure' => '2027-01-03', 'door_code' => 'x1', 'updated_at' => $then],  // old values
    ['door_code' => ChangeType::Secret, 'updated_at' => null],                  // null: not kept; not named: Value
);                                                                              // departure and door_code
```

An entry as the answer for the outside, with names instead of columns:

```php
use JardisSupport\Audit\Handler\Entry\DescribeEntry;

(new DescribeEntry())($page->items[0], 'booking', [
    'booking' => [
        'departure' => ['name' => 'departure', 'label' => 'Departure', 'wire' => 'date'],
        'doorCode'  => ['name' => 'doorCode', 'hidden' => true],      // never with values
    ],
    'room' => ['id' => ['name' => 'id', 'row' => true]],              // shown as created or deleted
], ['Booking.Rebook' => 'Rebook', 'room' => 'Room']);
// ['action' => ['name' => 'Booking.Rebook', 'label' => 'Rebook'], 'occurredAt' => '2027-01-03T08:30:00+00:00', ...,
//  'changes' => [['part' => null, 'type' => 'value', 'field' => [...], 'old' => '2027-01-03', 'new' => '2027-01-05'], ...]]
```

## Behaviour

- **One entry per operation.** All saves that share an operation id are read as one entry: per field the first old and the last new value. A field that ends with its first value drops out; the entry stays. Paging counts operations, so an entry is always complete on its page.
- **Order of writing.** Entries are sorted by `id`, never by time.
- **Without grants.** `entriesOf($record, $limit, grants: false)` leaves out the changes of access grants without a trace, for readers who may not see them: an operation that changed nothing else is missing from items and `total`, also after clearing; order and time of the others come from their remaining rows. Who may see them is your decision.
- **No-op saves.** `RecordEvent::Changed` without changes writes nothing; `Created` and `Deleted` always write.
- **Created and deleted mean the record itself.** Changing, adding or removing a part (row below the record) or a companion (note, attachment) is `RecordEvent::Changed` of the record, with a `Part` in the change.
- **Deleted records.** `deletedOf()` never lists a record that exists. Address a row by `DeletedRecord::$entry`, never by its operation: one operation can delete several records. When an id is given out again, the new record starts a new log and the former one is not shown in it; `clear()` empties both.
- **Clearing.** Changes and business key of all rows written so far become `NULL`; operation, action, actor and time stay, and when and by whom it was cleared is noted. Change or delete first, clear last, in one transaction. A second clear keeps the first note.
- **Values** are `string|int|float|bool|null` and compare strictly (`5` is not `'5'`): pass them in one normalised form. Bytes that are no UTF-8 are replaced by U+FFFD, the save does not fail.
- **Changes of a row.** `CollectChanges` runs over the written columns (`$new`, column => value); `$old` may hold more, a missing old value is `null`. `$new === null` means deleted: all columns of `$old`, without a new value. `$forms` (column => `ChangeType` or `null`) says how a column is kept: `Secret` without values, `Reference` as a number, `null` not at all, not named = `Value`. `Grant` is not allowed here. Strictly equal values are no change.
- **Answer for the outside.** `DescribeEntry` returns `action {name, label}`, `occurredAt`, `actor`, `event` (`created|changed|deleted`), `clearedAt`, `clearedBy`, `changes`. `actor`, `clearedBy` and the `group` of a grant are the stored numbers as text; the caller resolves them. Operation id, business key and the id of a part are not in the answer. A missing label is the name.
- **Shape of a described change.** `part` (`{name, label, key}` or `null`), `type`, and by type:
  - `value`: `field {name, label}`, `old`, `new`, both in the `wire` format (`date`, `date-time`, `time`, `boolean` of `jardissupport/data` `ProjectWire`; without one as stored). What does not fit the format becomes `null`.
  - `secret`, `reference`: `field` only. `hidden`: `field` only; the column was stored with its values and is hidden today, read it as "changed".
  - `created`, `deleted`: neither `field` nor values; the `row` column (number of the row) of a part began or ended. The `row` column of the record itself is left out.
  - `grant`: `group`, `old`, `new` (levels), no `field`.
  - A part or column missing in `$fields` keeps its technical name and stored type, without values.

---

## The Table

| Column | MySQL / MariaDB | PostgreSQL | SQLite | Meaning |
|---|---|---|---|---|
| `id` | `BIGINT` auto increment, primary key | `BIGINT` identity, primary key | `INTEGER` autoincrement, primary key | order of writing |
| `tenant` | `VARCHAR(191)` | `VARCHAR(191)` | `TEXT` | `''` where there are no tenants |
| `kind` | `VARCHAR(191)` | `VARCHAR(191)` | `TEXT` | kind of record |
| `record_id` | `VARCHAR(191)` | `VARCHAR(191)` | `TEXT` | number or UUID |
| `record_key` | `TEXT`, null | `TEXT`, null | `TEXT`, null | business key at that time |
| `event` | `SMALLINT` | `SMALLINT` | `INTEGER` | 1 = created, 2 = changed, 3 = deleted, 4 = changed, access grants only (read as `RecordEvent::Changed`) |
| `operation_id` | `VARCHAR(36)` | `VARCHAR(36)` | `TEXT` | joins the saves of one operation |
| `action` | `VARCHAR(255)` | `VARCHAR(255)` | `TEXT` | outermost action |
| `actor` | `VARCHAR(191)`, null | `VARCHAR(191)`, null | `TEXT`, null | user, null = nobody signed in |
| `occurred_at` | `DATETIME(6)` | `TIMESTAMP(6)` | `TEXT` | UTC |
| `changes` | `JSON`, null | `JSON`, null | `TEXT`, null | list of field changes, null = cleared |
| `cleared_at` | `DATETIME(6)`, null | `TIMESTAMP(6)`, null | `TEXT`, null | UTC |
| `cleared_by` | `VARCHAR(191)`, null | `VARCHAR(191)`, null | `TEXT`, null | user, null = nobody signed in |

Indexes: `idx_audit_entries_record (tenant, kind, record_id, id)` for the log of a record and `idx_audit_entries_event (tenant, kind, event, id)` for the deleted records. MySQL and MariaDB compare by `utf8mb4_bin`, so upper and lower case differ as on the other databases.

---

## Architecture

```
AuditStore (Orchestrator)
  ├── Handler/Entry/WriteEntry        append one row per save
  ├── Handler/Entry/FindEntries       page of operations, then their rows, one entry each
  │     ├── FindFirstId               where the log of the present record begins
  │     ├── FindOperations, CountOperations, FindRows
  │     └── BuildEntry                rows of one operation -> Entry
  ├── Handler/Deleted/FindDeleted     page of deleted records (SelectDeleted: the set)
  └── Handler/Entry/ClearRecord       empty content and key, note who and when

Handler/Entry/   DescribeEntry (called directly, after entriesOf()) -> Handler/Change/DescribeChange -> ProjectValues
Handler/Change/  CollectChanges (called directly, before write()), EncodeChanges, DecodeChanges, MergeChanges, NarrowReference
Handler/Time/    FormatUtcNow, ParseUtc
Handler/Table/   AssertTableName
Data/  Record, Operation, RecordEvent, FieldChange, ChangeType, Part, Entry, DeletedRecord, Page
```

---

## What This Package Does NOT Do

- **No transaction of its own** — call it on the connection and inside the transaction of the save, then both commit or roll back together
- **No other way to change or remove rows** than `clear()`; no retention, no undo
- **No reading of old states** — you pass the changes, or the old and new values of a row to `CollectChanges`
- **No access check and no names of its own** — who may read, and how users and groups are called, is your domain; names of fields, parts and actions you pass to `DescribeEntry`
- **No removal of secrets from your data** — use `FieldChange::secret()`, and never put a secret in a key or `Part`
- **No table creation** — `jardissupport/migration` finds `resources/sql/`, or you run the DDL

---

## Development

```bash
cp .env.example .env    # One-time setup
make install             # Install dependencies
make phpunit             # Run tests (starts MariaDB, MySQL and PostgreSQL services; SQLite needs no service)
make phpstan             # Static analysis (Level 8)
make phpcs               # Coding standards (PSR-12)
```

---

## Documentation

Full documentation, guides, and API reference:

**[docs.jardis.io/en/support/audit](https://docs.jardis.io/en/support/audit)**

---

## License

[MIT License](LICENSE.md) — free for any use, including commercial.

<!-- BEGIN jardis/dev-skills README block — do not edit by hand -->
## AI-Assisted Development

This package ships with a skill for Claude Code, Cursor, Continue, and Aider. Install it in your consuming project:

```bash
composer require --dev jardis/dev-skills
```

More details: <https://docs.jardis.io/en/skills>
<!-- END jardis/dev-skills README block -->
