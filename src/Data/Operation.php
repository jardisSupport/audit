<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Data;

use InvalidArgumentException;

/**
 * What a run carries along: the id all saves of one operation share (a UUID, e.g. jardissupport/data
 * generateUuid7(); at most 36 characters), the name of the outermost action, and the user who acts;
 * null means nobody is signed in.
 */
final readonly class Operation
{
    public function __construct(
        public string $id,
        public string $action,
        public ?string $actor = null,
    ) {
        if ($id === '' || $action === '') {
            throw new InvalidArgumentException('An operation needs an id and an action');
        }
    }
}
