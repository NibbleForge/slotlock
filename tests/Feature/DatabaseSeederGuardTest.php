<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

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
