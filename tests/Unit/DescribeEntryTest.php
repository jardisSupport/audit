<?php

declare(strict_types=1);

namespace JardisSupport\Audit\Tests\Unit;

use DateTimeImmutable;
use JardisSupport\Audit\Data\Entry;
use JardisSupport\Audit\Data\FieldChange;
use JardisSupport\Audit\Data\Operation;
use JardisSupport\Audit\Data\Part;
use JardisSupport\Audit\Data\RecordEvent;
use JardisSupport\Audit\Handler\Entry\DescribeEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An entry leaves the application with names instead of columns, and never with a value that is not open today. */
final class DescribeEntryTest extends TestCase
{
    private const FIELDS = [
        'booking' => [
            'id' => ['name' => 'id', 'row' => true],
            'arrival' => ['name' => 'arrival', 'label' => 'Anreise', 'wire' => 'date'],
            'paid_at' => ['name' => 'paidAt', 'wire' => 'date-time'],
            'wake_up' => ['name' => 'wakeUp', 'wire' => 'time'],
            'is_paid' => ['name' => 'isPaid', 'wire' => 'boolean'],
            'guest_id' => ['name' => 'guest', 'label' => 'Gast'],
            'door_code' => ['name' => 'doorCode', 'hidden' => true],
            'price' => ['name' => 'price'],
        ],
        'room' => [
            'id' => ['name' => 'id', 'row' => true, 'hidden' => true],
            'price' => ['name' => 'rate', 'label' => 'Zimmerpreis'],
        ],
    ];

    private const LABELS = ['Booking.Rebook' => 'Umbuchen', 'room' => 'Zimmer'];

