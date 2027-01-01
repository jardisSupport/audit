<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Change;

use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Part;

/** Reads the stored JSON back into field changes; a cleared entry has none. */
final class DecodeChanges
{
    /**
     * @return list<FieldChange>
     */
    public function __invoke(?string $stored): array
    {
        if ($stored === null) {
            return [];
        }

        $changes = [];
        foreach (json_decode($stored, true, flags: JSON_THROW_ON_ERROR) as $row) {
            $part = isset($row['part'])
                ? new Part($row['part']['name'], $row['part']['id'], $row['part']['key'])
                : null;
            $changes[] = match (ChangeType::from($row['type'])) {
                ChangeType::Value => FieldChange::value($row['field'], $row['old'], $row['new'], $part),
                ChangeType::Secret => FieldChange::secret($row['field'], $part),
                ChangeType::Reference => FieldChange::reference($row['field'], $row['old'], $row['new'], $part),
                ChangeType::Grant => FieldChange::grant($row['field'], $row['old'], $row['new']),
            };
        }

        return $changes;
    }
}
