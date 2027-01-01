<?php

declare(strict_types=1);

namespace JardisSupport\Audit;

use Closure;
use JardisSupport\Audit\Data\DeletedRecord;
use JardisSupport\Audit\Data\Entry;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Operation;
use JardisSupport\Audit\Data\Page;
use JardisSupport\Audit\Data\Record;
use JardisSupport\Audit\Data\RecordEvent;
use JardisSupport\Audit\Handler\Change\DecodeChanges;
use JardisSupport\Audit\Handler\Change\EncodeChanges;
use JardisSupport\Audit\Handler\Change\MergeChanges;
use JardisSupport\Audit\Handler\Deleted\FindDeleted;
use JardisSupport\Audit\Handler\Deleted\SelectDeleted;
use JardisSupport\Audit\Handler\Entry\BuildEntry;
use JardisSupport\Audit\Handler\Entry\ClearRecord;
use JardisSupport\Audit\Handler\Entry\CountOperations;
use JardisSupport\Audit\Handler\Entry\FindEntries;
use JardisSupport\Audit\Handler\Entry\FindFirstId;
use JardisSupport\Audit\Handler\Entry\FindOperations;
use JardisSupport\Audit\Handler\Entry\FindRows;
use JardisSupport\Audit\Handler\Entry\WriteEntry;
use JardisSupport\Audit\Handler\Table\AssertTableName;
use JardisSupport\Audit\Handler\Time\FormatUtcNow;
use JardisSupport\Audit\Handler\Time\ParseUtc;
use JardisSupport\Contract\DbConnection\DbConnectionInterface;
use JardisSupport\Repository\Handler\QueryExecutor;

/**
 * Orchestrates the append-only log of records on a database connection via jardissupport/dbquery.
 *
 * One row per save says who did what to a record and when; the rows of one operation are read as one entry. The store
 * opens no transaction: called on the connection of the save, log and change commit or roll back together. Rows are
 * never changed or removed, except that clear() empties their content. The table DDL ships in
 * resources/sql/<driver>.sql.
 */
final class AuditStore
{
    private readonly Closure $writeEntry;
    private readonly Closure $findEntries;
    private readonly Closure $findDeleted;
    private readonly Closure $clearRecord;

    public function __construct(DbConnectionInterface $connection, string $table = 'audit_entries')
    {
        $table = (new AssertTableName())->__invoke($table);
        $executor = new QueryExecutor($connection);
        $now = (new FormatUtcNow())->__invoke(...);
        $parseUtc = (new ParseUtc())->__invoke(...);
        $buildEntry = new BuildEntry(
            (new DecodeChanges())->__invoke(...),
            (new MergeChanges())->__invoke(...),
            $parseUtc,
        );

        $this->writeEntry = (new WriteEntry(
            $executor,
            $table,
            (new EncodeChanges())->__invoke(...),
            $now,
        ))->__invoke(...);
        $this->findEntries = (new FindEntries(
            (new FindFirstId($executor, $table))->__invoke(...),
            (new FindOperations($executor, $table))->__invoke(...),
            (new CountOperations($executor, $table))->__invoke(...),
            (new FindRows($executor, $table))->__invoke(...),
            $buildEntry->__invoke(...),
        ))->__invoke(...);
        $this->findDeleted = (new FindDeleted(
            $executor,
            (new SelectDeleted($table))->__invoke(...),
            $parseUtc,
        ))->__invoke(...);
        $this->clearRecord = (new ClearRecord($executor, $table, $now))->__invoke(...);
    }

    /**
     * Appends one entry for one save, including the changes of its parts and its access grants. Changing nothing on an
     * existing record (RecordEvent::Changed without changes) writes nothing.
     *
     * @param list<FieldChange> $changes
     * @param ?string $key business key of the record, if it is known
     */
    public function write(
        Record $record,
        Operation $operation,
        RecordEvent $event,
        array $changes,
        ?string $key = null,
    ): void {
        ($this->writeEntry)($record, $operation, $event, $changes, $key);
    }

    /**
     * One page of the log of a record, the latest operation first; each operation is one entry, complete on its page.
     * Without $grants the changes of access grants are left out without a trace: an operation that changed nothing else
     * is missing from items and total, and order and time of the others come from their remaining rows.
     *
     * @return Page<Entry>
     */
    public function entriesOf(Record $record, int $limit, int $offset = 0, bool $grants = true): Page
    {
        return ($this->findEntries)($record, $limit, $offset, $grants);
    }

    /**
     * One page of the records of a kind that were deleted, the latest delete first; $key keeps only those whose
     * business key at the delete equals it. A record that exists never appears.
     *
     * @return Page<DeletedRecord>
     */
    public function deletedOf(string $tenant, string $kind, int $limit, int $offset = 0, ?string $key = null): Page
    {
        return ($this->findDeleted)($tenant, $kind, $limit, $offset, $key);
    }

    /**
     * The deleted record behind the entry number of a row of deletedOf(); null when the number is no delete of that
     * tenant and kind, or when the record exists again.
     */
    public function deletedRecord(string $tenant, string $kind, int $entry): ?DeletedRecord
    {
        return ($this->findDeleted)($tenant, $kind, 1, 0, null, $entry)->items[0] ?? null;
    }

    /**
     * Empties every value and the business key in all entries of the record and notes when and by whom (null: nobody
     * signed in). Who, when and action of the entries stay. Returns the number of rows emptied by this call; entries
     * written afterwards are not affected, so change or delete first and clear last.
     */
    public function clear(Record $record, ?string $actor): int
    {
        return ($this->clearRecord)($record, $actor);
    }
}
