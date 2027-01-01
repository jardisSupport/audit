<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

use DateTimeImmutable;

/**
 * A record that no longer exists: its id, its last business key (null when cleared), who deleted it when, and the
 * number of its delete entry, the one address that is unique and outlives clearing.
 */
final readonly class DeletedRecord
{
    public function __construct(
        public string $id,
        public ?string $key,
        public Operation $operation,
        public DateTimeImmutable $occurredAt,
        public ?DateTimeImmutable $clearedAt,
        public ?string $clearedBy,
        public int $entry,
    ) {
    }
}
