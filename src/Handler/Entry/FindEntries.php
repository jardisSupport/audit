<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use Closure;
use JardisSupport\Audit\Data\Entry;
use JardisSupport\Audit\Data\Page;
use JardisSupport\Audit\Data\Record;

/** One page of the log of a record: first the page of operations, then all their rows, one entry per operation. */
final class FindEntries
{
    /**
     * @param Closure(Record): int $findFirstId
     * @param Closure(Record, int, int, int, bool): list<string> $findOperations
     * @param Closure(Record, int, bool): int $countOperations
     * @param Closure(Record, int, list<string>, bool): array<string, non-empty-list<array<string, mixed>>> $findRows
     * @param Closure(non-empty-list<array<string, mixed>>, bool): Entry $buildEntry
     */
    public function __construct(
        private readonly Closure $findFirstId,
        private readonly Closure $findOperations,
        private readonly Closure $countOperations,
        private readonly Closure $findRows,
        private readonly Closure $buildEntry,
    ) {
    }

    /**
     * @return Page<Entry>
     */
    public function __invoke(Record $record, int $limit, int $offset, bool $grants): Page
    {
        $limit = max(0, $limit);
        $offset = max(0, $offset);
        $firstId = ($this->findFirstId)($record);
        $operationIds = ($this->findOperations)($record, $firstId, $limit, $offset, $grants);

        $entries = [];
        if ($operationIds !== []) {
            $rows = ($this->findRows)($record, $firstId, $operationIds, $grants);
            foreach ($operationIds as $operationId) {
                $entries[] = ($this->buildEntry)($rows[$operationId], $grants);
            }
        }

        return new Page($entries, ($this->countOperations)($record, $firstId, $grants), $limit, $offset);
    }
}
