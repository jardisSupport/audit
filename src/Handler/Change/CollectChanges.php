<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Change;

use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Part;

/**
 * Turns the values of one stored or deleted row into its field changes. Only written columns count: an old value
 * without a new one is no change, unless the row was deleted. Values compare strictly: 5 and '5' are different.
 */
final class CollectChanges
{
    public function __construct(private readonly NarrowReference $narrow = new NarrowReference())
    {
    }

    /**
     * @param array<string, string|int|float|bool|null>|null $new written columns; null: the row was deleted
     * @param array<string, string|int|float|bool|null> $old may hold more columns than were written
     * @param array<string, ChangeType::Value|ChangeType::Secret|ChangeType::Reference|null> $forms form of a column;
     *        null: not kept, not named: Value. A grant is no column of a row.
     * @return list<FieldChange>
     */
    public function __invoke(?array $new, array $old, array $forms, ?Part $part = null): array
    {
        $changes = [];
        foreach ($new ?? $old as $column => $value) {
            $before = $old[$column] ?? null;
            $after = $new === null ? null : $value;
            $form = array_key_exists($column, $forms) ? $forms[$column] : ChangeType::Value;
            if ($form === null || $before === $after) {
                continue;
            }

            $changes[] = match ($form) {
                ChangeType::Value => FieldChange::value($column, $before, $after, $part),
                ChangeType::Secret => FieldChange::secret($column, $part),
                ChangeType::Reference => FieldChange::reference(
                    $column,
                    ($this->narrow)($before),
                    ($this->narrow)($after),
                    $part,
                ),
            };
        }

        return $changes;
    }
}
