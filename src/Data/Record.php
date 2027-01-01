<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

use InvalidArgumentException;

/**
 * The object a log belongs to: tenant, kind and number. The tenant is always stated; an application without tenants
 * passes one fixed value (the empty string is allowed). Number and UUID are both text.
 */
final readonly class Record
{
    public function __construct(
        public string $tenant,
        public string $kind,
        public string $id,
    ) {
        if ($kind === '' || $id === '') {
            throw new InvalidArgumentException('An audited record needs a kind and an id');
        }
    }
}
