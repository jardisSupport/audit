<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

/** What happened to the record itself. Creating or deleting a part of it or a companion is a change of the record. */
enum RecordEvent: int
{
    case Created = 1;
    case Changed = 2;
    case Deleted = 3;
}
