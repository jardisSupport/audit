<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Handler\Time;

use DateTimeImmutable;
use DateTimeZone;

/** The present moment as UTC text with microseconds, accepted by all supported databases. */
final class FormatUtcNow
{
    public function __invoke(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    }
}
