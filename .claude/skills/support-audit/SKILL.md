---
name: support-audit
description: Append-only audit log on a SQL table — who changed what on a record and when, one entry per operation, paged log of a record, list of deleted records, clearing of personal content, an entry as JSON answer. Use for AuditStore, Operation, FieldChange, DescribeEntry, jardissupport/audit.
user-invocable: false
zone: post-active
persona: C
prerequisites: [foundation-architecture, foundation-patterns, support-data, support-dbquery, support-repository]
next: []
---

# AUDIT_COMPONENT_SKILL
> `jardissupport/audit` | NS: `JardisSupport\Audit` | No HTTP, no session, no user model, no transaction of its own | PHP 8.3+

## ARCHITECTURE
One Orchestrator `AuditStore` in `src/` root; each method delegates to one Closure (invokable handler under `src/Handler/{Entry,Deleted,Change,Time,Table}/`) bound in the constructor. `Handler/Change/CollectChanges` stands beside it and is called directly, by generated code once per row; so is `Handler/Entry/DescribeEntry`, once per read entry. SQL is built with `jardissupport/dbquery`, run through `jardissupport/repository` `QueryExecutor`.

## API / SIGNATURES
```php
new AuditStore(DbConnectionInterface $connection, string $table = 'audit_entries')

public function write(Record $record, Operation $operation, RecordEvent $event, array $changes, ?string $key = null): void  // @param list<FieldChange>
public function entriesOf(Record $record, int $limit, int $offset = 0, bool $grants = true): Page                  // Page<Entry>, latest operation first
public function deletedOf(string $tenant, string $kind, int $limit, int $offset = 0, ?string $key = null): Page     // Page<DeletedRecord>, latest delete first
public function deletedRecord(string $tenant, string $kind, int $entry): ?DeletedRecord                             // by DeletedRecord::$entry; null when it exists again
public function clear(Record $record, ?string $actor): int                                                         // rows emptied by this call

// Handler/Change/CollectChanges: the values of one stored or deleted row -> list<FieldChange> for write()
public function __invoke(?array $new, array $old, array $forms, ?Part $part = null): array

// Handler/Entry/DescribeEntry: an Entry as the answer for the outside, ready for JSON
public function __invoke(Entry $entry, string $root, array $fields, array $labels = []): array
// $fields: part name => column => array{name: string, label?: string, wire?: string, hidden?: bool, row?: bool}; $root: its key for changes without a part
// $labels: name of an action or a part => label
```

## DATA CLASSES (`src/Data/`, all `final readonly`)
```php
new Record(string $tenant, string $kind, string $id)                     // empty kind or id -> InvalidArgumentException; tenant may be ''
new Operation(string $id, string $action, ?string $actor = null)         // empty id or action -> InvalidArgumentException; id: UUID, max 36
new Part(string $name, string $id, ?string $key = null)                  // row below the record, or a companion of it

enum RecordEvent: int { case Created = 1; case Changed = 2; case Deleted = 3; }
enum ChangeType: string { case Value = 'value'; case Secret = 'secret'; case Reference = 'reference'; case Grant = 'grant'; }

// FieldChange: private constructor; public $type, $field, $old, $new, ?Part $part
FieldChange::value(string $field, string|int|float|bool|null $old, string|int|float|bool|null $new, ?Part $part = null)
FieldChange::secret(string $field, ?Part $part = null)                   // takes no value
FieldChange::reference(string $field, string|int|null $old, string|int|null $new, ?Part $part = null)
FieldChange::grant(string $group, string|int|null $oldLevel, string|int|null $newLevel)   // $field = group

Entry          { Operation $operation; RecordEvent $event; DateTimeImmutable $occurredAt; ?string $key; array $changes; ?DateTimeImmutable $clearedAt; ?string $clearedBy }
DeletedRecord  { string $id; ?string $key; Operation $operation; DateTimeImmutable $occurredAt; ?DateTimeImmutable $clearedAt; ?string $clearedBy; int $entry }
Page           { array $items; int $total; int $limit; int $offset }      // form of generated lists; negative limit or offset counts as 0
```

## TABLE (`resources/sql/{mysql,pgsql,sqlite}.sql`)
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

`jardissupport/migration` applies the file. The table name is a constructor argument (plain identifier, optionally `schema.table`; anything else -> `InvalidArgumentException`).

## USAGE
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

## RULES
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

## DOES NOT DO
- **No transaction of its own** — call it on the connection and inside the transaction of the save, then both commit or roll back together
- **No other way to change or remove rows** than `clear()`; no retention, no undo
- **No reading of old states** — you pass the changes, or the old and new values of a row to `CollectChanges`
- **No access check and no names of its own** — who may read, and how users and groups are called, is your domain; names of fields, parts and actions you pass to `DescribeEntry`
- **No removal of secrets from your data** — use `FieldChange::secret()`, and never put a secret in a key or `Part`
- **No table creation** — `jardissupport/migration` finds `resources/sql/`, or you run the DDL
