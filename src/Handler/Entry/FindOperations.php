<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use JardisSupport\Audit\Data\Record;
use JardisSupport\Contract\DbQuery\DbPreparedQueryInterface;
use JardisSupport\Contract\DbQuery\DbQueryBuilderInterface;
use JardisSupport\DbQuery\DbQuery;
use JardisSupport\Repository\Handler\QueryExecutor;

/** One page of the operations on a record, the latest first, by the order of writing and never by time. */
final class FindOperations
{
    public function __construct(
        private readonly QueryExecutor $executor,
        private readonly string $table,
    ) {
    }

    /**
     * @return list<string> operation ids
     */
    public function __invoke(Record $record, int $firstId, int $limit, int $offset, bool $grants): array
    {
        $query = (new DbQuery())
            ->select('operation_id, MAX(id) AS last_id')
            ->from($this->table)
            ->where('tenant')->equals($record->tenant)
            ->and('kind')->equals($record->kind)
            ->and('record_id')->equals($record->id)
            ->and('id')->greaterEquals($firstId);
        if (!$grants) {
            $query = $query->and('event')->notEquals(WriteEntry::GRANTS_ONLY);
        }
        \assert($query instanceof DbQueryBuilderInterface);

        $prepared = $query
            ->groupBy('operation_id')
            ->orderBy('last_id', 'DESC')
            ->limit($limit, $offset)
            ->sql($this->executor->getDialect(), prepared: true);
        \assert($prepared instanceof DbPreparedQueryInterface);

        return array_map(
            static fn (array $row): string => (string) $row['operation_id'],
            array_values($this->executor->fetchAll($prepared)),
        );
    }
}
