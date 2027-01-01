<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Deleted;

use Closure;
use DateTimeImmutable;
use JardisSupport\Audit\Data\DeletedRecord;
use JardisSupport\Audit\Data\Operation;
use JardisSupport\Audit\Data\Page;
use JardisSupport\Contract\DbQuery\DbPreparedQueryInterface;
use JardisSupport\Contract\DbQuery\DbQueryBuilderInterface;
use JardisSupport\Repository\Handler\QueryExecutor;

/** One page of the deleted records of a kind, the latest delete first, with the total of all hits. */
final class FindDeleted
{
    /**
     * @param Closure(string, string, ?string, ?int): DbQueryBuilderInterface $selectDeleted
     * @param Closure(?string): ?DateTimeImmutable $parseUtc
     */
    public function __construct(
        private readonly QueryExecutor $executor,
        private readonly Closure $selectDeleted,
        private readonly Closure $parseUtc,
    ) {
    }

    /**
     * @return Page<DeletedRecord>
     */
    public function __invoke(
        string $tenant,
        string $kind,
        int $limit,
        int $offset,
        ?string $key,
        ?int $entry = null,
    ): Page {
        $limit = max(0, $limit);
        $offset = max(0, $offset);

        $rows = $this->fetch(
            ($this->selectDeleted)($tenant, $kind, $key, $entry)
                ->select(
                    'gone.id, gone.record_id, gone.record_key, gone.operation_id, gone.action, '
                    . 'gone.actor, gone.occurred_at, gone.cleared_at, gone.cleared_by'
                )
                ->orderBy('gone.id', 'DESC')
                ->limit($limit, $offset)
        );
        // An entry number finds one row at most, so there is nothing to count.
        $total = $entry !== null ? count($rows) : (int) ($this->fetch(
            ($this->selectDeleted)($tenant, $kind, $key, $entry)->select('COUNT(*) AS total')
        )[0]['total'] ?? 0);

        return new Page(array_map($this->build(...), $rows), $total, $limit, $offset);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetch(DbQueryBuilderInterface $query): array
    {
        $prepared = $query->sql($this->executor->getDialect(), prepared: true);
        \assert($prepared instanceof DbPreparedQueryInterface);

        return array_values($this->executor->fetchAll($prepared));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function build(array $row): DeletedRecord
    {
        $occurredAt = ($this->parseUtc)($row['occurred_at']);
        \assert($occurredAt instanceof DateTimeImmutable);

        return new DeletedRecord(
            (string) $row['record_id'],
            $row['record_key'],
            new Operation((string) $row['operation_id'], (string) $row['action'], $row['actor']),
            $occurredAt,
            ($this->parseUtc)($row['cleared_at']),
            $row['cleared_by'],
            (int) $row['id'],
        );
    }
}
