<?php

namespace Database\Seeders;

use App\Support\LocalMongoDatabase;
use App\Support\ProvisionalMongoIndexes;
use DateTimeImmutable;
use LogicException;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Exception\Exception as MongoDriverException;
use MongoDB\Driver\Session;
use MongoDB\Driver\WriteConcern;
use RuntimeException;

use function MongoDB\with_transaction;

class SlotLockFixtures
{
    private const SET = 'slk20-v1';

    public function __construct(
        private readonly LocalMongoDatabase $target,
        private readonly ProvisionalMongoIndexes $indexes
    ) {}

    public function seed(bool $reset = false): void
    {
        $database = $this->target->connect();
        $this->indexes->apply($database);
        $documents = $this->documents();

        try {
            with_transaction($database->getManager()->startSession(), function (Session $session) use ($database, $documents, $reset): void {
                if ($reset) {
                    foreach (array_reverse($documents, preserve_keys: true) as $name => $rows) {
                        $database->selectCollection($name)->deleteMany([
                            '_id' => ['$in' => array_column($rows, '_id')],
                            'fixture_set' => self::SET,
                        ], ['session' => $session]);
                    }
                }

                foreach ($documents as $name => $rows) {
                    $collection = $database->selectCollection($name);
                    foreach ($rows as $row) {
                        $collection->replaceOne(
                            ['_id' => $row['_id'], 'fixture_set' => self::SET],
                            $row,
                            ['upsert' => true, 'session' => $session]
                        );
                    }
                }
            }, ['writeConcern' => new WriteConcern(WriteConcern::MAJORITY)]);
        } catch (MongoDriverException $exception) {
            throw new RuntimeException($exception->getCode() === 11000
                ? 'A fixture ID or unique value is already in use.'
                : 'Unable to write fixtures in a MongoDB replica-set transaction.');
        }
    }

    /** @return array<string, list<array{_id: ObjectId, ...}>> */
    private function documents(): array
    {
        $admin = $this->document(101, [
            'name' => 'Fixture Administrator',
            'email' => 'slk20-admin@example.test',
            'role' => 'admin',
            'is_active' => false,
            'password' => null,
        ]);
        $operator = $this->document(102, [
            'name' => 'Fixture Operator',
            'email' => 'slk20-operator@example.test',
            'role' => 'operator',
            'is_active' => false,
            'password' => null,
        ]);

        $guests = [
            $this->document(201, ['name' => 'Fixture Guest One', 'email' => 'slk20-guest-one@example.test']),
            $this->document(202, ['name' => 'Fixture Guest Two', 'email' => 'slk20-guest-two@example.test']),
        ];
        $meetingRoom = $this->document(301, [
            'operator_id' => $operator['_id'],
            'name' => 'Fixture Meeting Room',
            'slug' => 'slk20-meeting-room',
            'capacity' => 8,
            'timezone' => 'Asia/Manila',
            'operating_hours' => ['days' => [1, 2, 3, 4, 5], 'opens_at' => '09:00', 'closes_at' => '18:00'],
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 0,
            'hourly_price_minor' => 50_000,
            'daily_price_minor' => 350_000,
            'currency' => 'PHP',
            'is_active' => true,
        ]);
        $studio = $this->document(302, [
            'operator_id' => $operator['_id'],
            'name' => 'Fixture Studio',
            'slug' => 'slk20-studio',
            'capacity' => 15,
            'timezone' => 'Asia/Manila',
            'operating_hours' => ['days' => [1, 2, 3, 4, 5], 'opens_at' => '09:00', 'closes_at' => '17:00'],
            'buffer_before_minutes' => 30,
            'buffer_after_minutes' => 60,
            'hourly_price_minor' => 90_000,
            'daily_price_minor' => 600_000,
            'currency' => 'PHP',
            'is_active' => true,
        ]);

        $bookings = [
            $this->booking(1, $meetingRoom, $guests[0], 'hourly', 'approved', '2027-03-15T02:00:00Z', '2027-03-15T03:00:00Z'),
            $this->booking(2, $meetingRoom, $guests[1], 'hourly', 'pending', '2027-03-15T03:00:00Z', '2027-03-15T04:00:00Z',
                createdAt: '2027-03-15T00:00:00Z', expiresAt: '2027-03-15T03:00:00Z'),
            $this->booking(3, $meetingRoom, $guests[0], 'hourly', 'expired', '2027-03-15T03:00:00Z', '2027-03-15T04:00:00Z',
                createdAt: '2027-03-13T23:00:00Z', expiresAt: '2027-03-14T23:00:00Z'),
            $this->booking(4, $meetingRoom, $guests[1], 'hourly', 'rejected', '2027-03-15T04:00:00Z', '2027-03-15T05:00:00Z',
                reason: 'Fixture request declined'),
            $this->booking(5, $studio, $guests[0], 'daily', 'approved', '2027-03-16T01:00:00Z', '2027-03-16T09:00:00Z'),
            $this->booking(6, $studio, $guests[1], 'hourly', 'cancelled', '2027-03-19T02:00:00Z', '2027-03-19T03:00:00Z',
                reason: 'Fixture operator cancelled the booking'),
            $this->booking(7, $studio, $guests[0], 'hourly', 'approved', '2027-03-18T01:00:00Z', '2027-03-18T02:00:00Z'),
            $this->booking(8, $studio, $guests[1], 'hourly', 'approved', '2027-03-18T03:00:00Z', '2027-03-18T04:00:00Z'),
        ];

        return [
            'users' => [$admin, $operator],
            'customers' => $guests,
            'spaces' => [$meetingRoom, $studio],
            'bookings' => $bookings,
            'blocked_periods' => [$this->document(501, [
                'space_id' => $studio['_id'],
                'created_by' => $operator['_id'],
                'start_utc' => $this->date('2027-03-17T02:00:00Z'),
                'end_utc' => $this->date('2027-03-17T04:00:00Z'),
                'reason' => 'Fixture studio maintenance',
            ])],
        ];
    }

