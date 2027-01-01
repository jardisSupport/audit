<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Change;

use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Data\FieldChange;

/**
 * Turns one change into its form for the outside. Values are shown only for a column that is known and open today and
 * was stored as a value, and for the levels of a grant.
 */
final class DescribeChange
{
    /** Stored with its values, hidden today: says "changed" without claiming a secret or a reference. */
    private const HIDDEN = 'hidden';

    public function __construct(private readonly ProjectValues $projectValues = new ProjectValues())
    {
    }

    /**
     * @param array<string, array<string, array{
     *     name: string, label?: string, wire?: string, hidden?: bool, row?: bool
     * }>> $fields
     * @param array<string, string> $labels
     * @return array<string, mixed>|null null: nothing to show, the number of the record itself
     */
    public function __invoke(FieldChange $change, string $root, array $fields, array $labels): ?array
    {
        $part = $change->part;
        $shown = ['part' => $part === null ? null : [
            'name' => $part->name,
            'label' => $labels[$part->name] ?? $part->name,
            'key' => $part->key,
        ]];
        if ($change->type === ChangeType::Grant) {
            return $shown + [
                'type' => $change->type->value,
                'group' => $change->field,
                'old' => $change->old,
                'new' => $change->new,
            ];
        }

        $column = $fields[$part->name ?? $root][$change->field] ?? null;
        if ($column['row'] ?? false) {
            if ($part === null) {
                return null;
            }
            if (($change->old === null) !== ($change->new === null)) {
                return $shown + ['type' => $change->old === null ? 'created' : 'deleted'];
            }
        }

        $name = $column['name'] ?? $change->field;
        $field = ['name' => $name, 'label' => $column['label'] ?? $name];
        if ($change->type !== ChangeType::Value || $column === null) {
            return $shown + ['type' => $change->type->value, 'field' => $field];
        }
        if ($column['hidden'] ?? false) {
            return $shown + ['type' => self::HIDDEN, 'field' => $field];
        }

        return $shown + ['type' => $change->type->value, 'field' => $field]
            + ($this->projectValues)($change->old, $change->new, $column['wire'] ?? null);
    }
}
