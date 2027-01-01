<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use Closure;
use JardisSupport\Audit\Data\Record;
use JardisSupport\Contract\DbQuery\DbPreparedQueryInterface;
use JardisSupport\DbQuery\DbUpdate;
use JardisSupport\Repository\Handler\QueryExecutor;

/**
 * Empties the content and the business key of every entry of one record and notes who did it when. Entries cleared
 * before keep their note. Returns how many entries were emptied.
 */
final class ClearRecord
{
    /**
     * @param Closure(): string $now
     */
    public function __construct(
        private readonly QueryExecutor $executor,
        private readonly string $table,
        private readonly Closure $now,
    ) {
    }

    public function __invoke(Record $record, ?string $actor): int
    {
        $prepared = (new DbUpdate())
            ->table($this->table)
            ->setMultiple([
                'changes' => null,
                'record_key' => null,
                'cleared_at' => ($this->now)(),
                'cleared_by' => $actor,
            ])
            ->where('tenant')->equals($record->tenant)
            ->and('kind')->equals($record->kind)
            ->and('record_id')->equals($record->id)
            ->and('cleared_at')->isNull()
            ->sql($this->executor->getDialect(), prepared: true);
        \assert($prepared instanceof DbPreparedQueryInterface);

        return $this->executor->execute($prepared)->rowCount();
    }
}
