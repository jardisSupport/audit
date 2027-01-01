<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use JardisSupport\Audit\Data\Record;
use JardisSupport\Contract\DbQuery\DbPreparedQueryInterface;
use JardisSupport\Contract\DbQuery\DbQueryBuilderInterface;
use JardisSupport\DbQuery\DbQuery;
use JardisSupport\Repository\Handler\QueryExecutor;

/** How many operations touched a record. */
final class CountOperations
{
    public function __construct(
        private readonly QueryExecutor $executor,
        private readonly string $table,
    ) {
    }

    public function __invoke(Record $record, int $firstId, bool $grants): int
    {
        $query = (new DbQuery())
            ->select('COUNT(DISTINCT operation_id) AS total')
            ->from($this->table)
            ->where('tenant')->equals($record->tenant)
            ->and('kind')->equals($record->kind)
            ->and('record_id')->equals($record->id)
            ->and('id')->greaterEquals($firstId);
        if (!$grants) {
            $query = $query->and('event')->notEquals(WriteEntry::GRANTS_ONLY);
        }
        \assert($query instanceof DbQueryBuilderInterface);

        $prepared = $query->sql($this->executor->getDialect(), prepared: true);
        \assert($prepared instanceof DbPreparedQueryInterface);

        return (int) ($this->executor->fetchOne($prepared)['total'] ?? 0);
    }
}
