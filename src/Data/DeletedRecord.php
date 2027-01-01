<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

use DateTimeImmutable;

/** A record that no longer exists: its id, its last business key (null when cleared) and who deleted it when. */
final readonly class DeletedRecord
{
    public function __construct(
        public string $id,
        public ?string $key,
        public Operation $operation,
        public DateTimeImmutable $occurredAt,
        public ?DateTimeImmutable $clearedAt,
        public ?string $clearedBy,
    ) {
    }
}
