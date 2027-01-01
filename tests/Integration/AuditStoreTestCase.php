<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Tests\Integration;

use InvalidArgumentException;
use JardisSupport\Audit\AuditStore;
use JardisSupport\Audit\Data\DeletedRecord;
use JardisSupport\Audit\Data\Entry;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Operation;
use JardisSupport\Audit\Data\Page;
use JardisSupport\Audit\Data\Part;
use JardisSupport\Audit\Data\Record;
use JardisSupport\Audit\Data\RecordEvent;
use JardisSupport\Contract\DbConnection\DbConnectionInterface;
use JardisSupport\Migration\Migration;
use PDO;
use PHPUnit\Framework\TestCase;

/** AuditStore behaviour against a real database (one subclass per database). */
abstract class AuditStoreTestCase extends TestCase
{
    private const KIND = 'Hotel.booking';
    private const MAIL = 'anna.berg@example.org';

    private DbConnectionInterface $connection;
    private AuditStore $store;

    abstract protected function createConnection(): DbConnectionInterface;

    protected function setUp(): void
    {
        $this->connection = $this->createConnection();
        $pdo = $this->connection->pdo();
        $pdo->exec('DROP TABLE IF EXISTS audit_entries');
        $pdo->exec((string) file_get_contents(
            dirname(__DIR__, 2) . '/resources/sql/' . $this->connection->getDriverName() . '.sql'
        ));
        $this->store = new AuditStore($this->connection);
    }

    protected function tearDown(): void
    {
        if ($this->connection->pdo()->inTransaction()) {
            $this->connection->pdo()->rollBack();
        }
    }

    private function record(string $id = '1', string $tenant = 'north'): Record
    {
        return new Record($tenant, self::KIND, $id);
    }

    private function save(
        string $operation,
        mixed $old,
        mixed $new,
        ?Record $record = null,
        RecordEvent $event = RecordEvent::Changed,
        ?string $key = null,
    ): void {
        $this->store->write(
            $record ?? $this->record(),
            new Operation($operation, 'Booking.Rebook', '7'),
            $event,
            [FieldChange::value('departure', $old, $new)],
            $key,
        );
    }

    /**
     * @param Page<Entry> $page
     * @return list<array{0: string, 1: array<string, array{0: mixed, 1: mixed}>}> operation id and changes by field
     */
    private function short(Page $page): array
    {
        return array_map(static function (Entry $entry): array {
            $changes = [];
            foreach ($entry->changes as $change) {
                $changes[$change->field] = [$change->old, $change->new];
            }

            return [$entry->operation->id, $changes];
        }, $page->items);
    }

    /**
     * @return list<string>
     */
    private function deletedIds(?string $key = null, string $tenant = 'north'): array
    {
        $page = $this->store->deletedOf($tenant, self::KIND, 50, key: $key);
        self::assertSame(count($page->items), $page->total);

        return array_map(static fn (DeletedRecord $record): string => $record->id, $page->items);
    }

    public function testEntriesKeepTheOrderOfWritingWhateverTheirTimeSays(): void
    {
        $this->save('op-b', 'A', 'B');
        $this->save('op-a', 'B', 'C');
        $pdo = $this->connection->pdo();

        $pdo->exec("UPDATE audit_entries SET occurred_at = '2026-12-31 14:05:00.123456'");
        $page = $this->store->entriesOf($this->record(), 10);
        self::assertSame([['op-a', ['departure' => ['B', 'C']]], ['op-b', ['departure' => ['A', 'B']]]], $this->short($page));
        self::assertSame('2026-12-31T14:05:00.123456+00:00', $page->items[0]->occurredAt->format('Y-m-d\TH:i:s.uP'));

        $pdo->exec("UPDATE audit_entries SET occurred_at = '2020-01-01 00:00:00' WHERE operation_id = 'op-a'");
        self::assertSame(['op-a', 'op-b'], array_column($this->short($this->store->entriesOf($this->record(), 10)), 0));
    }

