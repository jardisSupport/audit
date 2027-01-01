<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Tests\Unit;

use JardisSupport\Audit\AuditStore;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;

/** The log is append-only: the package offers no way to change or remove rows beyond clear(). */
final class StructureTest extends TestCase
{
    public function testTheStoreOffersWritingReadingAndClearingOnly(): void
    {
        $names = array_map(
            static fn (ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass(AuditStore::class))->getMethods(ReflectionMethod::IS_PUBLIC),
        );
        sort($names);

        self::assertSame(['__construct', 'clear', 'deletedOf', 'deletedRecord', 'entriesOf', 'write'], $names);
    }

    public function testOnlyClearingUpdatesAndNothingDeletesRows(): void
    {
        $src = dirname(__DIR__, 2) . '/src';
        $updating = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            self::assertDoesNotMatchRegularExpression('/DbDelete|->exec\(|->query\(|->pdo\(|Expression::raw/', $code);
            if (str_contains($code, 'DbUpdate()')) {
                $updating[] = $file->getBasename('.php');
            }
        }

        self::assertSame(['ClearRecord'], $updating);
    }
}
