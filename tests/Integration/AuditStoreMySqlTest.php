<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Tests\Integration;

use JardisSupport\Audit\Tests\Support\Connections;
use JardisSupport\Contract\DbConnection\DbConnectionInterface;

/** AuditStore against MySql. */
final class AuditStoreMySqlTest extends AuditStoreTestCase
{
    protected function createConnection(): DbConnectionInterface
    {
        return Connections::mysql();
    }
}