    public function testAnotherTenantAndAnotherKindSeeNothingAndClearNothing(): void
    {
        $this->save('op-1', 'A', null, event: RecordEvent::Deleted, key: self::MAIL);

        foreach (['south', 'North', ''] as $tenant) {
            self::assertSame(0, $this->store->entriesOf($this->record(tenant: $tenant), 10)->total, $tenant);
            self::assertSame([], $this->store->entriesOf($this->record(tenant: $tenant), 10)->items, $tenant);
            self::assertSame([], $this->deletedIds(self::MAIL, $tenant));
            self::assertSame(0, $this->store->clear($this->record(tenant: $tenant), '9'), $tenant);
        }
        self::assertSame(0, $this->store->entriesOf(new Record('north', 'Shop.booking', '1'), 10)->total);
        self::assertSame(0, $this->store->deletedOf('north', 'Shop.booking', 10)->total);
        $entry = $this->store->deletedOf('north', self::KIND, 1)->items[0]->entry;
        self::assertSame('1', $this->store->deletedRecord('north', self::KIND, $entry)?->id);
        self::assertNull($this->store->deletedRecord('south', self::KIND, $entry));
        self::assertNull($this->store->deletedRecord('north', 'Shop.booking', $entry));

        self::assertSame(['1'], $this->deletedIds(self::MAIL));
        self::assertSame(['departure' => ['A', null]], $this->short($this->store->entriesOf($this->record(), 10))[0][1]);
    }

    public function testSavesOfOneOperationAreOneEntryAlsoAcrossPages(): void
    {
        $this->save('op-1', 'A', 'B');
        $this->save('op-2', 'X', 'Y');
        $this->save('op-1', 'B', 'C');
        $this->save('op-3', 'C', 'D');
        $this->save('op-2', 'Y', 'X');

        $pages = [];
        foreach ([0, 1, 2, 3] as $offset) {
            $page = $this->store->entriesOf($this->record(), 1, $offset);
            self::assertSame([3, 1, $offset], [$page->total, $page->limit, $page->offset]);
            $pages[] = $this->short($page);
        }

        self::assertSame([
            [['op-2', []]], // back at its first value: the field drops out, the operation stays
            [['op-3', ['departure' => ['C', 'D']]]],
            [['op-1', ['departure' => ['A', 'C']]]],
            [],
        ], $pages);
    }

    public function testWithoutGrantsTheyAreMissingFromEntriesTotalAndPages(): void
    {
        $grant = FieldChange::grant('5', null, 'edit');
        $field = static fn (string $old, string $new): FieldChange => FieldChange::value('departure', $old, $new);
        $all = [
            'grants' => ['5' => [null, 'edit']],
            'both' => ['departure' => ['A', 'B'], '5' => [null, 'edit']],
        ];
        // rows of one operation (null: cleared after writing) => changes with grants, changes without (null: no entry)
        $cases = [
            'only grants' => [[[$grant]], $all['grants'], null],
            'only grants, cleared' => [[[$grant], null], [], null],
            'grants in a row of their own' => [[[$field('A', 'B')], [$grant]], $all['both'], ['departure' => ['A', 'B']]],
            'grants in the row of a field' => [[[$field('A', 'B'), $grant]], $all['both'], ['departure' => ['A', 'B']]],
            'there and back' => [[[$field('A', 'B')], [$field('B', 'A')]], [], []],
            'there and back with grants' => [
                [[$field('A', 'B')], [$field('B', 'A'), $grant], [$grant]], $all['grants'], [],
            ],
            'field, cleared' => [[[$field('A', 'B'), $grant], null], [], []],
        ];
        foreach ($cases as $case => [$rows, $with, $without]) {
            $record = $this->record($case);
            foreach ($rows as $changes) {
                $changes === null
                    ? $this->store->clear($record, '9')
                    : $this->store->write($record, new Operation('op-1', 'Save'), RecordEvent::Changed, $changes);
            }
            foreach ([[true, $with], [false, $without]] as [$grants, $expected]) {
                $page = $this->store->entriesOf($record, 10, grants: $grants);
                self::assertSame($expected === null ? [] : [['op-1', $expected]], $this->short($page), $case);
                self::assertSame(count($page->items), $page->total, $case);
                self::assertSame(RecordEvent::Changed, ($page->items[0] ?? null)?->event ?? RecordEvent::Changed);
            }
        }
    }

