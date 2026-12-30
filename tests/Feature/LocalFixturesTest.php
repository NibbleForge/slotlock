<?php

use App\Models\User;
use App\Support\LocalMongoDatabase;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Artisan;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Model\BSONDocument;

beforeEach(function (): void {
    expect(app()->environment())->toBe('testing');
    expect(config('database.connections.mongodb.database'))->toBe('slotlock_test');
});

it('seeds the same documents and identifiers on repeated runs', function (): void {
    expect(Artisan::call('db:seed'))->toBe(0);
    $database = app(LocalMongoDatabase::class)->connect();
    $counts = ['users' => 2, 'spaces' => 2, 'customers' => 2, 'bookings' => 8, 'blocked_periods' => 1];
    $snapshot = function () use ($database, $counts): array {
        $documents = [];
        foreach ($counts as $collection => $count) {
            $rows = $database->selectCollection($collection)
                ->find(['fixture_set' => 'slk20-v1'], ['sort' => ['_id' => 1]])->toArray();
            expect($rows)->toHaveCount($count);
            $documents[$collection] = json_encode($rows, JSON_THROW_ON_ERROR);
        }

        return $documents;
    };

    $first = $snapshot();

    expect(Artisan::call('db:seed'))->toBe(0);
    expect($snapshot())->toBe($first);
});

it('stores referenced BSON fixtures and inactive users without usable credentials', function (): void {
    expect(Artisan::call('db:seed'))->toBe(0);
    $database = app(LocalMongoDatabase::class)->connect();
    $fixture = ['fixture_set' => 'slk20-v1'];

    $provider = new EloquentUserProvider(app(Hasher::class), User::class);
    $roles = [];
    foreach ($database->selectCollection('users')->find($fixture) as $record) {
        expect($record['is_active'])->toBeFalse();
        expect($record['password'])->toBeNull();
        expect((array) $record)->not->toHaveKeys(['remember_token', 'mfa_secret', 'reset_token']);
        $credentials = [
            'email' => $record['email'],
            'password' => 'fixture-auth-attempt',
        ];
        $account = $provider->retrieveByCredentials($credentials);
        expect($account)->toBeInstanceOf(User::class);
        assert($account instanceof User);
        expect($provider->validateCredentials($account, $credentials))->toBeFalse();
        $roles[] = $record['role'];
    }
    expect($roles)->toEqualCanonicalizing(['admin', 'operator']);

    foreach ($database->selectCollection('spaces')->find($fixture) as $space) {
        expect($space['operator_id'])->toBeInstanceOf(ObjectId::class);
        expect($database->selectCollection('users')->countDocuments([
            '_id' => $space['operator_id'], 'role' => 'operator',
        ]))->toBe(1);
    }

    $bookings = $database->selectCollection('bookings');
    $statuses = [];
    foreach ($bookings->find($fixture) as $booking) {
        expect($booking['space_id'])->toBeInstanceOf(ObjectId::class);
        expect($booking['customer_id'])->toBeInstanceOf(ObjectId::class);
        expect($database->selectCollection('spaces')->countDocuments(['_id' => $booking['space_id']]))->toBe(1);
        expect($database->selectCollection('customers')->countDocuments(['_id' => $booking['customer_id']]))->toBe(1);
        expect($booking['start_utc'])->toBeInstanceOf(UTCDateTime::class);
        expect($booking['end_utc'])->toBeInstanceOf(UTCDateTime::class);
        expect($booking['start_utc']->toDateTimeImmutable())->toBeLessThan($booking['end_utc']->toDateTimeImmutable());
        expect($booking['created_at'])->toBeInstanceOf(UTCDateTime::class);
        expect($booking['updated_at'])->toBeInstanceOf(UTCDateTime::class);
        expect($booking['guest_snapshot']['email_verified_at'])->toBeInstanceOf(UTCDateTime::class);
        foreach ($booking['activity_history'] as $entry) {
            expect($entry['at'])->toBeInstanceOf(UTCDateTime::class);
        }
        $statuses[] = $booking['status'];
    }
    expect(array_values(array_unique($statuses)))->toEqualCanonicalizing(['approved', 'pending', 'rejected', 'cancelled', 'expired']);

    $block = $database->selectCollection('blocked_periods')->findOne($fixture);
    expect($block)->toBeInstanceOf(BSONDocument::class);
    expect($block['start_utc'])->toBeInstanceOf(UTCDateTime::class);
    expect($block['end_utc'])->toBeInstanceOf(UTCDateTime::class);
    expect($database->selectCollection('spaces')->countDocuments([
        '_id' => $block['space_id'], 'operator_id' => $block['created_by'],
    ]))->toBe(1);
    expect($bookings->countDocuments([
        'space_id' => $block['space_id'],
        'start_utc' => ['$lt' => $block['end_utc']],
        'end_utc' => ['$gt' => $block['start_utc']],
        'status' => ['$in' => ['approved', 'pending']],
    ]))->toBe(0);
});

