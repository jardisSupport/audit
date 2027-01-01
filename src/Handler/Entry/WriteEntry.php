<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use Closure;
use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Operation;
use JardisSupport\Audit\Data\Record;
use JardisSupport\Audit\Data\RecordEvent;
use JardisSupport\Contract\DbQuery\DbPreparedQueryInterface;
use JardisSupport\DbQuery\DbInsert;
use JardisSupport\Repository\Handler\QueryExecutor;

/** Appends one entry for one save. A save that changed nothing on an existing record writes nothing. */
final class WriteEntry
{
    /**
     * Stored event of a changed record whose changes are access grants only; read as RecordEvent::Changed.
     * It tells such a row apart in SQL, also after its content was cleared.
     */
    public const GRANTS_ONLY = 4;

    /**
     * @param Closure(list<FieldChange>): string $encodeChanges
     * @param Closure(): string $now
     */
    public function __construct(
        private readonly QueryExecutor $executor,
        private readonly string $table,
        private readonly Closure $encodeChanges,
        private readonly Closure $now,
    ) {
    }

    /**
     * @param list<FieldChange> $changes
     */
    public function __invoke(
        Record $record,
        Operation $operation,
        RecordEvent $event,
        array $changes,
        ?string $key,
    ): void {
        if ($event === RecordEvent::Changed && $changes === []) {
            return;
        }

        $prepared = (new DbInsert())
            ->into($this->table)
            ->set([
                'tenant' => $record->tenant,
                'kind' => $record->kind,
                'record_id' => $record->id,
                'record_key' => $key,
                'event' => $this->storedEvent($event, $changes),
                'operation_id' => $operation->id,
                'action' => $operation->action,
                'actor' => $operation->actor,
                'occurred_at' => ($this->now)(),
                'changes' => ($this->encodeChanges)($changes),
            ])
            ->sql($this->executor->getDialect(), prepared: true);
        \assert($prepared instanceof DbPreparedQueryInterface);

        $this->executor->execute($prepared);
    }

    /**
     * @param list<FieldChange> $changes
     */
    private function storedEvent(RecordEvent $event, array $changes): int
    {
        $others = array_filter($changes, static fn (FieldChange $change): bool => $change->type !== ChangeType::Grant);

        return $event === RecordEvent::Changed && $others === [] ? self::GRANTS_ONLY : $event->value;
    }
}
