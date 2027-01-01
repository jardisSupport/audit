<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Change;

use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Part;

/**
 * Joins the changes of several saves, in their order, into one per field: the first old and the last new value. A field
 * that ends with its first value drops out; a secret field stays, its values are not known. Values compare strictly:
 * 5 and '5' are different.
 */
final class MergeChanges
{
    /**
     * @param list<FieldChange> $changes
     * @return list<FieldChange>
     */
    public function __invoke(array $changes): array
    {
        $merged = [];
        foreach ($changes as $change) {
            $identity = serialize([$change->type->value, $change->part?->name, $change->part?->id, $change->field]);
            $merged[$identity] = $this->join($merged[$identity] ?? null, $change);
        }

        return array_values(array_filter(
            $merged,
            static fn (FieldChange $change): bool => $change->type === ChangeType::Secret
                || $change->old !== $change->new,
        ));
    }

    private function join(?FieldChange $first, FieldChange $last): FieldChange
    {
        if ($first === null) {
            return $last;
        }
        $part = $last->part === null
            ? null
            : new Part($last->part->name, $last->part->id, $last->part->key ?? $first->part?->key);

        return match ($last->type) {
            ChangeType::Value => FieldChange::value($last->field, $first->old, $last->new, $part),
            ChangeType::Secret => FieldChange::secret($last->field, $part),
            // Only reference() and grant() create these types, both without float and bool.
            ChangeType::Reference => FieldChange::reference(
                $last->field,
                $this->number($first->old),
                $this->number($last->new),
                $part,
            ),
            ChangeType::Grant => FieldChange::grant(
                $last->field,
                $this->number($first->old),
                $this->number($last->new),
            ),
        };
    }

    private function number(string|int|float|bool|null $value): string|int|null
    {
        return is_int($value) || $value === null ? $value : (string) $value;
    }
}
