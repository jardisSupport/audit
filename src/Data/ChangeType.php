<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

/** How a change is to be read; the value is stored in the entry. */
enum ChangeType: string
{
    /** Old and new value may be shown. */
    case Value = 'value';
    /** Only the fact of the change is known; no value was ever stored. */
    case Secret = 'secret';
    /** Old and new hold the number of another record; to be shown as "changed". */
    case Reference = 'reference';
    /** The field is a group, old and new are its access levels; null means no access. */
    case Grant = 'grant';
}
