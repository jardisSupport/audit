<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Change;

use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Data\FieldChange;

/**
 * Turns field changes into the stored JSON. Bytes that are no UTF-8 (a binary column) are replaced: the change must not
 * fail because of a value the log cannot spell.
 */
final class EncodeChanges
{
    /**
     * @param list<FieldChange> $changes
     */
    public function __invoke(array $changes): string
    {
        $rows = [];
        foreach ($changes as $change) {
            $row = ['type' => $change->type->value, 'field' => $change->field];
            if ($change->type !== ChangeType::Secret) {
                $row += ['old' => $change->old, 'new' => $change->new];
            }
            if ($change->part !== null) {
                $row['part'] = [
                    'name' => $change->part->name,
                    'id' => $change->part->id,
                    'key' => $change->part->key,
                ];
            }
            $rows[] = $row;
        }

        return json_encode(
            $rows,
            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE,
        );
    }
}
