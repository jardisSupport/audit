<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Tests\Unit;

use InvalidArgumentException;
use JardisSupport\Audit\Data\Operation;
use JardisSupport\Audit\Data\Record;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An empty id would join the logs of all records or all operations that lack one. */
final class DataTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string, 1: list<string>}>
     */
    public static function incomplete(): array
    {
        return [
            'record without kind' => [Record::class, ['north', '', '1']],
            'record without id' => [Record::class, ['north', 'Hotel.booking', '']],
            'operation without id' => [Operation::class, ['', 'Rebook']],
            'operation without action' => [Operation::class, ['op-1', '']],
        ];
    }

    /**
     * @param class-string $class
     * @param list<string> $arguments
     */
    #[DataProvider('incomplete')]
    public function testAnEmptyIdentityIsRefused(string $class, array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        new $class(...$arguments);
    }
}