    public function testWithoutGrantsPagesOrderAndTimeComeFromTheVisibleRows(): void
    {
        $grant = [FieldChange::grant('5', null, 'edit')];
        $this->store->write(
            $this->record(),
            new Operation('op-1', 'Create'),
            RecordEvent::Created,
            [FieldChange::value('departure', null, 'A'), ...$grant],
        );
        $this->save('op-2', 'A', 'B');
        $this->store->write($this->record(), new Operation('op-3', 'Share'), RecordEvent::Changed, $grant);
        $this->save('op-4', 'B', 'C');
        $this->connection->pdo()->exec("UPDATE audit_entries SET occurred_at = '2026-12-31 14:05:00'");
        $this->store->write($this->record(), new Operation('op-2', 'Booking.Rebook'), RecordEvent::Changed, $grant);

        $seen = [];
        foreach ([true, false] as $grants) {
            foreach ([0, 1, 2, 3, 4] as $offset) {
                $page = $this->store->entriesOf($this->record(), 1, $offset, $grants);
                self::assertSame($grants ? 4 : 3, $page->total);
                array_push($seen, ...array_column($this->short($page), 0));
            }
        }
        self::assertSame(['op-2', 'op-4', 'op-3', 'op-1', 'op-4', 'op-2', 'op-1'], $seen);

        [, $rebooked, $created] = $this->store->entriesOf($this->record(), 10, grants: false)->items;
        self::assertSame('2026-12-31 14:05:00', $rebooked->occurredAt->format('Y-m-d H:i:s'));
        self::assertSame(RecordEvent::Created, $created->event);
        self::assertSame(['departure'], array_column($created->changes, 'field'));
    }

    public function testAPageOfNegativeOrZeroSizeIsEmptyAndStillCounts(): void
    {
        $this->save('op-1', 'A', 'B', event: RecordEvent::Deleted);

        self::assertSame([], $this->store->entriesOf($this->record(), -5, -1)->items);
        self::assertSame(1, $this->store->entriesOf($this->record(), 0)->total);
        self::assertSame(1, $this->store->deletedOf('north', self::KIND, 0)->total);
    }

    public function testAnEntryCarriesEveryFormOfAChange(): void
    {
        $room = new Part('room', '12', 'Zimmer 12 "Süd" 🛏');
        $operation = new Operation('op-1', 'Booking.Create');
        $this->store->write($this->record(), $operation, RecordEvent::Created, [
            FieldChange::value('price', null, 10.0),
            FieldChange::value('nights', null, 9007199254740993),
            FieldChange::value('paid', true, false),
            FieldChange::value('extraBed', null, 'ja', $room),
            FieldChange::value('extraBed', null, 'nein', new Part('room', '13')),
            FieldChange::secret('pin'),
            FieldChange::reference('guest', null, 44),
            FieldChange::grant('5', null, 'edit'),
        ], 'B-1');
        $this->store->write($this->record(), $operation, RecordEvent::Changed, [
            FieldChange::secret('pin'),
            FieldChange::value('extraBed', 'ja', null, new Part('room', '12')),
            FieldChange::value('extraBed', 'nein', 'ja', new Part('room', '13')),
            FieldChange::reference('guest', 44, 45),
            FieldChange::grant('5', 'edit', 'all'),
        ]);

        $entry = $this->store->entriesOf($this->record(), 10)->items[0];

        self::assertEquals($operation, $entry->operation);
        self::assertNull($entry->operation->actor);
        self::assertSame([RecordEvent::Created, 'B-1', null], [$entry->event, $entry->key, $entry->clearedAt]);
        self::assertEqualsWithDelta(time(), $entry->occurredAt->getTimestamp(), 5);
        // One line per change, so type differences (10.0 and 10) show.
        self::assertSame(array_map(var_export(...), [
            FieldChange::value('price', null, 10.0),
            FieldChange::value('nights', null, 9007199254740993),
            FieldChange::value('paid', true, false),
            FieldChange::value('extraBed', null, 'ja', new Part('room', '13')),
            FieldChange::secret('pin'),
            FieldChange::reference('guest', null, 45),
            FieldChange::grant('5', null, 'all'),
        ], array_fill(0, 7, true)), array_map(var_export(...), $entry->changes, array_fill(0, 7, true)));
    }