    /**
     * @return array<string, array{0: FieldChange, 1: array<string, mixed>|null}>
     */
    public static function changes(): array
    {
        $room = new Part('room', '12', 'Room 12');
        $inRoom = ['name' => 'room', 'label' => 'Zimmer', 'key' => 'Room 12'];
        $value = static fn (string $name, string $label, mixed $old, mixed $new): array => [
            'part' => null,
            'type' => 'value',
            'field' => ['name' => $name, 'label' => $label],
            'old' => $old,
            'new' => $new,
        ];
        $closed = static fn (string $type, string $name, string $label): array => [
            'part' => null,
            'type' => $type,
            'field' => ['name' => $name, 'label' => $label],
        ];

        return [
            'value without format stays as stored, no label: the name' => [
                FieldChange::value('price', 5, '5.50'),
                $value('price', 'price', 5, '5.50'),
            ],
            'date' => [
                FieldChange::value('arrival', '2027-01-03 00:00:00', '2027-01-05 00:00:00'),
                $value('arrival', 'Anreise', '2027-01-03', '2027-01-05'),
            ],
            'date-time' => [
                FieldChange::value('paid_at', null, '2027-01-03 08:30:00'),
                $value('paidAt', 'paidAt', null, '2027-01-03T08:30:00+00:00'),
            ],
            'time stored with a date' => [
                FieldChange::value('wake_up', '1970-01-01 06:15:00', '2027-01-03 07:00:00'),
                $value('wakeUp', 'wakeUp', '06:15:00', '07:00:00'),
            ],
            'time stored without a date, and none' => [
                FieldChange::value('wake_up', '06:15:00', null),
                $value('wakeUp', 'wakeUp', '06:15:00', null),
            ],
            'boolean' => [FieldChange::value('is_paid', 0, 1), $value('isPaid', 'isPaid', false, true)],
            'secret' => [FieldChange::secret('price'), $closed('secret', 'price', 'price')],
            'reference' => [FieldChange::reference('guest_id', 44, 45), $closed('reference', 'guest', 'Gast')],
            'stored openly, hidden today' => [
                FieldChange::value('door_code', 'x1', 'x2'),
                $closed('hidden', 'doorCode', 'doorCode'),
            ],
            'stored as secret, hidden today' => [
                FieldChange::secret('door_code'),
                $closed('secret', 'doorCode', 'doorCode'),
            ],
            'stored as reference, hidden today' => [
                FieldChange::reference('door_code', 1, 2),
                $closed('reference', 'doorCode', 'doorCode'),
            ],
            'unknown column' => [FieldChange::value('gone', 'a', 'b'), $closed('value', 'gone', 'gone')],
            'unknown part, its column is not looked up at the root' => [
                FieldChange::value('price', 1, 2, new Part('minibar', '3')),
                [
                    'part' => ['name' => 'minibar', 'label' => 'minibar', 'key' => null],
                    'type' => 'value',
                    'field' => ['name' => 'price', 'label' => 'price'],
                ],
            ],
            'field of a part' => [
                FieldChange::value('price', 80, 90, $room),
                [
                    'part' => $inRoom,
                    'type' => 'value',
                    'field' => ['name' => 'rate', 'label' => 'Zimmerpreis'],
                    'old' => 80,
                    'new' => 90,
                ],
            ],
            'row number of a part: created' => [
                FieldChange::value('id', null, 12, $room),
                ['part' => $inRoom, 'type' => 'created'],
            ],
            'row number of a part: deleted' => [
                FieldChange::reference('id', 12, null, $room),
                ['part' => $inRoom, 'type' => 'deleted'],
            ],
            'row number of a part: replaced is neither' => [
                FieldChange::value('id', 12, 13, $room),
                ['part' => $inRoom, 'type' => 'hidden', 'field' => ['name' => 'id', 'label' => 'id']],
            ],
            'row number of the record drops out' => [FieldChange::value('id', null, 1001), null],
            'grant: the group is no field' => [
                FieldChange::grant('5', null, 'edit'),
                ['part' => null, 'type' => 'grant', 'group' => '5', 'old' => null, 'new' => 'edit'],
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $expected
     */
    #[DataProvider('changes')]
    public function testAChangeIsNamedAndShowsOnlyOpenValues(FieldChange $change, ?array $expected): void
    {
        $price = FieldChange::value('price', 1, 2);
        $described = (new DescribeEntry())(self::entry([$change, $price]), 'booking', self::FIELDS, self::LABELS);

        // The second change stands for the list: it has no gap where a change drops out.
        $last = [
            'part' => null,
            'type' => 'value',
            'field' => ['name' => 'price', 'label' => 'price'],
            'old' => 1,
            'new' => 2,
        ];
        self::assertSame($expected === null ? [$last] : [$expected, $last], $described['changes']);
    }

    public function testAnEntryShowsWhoDidWhatWhenWithoutOperationIdAndKey(): void
    {
        self::assertSame(
            [
                'action' => ['name' => 'Booking.Rebook', 'label' => 'Umbuchen'],
                'occurredAt' => '2027-01-03T08:30:00+00:00',
                'actor' => '7',
                'event' => 'changed',
                'clearedAt' => null,
                'clearedBy' => null,
                'changes' => [],
            ],
            (new DescribeEntry())(self::entry([]), 'booking', self::FIELDS, self::LABELS),
        );
    }

    public function testAClearedEntryWithoutNamesStaysReadable(): void
    {
        foreach (['created' => RecordEvent::Created, 'deleted' => RecordEvent::Deleted] as $name => $event) {
            $entry = new Entry(
                new Operation('op-1', 'Booking.Rebook'),
                $event,
                new DateTimeImmutable('2027-01-03 08:30:00+00:00'),
                null,
                [],
                new DateTimeImmutable('2027-02-01 10:00:00+00:00'),
                '9',
            );

            self::assertSame(
                [
                    'action' => ['name' => 'Booking.Rebook', 'label' => 'Booking.Rebook'],
                    'occurredAt' => '2027-01-03T08:30:00+00:00',
                    'actor' => null,
                    'event' => $name,
                    'clearedAt' => '2027-02-01T10:00:00+00:00',
                    'clearedBy' => '9',
                    'changes' => [],
                ],
                (new DescribeEntry())($entry, 'booking', []),
            );
        }
    }

    /**
     * @param list<FieldChange> $changes
     */
    private static function entry(array $changes): Entry
    {
        return new Entry(
            new Operation('op-1', 'Booking.Rebook', '7'),
            RecordEvent::Changed,
            new DateTimeImmutable('2027-01-03 08:30:00.123456+00:00'),
            'B-2027-1',
            $changes,
            null,
            null,
        );
    }
}
