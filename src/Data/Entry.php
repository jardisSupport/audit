<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

use DateTimeImmutable;

/**
 * One operation on one record, merged from all its saves: per field the first old and the last new value, the time of
 * the last save. Saves that were cleared add neither changes nor key; clearedAt then states when, clearedBy who (null:
 * nobody signed in).
 */
final readonly class Entry
{
    /**
     * @param list<FieldChange> $changes
     */
    public function __construct(
        public Operation $operation,
        public RecordEvent $event,
        public DateTimeImmutable $occurredAt,
        public ?string $key,
        public array $changes,
        public ?DateTimeImmutable $clearedAt,
        public ?string $clearedBy,
    ) {
    }
}
