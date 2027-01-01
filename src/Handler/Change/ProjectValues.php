<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Change;

use JardisSupport\Data\Handler\ProjectWire;

/** Brings the old and new value of a change into the wire format of their column; without a format they stay as stored. */
final class ProjectValues
{
    public function __construct(private readonly ProjectWire $projectWire = new ProjectWire())
    {
    }

    /**
     * @param string|null $wire format of ProjectWire: date, date-time, time, boolean
     * @return array<array-key, mixed> old and new
     */
    public function __invoke(
        string|int|float|bool|null $old,
        string|int|float|bool|null $new,
        ?string $wire,
    ): array {
        $values = ['old' => $old, 'new' => $new];
        if ($wire === null) {
            return $values;
        }
        if ($wire === 'time') {
            // A time is stored with a date in front, ProjectWire reads the time alone.
            $values = array_map(
                static fn (string|int|float|bool|null $value): string|int|float|bool|null => is_string($value)
                    ? preg_replace('/^\d{4}-\d{2}-\d{2}[ T]/', '', $value)
                    : $value,
                $values,
            );
        }

        return ($this->projectWire)($values, ['old' => $wire, 'new' => $wire]);
    }
}
