<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Tests\Integration;

use JardisSupport\Audit\Tests\Support\Connections;
use JardisSupport\Contract\DbConnection\DbConnectionInterface;

/** AuditStore against Postgres. */
final class AuditStorePostgresTest extends AuditStoreTestCase
{
    protected function createConnection(): DbConnectionInterface
    {
        return Connections::postgres();
    }
}