    /**
     * @param  array{_id: ObjectId, ...}  $space
     * @param  array{_id: ObjectId, ...}  $guest
     * @return array{_id: ObjectId, ...}
     */
    private function booking(
        int $number,
        array $space,
        array $guest,
        string $type,
        string $status,
        string $start,
        string $end,
        string $createdAt = '2027-03-14T00:00:00Z',
        ?string $expiresAt = null,
        ?string $reason = null
    ): array {
        $created = new DateTimeImmutable($createdAt);
        $expiry = $expiresAt === null ? null : new DateTimeImmutable($expiresAt);
        $updated = match ($status) {
            'pending' => $created,
            'expired' => $expiry ?? throw new LogicException('An expired fixture requires an expiry date.'),
            default => $created->modify('+30 minutes'),
        };
        $history = [[
            'status' => 'pending',
            'at' => new UTCDateTime($created),
            'customer_id' => $guest['_id'],
        ]];

        if ($status !== 'pending') {
            $history[] = [
                'status' => $status,
                'at' => new UTCDateTime($updated),
                'actor_id' => $status === 'expired' ? null : $space['operator_id'],
                'reason' => $reason,
            ];
        }

        $rate = $type === 'daily' ? $space['daily_price_minor'] : $space['hourly_price_minor'];

        return $this->document(400 + $number, [
            'space_id' => $space['_id'],
            'customer_id' => $guest['_id'],
            'reference_code' => sprintf('SLK20-DEMO-%03d', $number),
            'type' => $type,
            'status' => $status,
            'start_utc' => $this->date($start),
            'end_utc' => $this->date($end),
            'expires_at' => $expiry === null ? null : new UTCDateTime($expiry),
            'pricing_snapshot' => [
                'unit' => $type === 'daily' ? 'day' : 'hour',
                'quantity' => 1,
                'rate_minor' => $rate,
                'total_minor' => $rate,
                'currency' => $space['currency'],
            ],
            'guest_snapshot' => [
                'name' => $guest['name'],
                'email' => $guest['email'],
                'email_verified_at' => new UTCDateTime($created->modify('-5 minutes')),
            ],
            'activity_history' => $history,
        ], $createdAt, $updated->format(DATE_ATOM));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{_id: ObjectId, ...}
     */
    private function document(
        int $id,
        array $fields,
        string $createdAt = '2027-03-01T00:00:00Z',
        ?string $updatedAt = null
    ): array {
        return [
            '_id' => new ObjectId(sprintf('%024x', 0x20_0000 + $id)),
            'fixture_set' => self::SET,
            'created_at' => $this->date($createdAt),
            'updated_at' => $this->date($updatedAt ?? $createdAt),
        ] + $fields;
    }

    private function date(string $instant): UTCDateTime
    {
        return new UTCDateTime(new DateTimeImmutable($instant));
    }
}
