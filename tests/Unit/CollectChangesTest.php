<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Tests\Unit;

use JardisSupport\Audit\Data\ChangeType;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Part;
use JardisSupport\Audit\Handler\Change\CollectChanges;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Only what was written and differs is a change, and the form of its column decides what of it is kept. */
final class CollectChangesTest extends TestCase
{
    /**
     * @return array<string, array{
     *     0: array<string, string|int|float|bool|null>|null,
     *     1: array<string, string|int|float|bool|null>,
     *     2: array<string, ChangeType|null>,
     *     3: list<array{0: ChangeType, 1: string, 2: string|int|null, 3: string|int|null}>
     * }>
     */
    public static function rows(): array
    {
        $forms = ['code' => ChangeType::Secret, 'guest_id' => ChangeType::Reference, 'updated_at' => null];

        return [
            'created: every value without an old one, null is none' => [
                ['id' => 7, 'note' => null, 'code' => 'x1', 'guest_id' => 44, 'updated_at' => 'now'],
                [],
                $forms,
                [
                    [ChangeType::Value, 'id', null, 7],
                    [ChangeType::Secret, 'code', null, null],
                    [ChangeType::Reference, 'guest_id', null, 44],
                ],
            ],
            'changed: only written columns that differ' => [
                ['name' => 'B', 'code' => 'x2', 'guest_id' => null, 'same' => 1, 'updated_at' => 'now'],
                ['name' => 'A', 'code' => 'x1', 'guest_id' => 44, 'same' => 1, 'updated_at' => 'then', 'unwritten' => 1],
                $forms,
                [
                    [ChangeType::Value, 'name', 'A', 'B'],
                    [ChangeType::Secret, 'code', null, null],
                    [ChangeType::Reference, 'guest_id', 44, null],
                ],
            ],
            'deleted: every old value without a new one' => [
                null,
                ['id' => 7, 'note' => null, 'code' => 'x1', 'guest_id' => 44, 'updated_at' => 'then'],
                $forms,
                [
                    [ChangeType::Value, 'id', 7, null],
                    [ChangeType::Secret, 'code', null, null],
                    [ChangeType::Reference, 'guest_id', 44, null],
                ],
            ],
            'written without columns is not deleted' => [[], ['id' => 7], [], []],
            'values compare strictly' => [['size' => '5'], ['size' => 5], [], [[ChangeType::Value, 'size', 5, '5']]],
            'a reference knows no float' => [
                ['guest_id' => 45.5],
                ['guest_id' => 44],
                $forms,
                [[ChangeType::Reference, 'guest_id', 44, '45.5']],
            ],
        ];
    }

    /**
     * @param array<string, string|int|float|bool|null>|null $new
     * @param array<string, string|int|float|bool|null> $old
     * @param array<string, ChangeType|null> $forms
     * @param list<array{0: ChangeType, 1: string, 2: string|int|null, 3: string|int|null}> $expected
     */
    #[DataProvider('rows')]
    public function testARowGivesTheChangesOfItsColumns(?array $new, array $old, array $forms, array $expected): void
    {
        foreach ([null, new Part('room', '12')] as $part) {
            self::assertSame(
                array_map(static fn (array $row): array => [...$row, $part], $expected),
                array_map(
                    static fn (FieldChange $change): array => array_values(get_object_vars($change)),
                    (new CollectChanges())($new, $old, $forms, $part),
                ),
            );
        }
    }
}