    public function testAPartKeepsItsNameAndABinaryValueDoesNotStopTheSave(): void
    {
        $part = new Part('room', '12', 'Zimmer 12');
        $this->store->write($this->record(), new Operation('op-1', 'Rebook'), RecordEvent::Changed, [
            FieldChange::value('note', 'a', 'b', $part),
            FieldChange::value('note', 'b', "\xff\0c", new Part('room', '12')),
        ]);

        $change = $this->store->entriesOf($this->record(), 10)->items[0]->changes[0];
        self::assertEquals([$part, 'a', "\u{FFFD}\0c"], [$change->part, $change->old, $change->new]);
    }

    public function testClearingLeavesNeitherAValueNorTheKeyInAnyColumn(): void
    {
        $this->save('op-1', null, self::MAIL, event: RecordEvent::Created, key: self::MAIL);
        $this->store->write(
            $this->record(),
            new Operation('op-2', 'Note.Add', '8'),
            RecordEvent::Changed,
            [FieldChange::value('text', null, 'call ' . self::MAIL, new Part('note', '3', self::MAIL))],
        );
        $this->save('op-9', null, 'B', $this->record('2'), key: 'other');
        self::assertSame(2, $this->store->clear($this->record(), '9'));
        $firstClear = $this->store->entriesOf($this->record(), 10)->items[0]->clearedAt;
        $this->save('op-3', self::MAIL, null, event: RecordEvent::Deleted, key: self::MAIL);
        self::assertSame(1, $this->store->clear($this->record(), null));
        self::assertSame(0, $this->store->clear($this->record(), '9'));

        $stored = $this->connection->pdo()->query("SELECT * FROM audit_entries WHERE record_id = '1'");
        self::assertNotFalse($stored);
        $rows = $stored->fetchAll(PDO::FETCH_ASSOC);
        self::assertCount(3, $rows);
        self::assertStringNotContainsString('anna', strtolower(serialize($rows)));
        self::assertSame([null, null, null], array_column($rows, 'changes'));

        $entries = $this->store->entriesOf($this->record(), 10)->items;
        self::assertSame(
            [['op-3', 'Booking.Rebook', '7', null], ['op-2', 'Note.Add', '8', '9'], ['op-1', 'Booking.Rebook', '7', '9']],
            array_map(static fn (Entry $e): array => [
                $e->operation->id, $e->operation->action, $e->operation->actor, $e->clearedBy,
            ], $entries),
        );
        self::assertNotNull($entries[0]->clearedAt);
        self::assertNotNull($firstClear);
        self::assertEquals($firstClear, $entries[1]->clearedAt);

        $deleted = $this->store->deletedOf('north', self::KIND, 10)->items[0];
        self::assertSame(['1', null], [$deleted->id, $deleted->key]);
        self::assertEquals([$entries[0]->clearedAt, null], [$deleted->clearedAt, $deleted->clearedBy]);
        self::assertSame([], $this->deletedIds(self::MAIL));
        self::assertEquals($deleted, $this->store->deletedRecord('north', self::KIND, $deleted->entry));
        self::assertSame('other', $this->store->entriesOf($this->record('2'), 10)->items[0]->key);
    }

    public function testALivingRecordIsNeverAmongTheDeletedOnes(): void
    {
        $note = new Part('note', '3');
        $this->save('op-1', null, 'A', event: RecordEvent::Created);
        $this->store->write($this->record(), new Operation('op-2', 'Note.Remove'), RecordEvent::Changed, [
            FieldChange::value('text', 'hello', null, $note),
        ]);
        self::assertSame([], $this->deletedIds());

        $this->save('op-3', 'A', null, event: RecordEvent::Deleted);
        self::assertSame(['1'], $this->deletedIds());
        $entry = $this->store->deletedOf('north', self::KIND, 1)->items[0]->entry;
        self::assertSame('op-3', $this->store->deletedRecord('north', self::KIND, $entry)?->operation->id);
        self::assertNull($this->store->deletedRecord('north', self::KIND, $entry - 1), 'the entry of a change');

        // The id is given out again: the new record lives and does not show the log of the former one.
        $this->save('op-4', null, 'Z', event: RecordEvent::Created);
        self::assertSame([], $this->deletedIds());
        self::assertNull($this->store->deletedRecord('north', self::KIND, $entry));
        self::assertSame(['op-4'], array_column($this->short($this->store->entriesOf($this->record(), 10)), 0));
        self::assertSame(1, $this->store->entriesOf($this->record(), 10)->total);

        $this->save('op-5', 'Z', null, event: RecordEvent::Deleted);
        self::assertSame(['1'], $this->deletedIds());
        self::assertSame(5, $this->store->clear($this->record(), '9'));
    }

