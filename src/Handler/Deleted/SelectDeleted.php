<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Deleted;

use JardisSupport\Audit\Data\RecordEvent;
use JardisSupport\Contract\DbQuery\DbQueryBuilderInterface;
use JardisSupport\DbQuery\Data\Expression;
use JardisSupport\DbQuery\DbQuery;

/**
 * The set of deleted records of a kind, as a query without columns, order and window: page and count read the same set.
 * Only the delete of the record itself counts, and only while no later entry created the same id again.
 */
final class SelectDeleted
{
    public function __construct(
        private readonly string $table,
    ) {
    }

    public function __invoke(string $tenant, string $kind, ?string $key, ?int $entry = null): DbQueryBuilderInterface
    {
        $createdAgain = (new DbQuery())
            ->select('1')
            ->from($this->table, 'later')
            ->where('later.tenant')->equals(Expression::column('gone.tenant'))
            ->and('later.kind')->equals(Expression::column('gone.kind'))
            ->and('later.record_id')->equals(Expression::column('gone.record_id'))
            ->and('later.id')->greater(Expression::column('gone.id'))
            ->and('later.event')->equals(RecordEvent::Created->value);

        $query = (new DbQuery())
            ->from($this->table, 'gone')
            ->where('gone.tenant')->equals($tenant)
            ->and('gone.kind')->equals($kind)
            ->and('gone.event')->equals(RecordEvent::Deleted->value);
        if ($key !== null) {
            $query = $query->and('gone.record_key')->equals($key);
        }
        if ($entry !== null) {
            $query = $query->and('gone.id')->equals($entry);
        }
        $query = $query->notExists($createdAgain);
        \assert($query instanceof DbQueryBuilderInterface);

        return $query;
    }
}
