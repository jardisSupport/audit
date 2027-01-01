# jardissupport/audit

Append-only audit log on a SQL table: who changed what on a record and when, written in the transaction of the change. One Orchestrator following the Closure-Orchestrator Pattern: `AuditStore`. No HTTP layer, no user model, no framework coupling, no transaction of its own.

## Usage essentials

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
- **Value objects:** `Record(tenant, kind, id)` (kind and id not empty; tenant may be `''`), `Operation(id, action, ?actor)` (immutable, made to travel in a run context; id at most 36 characters), `FieldChange::value|secret|reference|grant(...)`, `Part(name, id, ?key)`.
- **Table:** `resources/sql/{mysql,pgsql,sqlite}.sql`, applied by `jardissupport/migration`.

## Does not do

- **No transaction of its own** — call it on the connection and inside the transaction of the save, then both commit or roll back together
- **No other way to change or remove rows** than `clear()`; no retention, no undo
- **No reading of old states** — you pass the changes, or the old and new values of a row to `CollectChanges`
- **No access check and no names of its own** — who may read, and how users and groups are called, is your domain; names of fields, parts and actions you pass to `DescribeEntry`
- **No removal of secrets from your data** — use `FieldChange::secret()`, and never put a secret in a key or `Part`
- **No table creation** — `jardissupport/migration` finds `resources/sql/`, or you run the DDL

## Full reference

https://docs.jardis.io/en/support/audit
