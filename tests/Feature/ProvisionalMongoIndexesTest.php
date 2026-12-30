<?php

use App\Support\LocalMongoDatabase;
use Illuminate\Support\Facades\Artisan;
use MongoDB\BSON\ObjectId;
use MongoDB\Driver\Exception\BulkWriteException;

beforeEach(function (): void {
    expect(app()->environment())->toBe('testing');
    expect(config('database.connections.mongodb.database'))->toBe('slotlock_test');
});

it('creates the provisional baseline repeatedly with the expected keys and options', function (): void {
    expect(Artisan::call('slotlock:indexes'))->toBe(0);
    expect(Artisan::call('slotlock:indexes'))->toBe(0);

    $database = app(LocalMongoDatabase::class)->connect();
    $expected = [
        'users' => ['users_email_unique' => [['email' => 1], true]],
        'spaces' => [
            'spaces_slug_unique' => [['slug' => 1], true],
            'spaces_operator_id' => [['operator_id' => 1], false],
        ],
        'bookings' => [
            'bookings_space_interval' => [['space_id' => 1, 'start_utc' => 1, 'end_utc' => 1], false],
            'bookings_reference_code_unique' => [['reference_code' => 1], true],
            'bookings_status' => [['status' => 1], false],
            'bookings_customer_id' => [['customer_id' => 1], false],
            'bookings_status_expires_at' => [['status' => 1, 'expires_at' => 1], false],
        ],
        'blocked_periods' => [
            'blocked_periods_space_interval' => [['space_id' => 1, 'start_utc' => 1, 'end_utc' => 1], false],
        ],
    ];

    foreach ($expected as $collection => $definitions) {
        $actual = [];
        foreach ($database->selectCollection($collection)->listIndexes() as $index) {
            $actual[$index->getName()] = [$index->getKey(), $index->isUnique()];
            expect(isset($index['expireAfterSeconds']))->toBeFalse();
        }

        expect($actual)->toMatchArray($definitions);
    }
});

it('rejects duplicate indexed values on different documents', function (string $collectionName, string $field): void {
    expect(Artisan::call('slotlock:indexes'))->toBe(0);
    $collection = app(LocalMongoDatabase::class)->connect()->selectCollection($collectionName);
    $firstId = new ObjectId;
    $secondId = new ObjectId;
    $value = "slk20-test-{$firstId}@example.test";

    try {
        $collection->insertOne(['_id' => $firstId, $field => $value]);

        expect(fn () => $collection->insertOne(['_id' => $secondId, $field => $value]))
            ->toThrow(BulkWriteException::class, 'E11000');
    } finally {
        $collection->deleteMany(['_id' => ['$in' => [$firstId, $secondId]]]);
    }
})->with([
    'account email' => ['users', 'email'],
    'space slug' => ['spaces', 'slug'],
    'booking reference' => ['bookings', 'reference_code'],
]);

it('reports a conflicting definition without replacing it', function (): void {
    expect(Artisan::call('slotlock:indexes'))->toBe(0);
    $bookings = app(LocalMongoDatabase::class)->connect()->selectCollection('bookings');
    $bookings->dropIndex('bookings_status');

    try {
        $bookings->createIndex(['type' => 1], ['name' => 'bookings_status']);

        expect(fn () => Artisan::call('slotlock:indexes'))
            ->toThrow(RuntimeException::class, 'Conflicting provisional index on bookings.');
        $definitions = [];
        foreach ($bookings->listIndexes() as $index) {
            $definitions[$index->getName()] = $index->getKey();
        }
        expect($definitions['bookings_status'])->toBe(['type' => 1]);
    } finally {
        $bookings->dropIndex('bookings_status');
        Artisan::call('slotlock:indexes');
    }
});