    public function testAKeyGivenOutAgainMixesNoTwoRecords(): void
    {
        $this->save('op-1', 'A', null, $this->record('1'), RecordEvent::Deleted, 'B-1');
        $this->save('op-2', null, 'X', $this->record('2'), RecordEvent::Created, 'B-1');
        self::assertSame(['1'], $this->deletedIds('B-1'));
        self::assertSame([['op-1', ['departure' => ['A', null]]]], $this->short($this->store->entriesOf($this->record('1'), 9)));
        self::assertSame([['op-2', ['departure' => [null, 'X']]]], $this->short($this->store->entriesOf($this->record('2'), 9)));

        $this->save('op-3', 'X', null, $this->record('2'), RecordEvent::Deleted, 'B-1');
        $this->save('op-4', 'X', null, $this->record('3'), RecordEvent::Deleted, 'b-1');
        self::assertSame(['2', '1'], $this->deletedIds('B-1'));
        $second = $this->store->deletedOf('north', self::KIND, 1, 1);
        self::assertSame(['2', 'B-1', 3], [$second->items[0]->id, $second->items[0]->key, $second->total]);
        self::assertEquals(new Operation('op-3', 'Booking.Rebook', '7'), $second->items[0]->operation);
        self::assertSame('2', $this->store->deletedRecord('north', self::KIND, $second->items[0]->entry)?->id);
    }

    public function testTheLogGoesWithTheTransactionOfTheCaller(): void
    {
        $this->connection->pdo()->beginTransaction();
        $this->save('op-1', 'A', 'B');
        self::assertTrue($this->connection->pdo()->inTransaction());
        $this->connection->pdo()->rollBack();

        self::assertSame(0, $this->store->entriesOf($this->record(), 10)->total);
    }

    public function testASaveWithoutAChangeWritesNothingButCreatingAndDeletingAlwaysDo(): void
    {
        foreach ([[RecordEvent::Changed, 0], [RecordEvent::Created, 1], [RecordEvent::Deleted, 2]] as [$event, $total]) {
            $this->store->write($this->record(), new Operation('op-' . $event->value, 'Save'), $event, []);
            self::assertSame($total, $this->store->entriesOf($this->record(), 10)->total, $event->name);
        }
    }

    public function testATableNameThatIsNoPlainIdentifierIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AuditStore($this->connection, 'audit_entries; DROP TABLE x');
    }

    public function testTheMigrationRunnerAppliesTheShippedFileOnce(): void
    {
        $pdo = $this->connection->pdo();
        $pdo->exec('DROP TABLE audit_entries');
        $pdo->exec('DROP TABLE IF EXISTS jardis_migration');
        $root = sys_get_temp_dir() . '/audit-' . bin2hex(random_bytes(6));
        mkdir($root . '/vendor/jardissupport', recursive: true);
        symlink(dirname(__DIR__, 2), $root . '/vendor/jardissupport/audit');

        try {
            $lines = [];
            $report = static function (string $line) use (&$lines): void {
                $lines[] = $line;
            };
            (new Migration($root, $pdo, true, $report))->run();
            $this->save('op-1', 'A', 'B');
            (new Migration($root, $pdo, true, $report))->run();
        } finally {
            unlink($root . '/vendor/jardissupport/audit');
            rmdir($root . '/vendor/jardissupport');
            rmdir($root . '/vendor');
            rmdir($root);
        }

        self::assertStringContainsString('jardissupport/audit', implode("\n", $lines));
        self::assertSame(1, $this->store->entriesOf($this->record(), 10)->total);
    }
}
