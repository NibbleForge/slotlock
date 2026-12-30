<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Exception\InvalidOptionException;

it('refuses seeding against a remote MongoDB host', function (): void {
    DB::setDefaultConnection('mongodb');

    config([
        'database.connections.mongodb.dsn' => 'mongodb://demo-user:demo-pass@remote.example.test',
    ]);

    $connectionsBefore = DB::getConnections();

    expect(fn () => Artisan::call('db:seed', ['--no-interaction' => true]))
        ->toThrow(RuntimeException::class, 'MongoDB host is not allowlisted.');

    expect(DB::getConnections())->toBe($connectionsBefore);
});

it('refuses seeding against a non-MongoDB connection', function (): void {
    DB::setDefaultConnection('mongodb');

    config([
        'database.connections.sqlite.database' => ':memory:',
        'database.connections.sqlite.url' => null,
    ]);

    $connectionsBefore = DB::getConnections();

    expect(fn () => Artisan::call('db:seed', [
        '--database' => 'sqlite',
        '--no-interaction' => true,
    ]))->toThrow(RuntimeException::class, 'A MongoDB connection is required.');

    expect(DB::getConnections())->toBe($connectionsBefore);
});

it('refuses seeding in production even with the Laravel force flag', function (): void {
    app()->instance('env', 'production');

    DB::setDefaultConnection('mongodb');

    config([
        'database.connections.mongodb.dsn' => 'mongodb://mongo:27017/slotlock',
    ]);

    $connectionsBefore = DB::getConnections();

    expect(fn () => Artisan::call('db:seed', [
        '--force' => true,
        '--no-interaction' => true,
    ]))->toThrow(RuntimeException::class, 'Unsafe application environment.');

    expect(DB::getConnections())->toBe($connectionsBefore);
});

it('refuses a mismatched fixture database before connecting', function (string $command): void {
    config([
        'database.connections.mongodb.dsn' => 'mongodb://localhost:1/slotlock',
        'database.connections.mongodb.database' => 'slotlock',
    ]);

    expect(fn () => Artisan::call($command))
        ->toThrow(RuntimeException::class, 'Fixture operations require the slotlock_test database.');
})->with(['db:seed', 'slotlock:reset-fixtures', 'slotlock:indexes']);

it('guards fixture reset against unsafe targets without reporting URI credentials', function (
    string $environment,
    string $dsn,
    string $message
): void {
    app()->instance('env', $environment);
    config(['database.connections.mongodb.dsn' => $dsn]);

    expect(fn () => Artisan::call('slotlock:reset-fixtures'))
        ->toThrow(new RuntimeException($message));
})->with([
    'staging' => ['staging', 'mongodb://mongo:27017/slotlock', 'Unsafe application environment.'],
    'remote host' => ['testing', 'mongodb://fixture-user:fixture-pass@remote.example.test/slotlock', 'MongoDB host is not allowlisted.'],
    'mixed hosts' => ['testing', 'mongodb://mongo,remote.example.test/slotlock', 'MongoDB host is not allowlisted.'],
    'SRV' => ['testing', 'mongodb+srv://remote.example.test/slotlock', 'MongoDB URI must use mongodb://.'],
    'invalid port' => ['testing', 'mongodb://mongo:65536/slotlock', 'MongoDB URI is missing or malformed.'],
]);

it('refuses a reset force option before starting any fixture work', function (): void {
    expect(fn () => Artisan::call('slotlock:reset-fixtures', ['--force' => true]))
        ->toThrow(InvalidOptionException::class, '--force');
});
