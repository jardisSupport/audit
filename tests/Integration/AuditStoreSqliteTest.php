<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Tests\Integration;

use JardisSupport\Audit\Tests\Support\Connections;
use JardisSupport\Contract\DbConnection\DbConnectionInterface;

/** AuditStore against Sqlite. */
final class AuditStoreSqliteTest extends AuditStoreTestCase
{
    protected function createConnection(): DbConnectionInterface
    {
        return Connections::sqlite();
    }
}