it('demonstrates half-open intervals, operating-day bookings and maximum buffers', function (): void {
    expect(Artisan::call('db:seed'))->toBe(0);
    $database = app(LocalMongoDatabase::class)->connect();
    $bookings = $database->selectCollection('bookings');
    $booking = fn (string $suffix) => $bookings->findOne(['reference_code' => 'SLK20-DEMO-'.$suffix]);
    $approved = $booking('001');
    $pending = $booking('002');
    $expired = $booking('003');
    $daily = $booking('005');

    expect($approved['end_utc']->toDateTimeImmutable())->toEqual($pending['start_utc']->toDateTimeImmutable());
    expect($pending['expires_at'])->toBeInstanceOf(UTCDateTime::class);
    expect($pending['expires_at']->toDateTimeImmutable()->format(DATE_ATOM))->toBe('2027-03-15T03:00:00+00:00');
    expect($expired['expires_at'])->toBeInstanceOf(UTCDateTime::class);
    expect($expired['expires_at']->toDateTimeImmutable()->format(DATE_ATOM))->toBe('2027-03-14T23:00:00+00:00');
    expect($bookings->countDocuments([
        'fixture_set' => 'slk20-v1',
        'status' => 'pending', 'expires_at' => ['$gt' => new UTCDateTime(new DateTimeImmutable('2027-03-15T01:00:00Z'))],
    ]))->toBe(1);
    expect($daily['start_utc']->toDateTimeImmutable()->format(DATE_ATOM))->toBe('2027-03-16T01:00:00+00:00');
    expect($daily['end_utc']->toDateTimeImmutable()->format(DATE_ATOM))->toBe('2027-03-16T09:00:00+00:00');

    $first = $booking('007');
    $second = $booking('008');
    $studio = $database->selectCollection('spaces')->findOne(['slug' => 'slk20-studio']);
    expect((string) $first['space_id'])->toBe((string) $studio['_id']);
    expect((string) $second['space_id'])->toBe((string) $studio['_id']);
    expect($first['status'])->toBe('approved');
    expect($second['status'])->toBe('approved');
    $gapMinutes = ($second['start_utc']->toDateTimeImmutable()->getTimestamp()
        - $first['end_utc']->toDateTimeImmutable()->getTimestamp()) / 60;
    expect($gapMinutes)->toEqual(60);
    expect($studio['buffer_before_minutes'])->toBe(30);
    expect($studio['buffer_after_minutes'])->toBe(60);
    expect($gapMinutes)->toEqual(max($studio['buffer_before_minutes'], $studio['buffer_after_minutes']));
    expect($gapMinutes)->toBeLessThan($studio['buffer_before_minutes'] + $studio['buffer_after_minutes']);
});

it('restores fixture records twice and preserves unrelated documents and indexes', function (): void {
    expect(Artisan::call('slotlock:reset-fixtures'))->toBe(0);
    $spaces = app(LocalMongoDatabase::class)->connect()->selectCollection('spaces');
    $fixture = $spaces->findOne(['slug' => 'slk20-meeting-room']);
    $unrelated = new ObjectId;
    $spaces->insertOne(['_id' => $unrelated, 'slug' => "slk20-test-{$unrelated}"]);

    try {
        $spaces->updateOne(['_id' => $fixture['_id']], ['$set' => ['name' => 'Edited name', 'local_field' => true]]);

        expect(Artisan::call('slotlock:reset-fixtures'))->toBe(0);
        expect(Artisan::call('slotlock:reset-fixtures'))->toBe(0);

        $restored = $spaces->findOne(['_id' => $fixture['_id']]);
        expect($restored['name'])->toBe($fixture['name']);
        expect(isset($restored['local_field']))->toBeFalse();
        expect($spaces->countDocuments(['fixture_set' => 'slk20-v1']))->toBe(2);
        expect($spaces->countDocuments(['_id' => $unrelated]))->toBe(1);
        expect(array_map(fn ($index) => $index->getName(), iterator_to_array($spaces->listIndexes())))
            ->toContain('spaces_slug_unique');
    } finally {
        $spaces->deleteOne(['_id' => $unrelated]);
    }
});

it('rolls a fixture reset back when an unrelated record owns a fixture key', function (): void {
    expect(Artisan::call('db:seed'))->toBe(0);
    $database = app(LocalMongoDatabase::class)->connect();
    $spaces = $database->selectCollection('spaces');
    $bookings = $database->selectCollection('bookings');
    $fixture = $bookings->findOne(['reference_code' => 'SLK20-DEMO-008']);
    $spaces->updateOne(['slug' => 'slk20-meeting-room'], ['$set' => ['name' => 'Preserved on failure']]);
    $bookings->updateOne(['_id' => $fixture['_id']], ['$unset' => ['fixture_set' => '']]);

    try {
        expect(fn () => Artisan::call('slotlock:reset-fixtures'))
            ->toThrow(RuntimeException::class, 'A fixture ID or unique value is already in use.');

        expect($spaces->findOne(['slug' => 'slk20-meeting-room'])['name'])->toBe('Preserved on failure');
        expect($bookings->countDocuments(['fixture_set' => 'slk20-v1']))->toBe(7);
        expect($bookings->countDocuments(['_id' => $fixture['_id'], 'fixture_set' => ['$exists' => false]]))->toBe(1);
    } finally {
        $bookings->updateOne(['_id' => $fixture['_id']], ['$set' => ['fixture_set' => 'slk20-v1']]);
        Artisan::call('db:seed');
    }
});
