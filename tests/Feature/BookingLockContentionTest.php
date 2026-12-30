<?php

use Illuminate\Support\Facades\DB;
use MongoDB\Laravel\Connection;
use Symfony\Component\Process\Process;

beforeEach(function () {
    /** @var Connection $connection */
    $connection = DB::connection('mongodb');
    $connection->getCollection('bookings')->deleteMany([]);
    $connection->getCollection('space_locks')->deleteMany([]);
});

it('allows only one booking when two probe processes race', function () {
    /** @var Connection $connection */
    $connection = DB::connection('mongodb');

    $mongoConfig = $connection->getConfig();
    $env = array_merge(
        array_filter($_SERVER, static fn ($v) => is_string($v)),
        array_filter($_ENV, static fn ($v) => is_string($v)),
        [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mongodb',
            'MONGODB_URI' => (string) ($mongoConfig['dsn'] ?? 'mongodb://mongo:27017/slotlock?replicaSet=rs0'),
            'MONGODB_DATABASE' => (string) ($mongoConfig['database'] ?? $connection->getDatabaseName()),
            'SLOTLOCK_BOOKING_LOCK' => 'true',
            'SLOTLOCK_PROBE_HOLD_MS' => '200',
            'SLOTLOCK_LOCK_TTL_SECONDS' => '30',
        ]
    );

    $command = fn () => new Process(
        [
            PHP_BINARY,
            'artisan',
            'slotlock:probe-booking',
            '--space-id=space-race',
            '--start=2026-12-29 10:00:00Z',
            '--end=2026-12-29 11:00:00Z',
        ],
        base_path(),
        $env,
        null,
        30
    );

    $first = $command();
    $second = $command();

    $first->start();
    $second->start();
    $first->wait();
    $second->wait();

    $results = [$first->getOutput(), $second->getOutput()];
    $inserted = count(array_filter($results, static fn (string $out) => str_contains($out, 'Result: inserted')));
    $notInserted = count(array_filter($results, static fn (string $out) => str_contains($out, 'Result: busy') || str_contains($out, 'Result: conflict')));

    expect($inserted)->toBe(1);
    expect($notInserted)->toBe(1);
    expect($connection->table('bookings')->where('space_id', 'space-race')->count())->toBe(1);
});
