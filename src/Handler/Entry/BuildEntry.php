<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use Closure;
use DateTimeImmutable;
use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Data\Entry;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Operation;
use JardisSupport\Audit\Data\RecordEvent;

/** Makes one entry of all rows of one operation on a record. */
final class BuildEntry
{
    /**
     * @param Closure(?string): list<FieldChange> $decodeChanges
     * @param Closure(list<FieldChange>): list<FieldChange> $mergeChanges
     * @param Closure(?string): ?DateTimeImmutable $parseUtc
     */
    public function __construct(
        private readonly Closure $decodeChanges,
        private readonly Closure $mergeChanges,
        private readonly Closure $parseUtc,
    ) {
    }

    /**
     * @param non-empty-list<array<string, mixed>> $rows
     */
    public function __invoke(array $rows, bool $grants): Entry
    {
        $changes = [];
        $events = [];
        $key = $clearedAt = $clearedBy = null;
        foreach ($rows as $row) {
            array_push($changes, ...($this->decodeChanges)($row['changes']));
            $events[] = (int) $row['event'];
            $key = $row['record_key'] ?? $key;
            if ($row['cleared_at'] !== null) {
                $clearedAt = $row['cleared_at'];
                $clearedBy = $row['cleared_by'];
            }
        }
        if (!$grants) {
            $changes = array_values(array_filter(
                $changes,
                static fn (FieldChange $change): bool => $change->type !== ChangeType::Grant,
            ));
        }
        $first = $rows[0];
        $occurredAt = ($this->parseUtc)($rows[count($rows) - 1]['occurred_at']);
        \assert($occurredAt instanceof DateTimeImmutable);

        return new Entry(
            new Operation((string) $first['operation_id'], (string) $first['action'], $first['actor']),
            $this->eventOf($events),
            $occurredAt,
            $key,
            ($this->mergeChanges)($changes),
            ($this->parseUtc)($clearedAt),
            $clearedBy,
        );
    }

    /**
     * @param list<int> $events
     */
    private function eventOf(array $events): RecordEvent
    {
        foreach ([RecordEvent::Deleted, RecordEvent::Created] as $event) {
            if (in_array($event->value, $events, true)) {
                return $event;
            }
        }

        return RecordEvent::Changed;
    }
}
