<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Laravel\Connection;

beforeEach(function () {
    /** @var Connection $connection */
    $connection = DB::connection('mongodb');
    $connection->getCollection('txn_probe')->deleteMany([]);
});

it('commits a transaction that writes two documents', function () {
    /** @var Connection $connection */
    $connection = DB::connection('mongodb');

    $connection->transaction(function () use ($connection) {
        $connection->table('txn_probe')->insert(['_id' => 'a', 'value' => 1]);
        $connection->table('txn_probe')->insert(['_id' => 'b', 'value' => 2]);
    });

    expect($connection->table('txn_probe')->count())->toBe(2);
    expect($connection->table('txn_probe')->where('_id', 'a')->value('value'))->toBe(1);
    expect($connection->table('txn_probe')->where('_id', 'b')->value('value'))->toBe(2);
});

it('rolls back a transaction when an exception is thrown', function () {
    /** @var Connection $connection */
    $connection = DB::connection('mongodb');

    try {
        $connection->transaction(function () use ($connection) {
            $connection->table('txn_probe')->insert(['_id' => 'a', 'value' => 1]);
            $connection->table('txn_probe')->insert(['_id' => 'b', 'value' => 2]);

            throw new RuntimeException('force rollback');
        });
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('force rollback');
    }

    expect($connection->table('txn_probe')->count())->toBe(0);
});

it('stores a non-utc datetime as the same instant in utc', function () {
    /** @var Connection $connection */
    $connection = DB::connection('mongodb');
    $manila = Carbon::parse('2026-12-28 12:00:00', 'Asia/Manila');

    $connection->table('txn_probe')->insert([
        '_id' => 'utc-proof',
        'scheduled_at' => $manila,
    ]);

    $raw = $connection->getCollection('txn_probe')->findOne(['_id' => 'utc-proof']);

    expect($raw['scheduled_at'])->toBeInstanceOf(UTCDateTime::class);

    $stored = Carbon::instance($raw['scheduled_at']->toDateTime());

    expect($stored->equalTo($manila))->toBeTrue();
    expect($stored->utcOffset())->toBe(0);
    expect($stored->format(DATE_ATOM))->toBe('2026-12-28T04:00:00+00:00');
});
