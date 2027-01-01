<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use JardisSupport\Audit\Data\Record;
use JardisSupport\Audit\Data\RecordEvent;
use JardisSupport\Contract\DbQuery\DbPreparedQueryInterface;
use JardisSupport\DbQuery\DbQuery;
use JardisSupport\Repository\Handler\QueryExecutor;

/**
 * Where the log of the present record begins: its last "created" entry. An id that was given out again after a delete
 * starts a new log, so nobody reads the former record through the new one. Without such an entry it is the first row.
 */
final class FindFirstId
{
    public function __construct(
        private readonly QueryExecutor $executor,
        private readonly string $table,
    ) {
    }

    public function __invoke(Record $record): int
    {
        $prepared = (new DbQuery())
            ->select('MAX(id) AS first_id')
            ->from($this->table)
            ->where('tenant')->equals($record->tenant)
            ->and('kind')->equals($record->kind)
            ->and('record_id')->equals($record->id)
            ->and('event')->equals(RecordEvent::Created->value)
            ->sql($this->executor->getDialect(), prepared: true);
        \assert($prepared instanceof DbPreparedQueryInterface);

        return (int) ($this->executor->fetchOne($prepared)['first_id'] ?? 0);
    }
}
