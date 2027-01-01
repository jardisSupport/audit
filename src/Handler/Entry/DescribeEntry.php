<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Entry;

use JardisSupport\Audit\Data\Entry;
use JardisSupport\Audit\Handler\Change\DescribeChange;
use JardisSupport\Data\Handler\ProjectWire;

/**
 * Turns an entry into the answer for the outside: names and labels instead of columns, times and values in wire format.
 * Actor and clearedBy stay user numbers. Operation id and business key are not part of it.
 */
final class DescribeEntry
{
    public function __construct(
        private readonly DescribeChange $describeChange = new DescribeChange(),
        private readonly ProjectWire $projectWire = new ProjectWire(),
    ) {
    }

    /**
     * @param string $root name under which $fields holds the columns of the record itself
     * @param array<string, array<string, array{
     *     name: string, label?: string, wire?: string, hidden?: bool, row?: bool
     * }>> $fields part name => column => how it is shown; row: the column holds the number of the row
     * @param array<string, string> $labels name of an action or a part => label; without one the name is shown
     * @return array{
     *     action: array{name: string, label: string},
     *     occurredAt: string,
     *     actor: string|null,
     *     event: string,
     *     clearedAt: string|null,
     *     clearedBy: string|null,
     *     changes: list<array<string, mixed>>
     * }
     */
    public function __invoke(Entry $entry, string $root, array $fields, array $labels = []): array
    {
        $changes = [];
        foreach ($entry->changes as $change) {
            $described = ($this->describeChange)($change, $root, $fields, $labels);
            if ($described !== null) {
                $changes[] = $described;
            }
        }
        $times = ($this->projectWire)(
            ['occurredAt' => $entry->occurredAt, 'clearedAt' => $entry->clearedAt],
            ['occurredAt' => 'date-time', 'clearedAt' => 'date-time'],
        );
        $action = $entry->operation->action;

        return [
            'action' => ['name' => $action, 'label' => $labels[$action] ?? $action],
            'occurredAt' => $times['occurredAt'],
            'actor' => $entry->operation->actor,
            'event' => strtolower($entry->event->name),
            'clearedAt' => $times['clearedAt'],
            'clearedBy' => $entry->clearedBy,
            'changes' => $changes,
        ];
    }
}
