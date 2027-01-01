<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Change;

/** Brings a value into the form of a reference or a level, which know no float and no bool: those become text. */
final class NarrowReference
{
    public function __invoke(string|int|float|bool|null $value): string|int|null
    {
        return is_int($value) || $value === null ? $value : (string) $value;
    }
}
