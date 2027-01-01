<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

/** One changed field of a record or of a part of it. A missing side is null: no old value when created, no new when deleted. */
final readonly class FieldChange
{
    private function __construct(
        public ChangeType $type,
        public string $field,
        public string|int|float|bool|null $old,
        public string|int|float|bool|null $new,
        public ?Part $part,
    ) {
    }

    public static function value(
        string $field,
        string|int|float|bool|null $old,
        string|int|float|bool|null $new,
        ?Part $part = null,
    ): self {
        return new self(ChangeType::Value, $field, $old, $new, $part);
    }

    /** A secret field: takes no value, so none can be stored. */
    public static function secret(string $field, ?Part $part = null): self
    {
        return new self(ChangeType::Secret, $field, null, null, $part);
    }

    public static function reference(
        string $field,
        string|int|null $old,
        string|int|null $new,
        ?Part $part = null,
    ): self {
        return new self(ChangeType::Reference, $field, $old, $new, $part);
    }

    /** Access of a group to the record; null on the old side is a new share, on the new side a revoked one. */
    public static function grant(string $group, string|int|null $oldLevel, string|int|null $newLevel): self
    {
        return new self(ChangeType::Grant, $group, $oldLevel, $newLevel, null);
    }
}
