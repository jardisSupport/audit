<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use JardisSupport\Audit\Data\Record;
use JardisSupport\Contract\DbQuery\DbPreparedQueryInterface;
use JardisSupport\Contract\DbQuery\DbQueryBuilderInterface;
use JardisSupport\DbQuery\DbQuery;
use JardisSupport\Repository\Handler\QueryExecutor;

/** All rows of the given operations on a record, grouped by operation, each group in the order of writing. */
final class FindRows
{
    public function __construct(
        private readonly QueryExecutor $executor,
        private readonly string $table,
    ) {
    }

    /**
     * @param list<string> $operationIds
     * @return array<string, non-empty-list<array<string, mixed>>>
     */
    public function __invoke(Record $record, int $firstId, array $operationIds, bool $grants): array
    {
        $query = (new DbQuery())
            ->select('event, record_key, operation_id, action, actor, occurred_at, changes, cleared_at, cleared_by')
            ->from($this->table)
            ->where('tenant')->equals($record->tenant)
            ->and('kind')->equals($record->kind)
            ->and('record_id')->equals($record->id)
            ->and('id')->greaterEquals($firstId)
            ->and('operation_id')->in($operationIds);
        if (!$grants) {
            $query = $query->and('event')->notEquals(WriteEntry::GRANTS_ONLY);
        }
        \assert($query instanceof DbQueryBuilderInterface);

        $prepared = $query->orderBy('id')->sql($this->executor->getDialect(), prepared: true);
        \assert($prepared instanceof DbPreparedQueryInterface);

        $rows = [];
        foreach ($this->executor->fetchAll($prepared) as $row) {
            $rows[(string) $row['operation_id']][] = $row;
        }

        return $rows;
    }
}
