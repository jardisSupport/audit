<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Time;

use DateTimeImmutable;
use DateTimeZone;

/** Reads a stored UTC time; an empty column stays null. */
final class ParseUtc
{
    /**
     * @return ($stored is null ? null : DateTimeImmutable)
     */
    public function __invoke(?string $stored): ?DateTimeImmutable
    {
        return $stored === null ? null : new DateTimeImmutable($stored, new DateTimeZone('UTC'));
    }
}
