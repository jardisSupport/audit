<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

/** A row below the record or a companion of it (note, attachment): its name, number and, if it has one, business key. */
final readonly class Part
{
    public function __construct(
        public string $name,
        public string $id,
        public ?string $key = null,
    ) {
    }
}
