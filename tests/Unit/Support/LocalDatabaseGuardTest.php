<?php

use App\Support\LocalDatabaseGuard;
use RuntimeException;
use Tests\TestCase;

it('allows safe local MongoDB configurations', function (
    string $environment,
    string $uri
): void {
    $guard = new LocalDatabaseGuard;

    $guard->assertAllowed($environment, 'mongodb', $uri);
})->with([
    'Docker host' => ['local', 'mongodb://mongo:27017'],
    'loopback address' => ['local', 'mongodb://127.0.0.1:27018'],
    'localhost' => ['testing', 'mongodb://localhost:27017'],
    'multiple local hosts' => ['local', 'mongodb://mongo,localhost'],
    'replica set' => ['local', 'mongodb://mongo:27017/slotlock?replicaSet=rs0'],
    'authenticated connection' => ['local', 'mongodb://demo-user:demo-pass@mongo:27017'],
    'encoded credentials' => [
        'local',
        'mongodb://demo-user:demo-pass%40word@mongo:27017',
    ],
    'multiple hosts with separate ports' => [
        'local',
        'mongodb://mongo:27017,localhost:27018',
    ],
])->throwsNoExceptions();

it('refuses unsafe database configurations', function (
    string $environment,
    mixed $driver,
    mixed $uri,
    string $message
): void {
    $guard = new LocalDatabaseGuard;

    expect(fn () => $guard->assertAllowed($environment, $driver, $uri))
        ->toThrow(RuntimeException::class, $message);
})->with([
    'production environment' => [
        'production',
        'mongodb',
        'mongodb://mongo',
        'Unsafe application environment.',
    ],
    'staging environment' => [
        'staging',
        'mongodb',
        'mongodb://mongo',
        'Unsafe application environment.',
    ],
    'non-MongoDB connection' => [
        'local',
        'mysql',
        null,
        'A MongoDB connection is required.',
    ],
    'SRV connection' => [
        'local',
        'mongodb',
        'mongodb+srv://cluster.example.test',
        'MongoDB URI must use mongodb://.',
    ],
    'remote host' => [
        'local',
        'mongodb',
        'mongodb://remote.example.test',
        'MongoDB host is not allowlisted.',
    ],
    'mixed hosts' => [
        'local',
        'mongodb',
        'mongodb://mongo,remote.example.test',
        'MongoDB host is not allowlisted.',
    ],
    'misleading hostname' => [
        'local',
        'mongodb',
        'mongodb://mongo.example.test',
        'MongoDB host is not allowlisted.',
    ],
    'missing URI' => [
        'local',
        'mongodb',
        null,
        'MongoDB URI is missing or malformed.',
    ],
    'empty host' => [
        'local',
        'mongodb',
        'mongodb://',
        'MongoDB URI is missing or malformed.',
    ],
    'invalid port' => [
        'local',
        'mongodb',
        'mongodb://mongo:65536',
        'MongoDB URI is missing or malformed.',
    ],
    'SRV scheme with local hostname' => [
        'local',
        'mongodb',
        'mongodb+srv://mongo',
        'MongoDB URI must use mongodb://.',
    ],
    'remote host before local host' => [
        'local',
        'mongodb',
        'mongodb://remote.example.test,mongo',
        'MongoDB host is not allowlisted.',
    ],
    'allowed hostname used as username' => [
        'local',
        'mongodb',
        'mongodb://mongo:demo-pass@remote.example.test',
        'MongoDB host is not allowlisted.',
    ],
    'allowed hostname inside query options' => [
        'local',
        'mongodb',
        'mongodb://remote.example.test/?appName=mongo',
        'MongoDB host is not allowlisted.',
    ],
    'empty host in host list' => [
        'local',
        'mongodb',
        'mongodb://mongo,,localhost',
        'MongoDB URI is missing or malformed.',
    ],
    'zero port number' => [
        'local',
        'mongodb',
        'mongodb://mongo:0',
        'MongoDB URI is missing or malformed.',
    ],
    'invalid percent encoding' => [
        'local',
        'mongodb',
        'mongodb://demo-user:demo%ZZ@mongo',
        'MongoDB URI is missing or malformed.',
    ],
    'non-string URI' => [
        'local',
        'mongodb',
        [],
        'MongoDB URI is missing or malformed.',
    ],
    'incompatible connection options' => [
        'local',
        'mongodb',
        'mongodb://mongo,localhost/?directConnection=true',
        'MongoDB URI is missing or malformed.',
    ],
]);

it('does not expose connection credentials when refusing a URI', function (): void {
    $guard = new LocalDatabaseGuard;
    $uri = 'mongodb://demo-user:demo-pass@remote.example.test';

    try {
        $guard->assertAllowed('local', 'mongodb', $uri);
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())
            ->toBe('MongoDB host is not allowlisted.');

        return;
    }

    /** @var TestCase $this */
    $this->fail('Expected the unsafe URI to be refused.');
});

it('accepts required environment variables when all are present', function (): void {
    $guard = new LocalDatabaseGuard;

    $guard->assertRequiredEnvironment();
})->throwsNoExceptions();

it('throws when a required environment variable is missing', function (): void {
    $originalEnv = $_ENV['DB_CONNECTION'] ?? null;
    $originalGetenv = getenv('DB_CONNECTION');
    unset($_ENV['DB_CONNECTION']);
    putenv('DB_CONNECTION');

    $guard = new LocalDatabaseGuard;

    try {
        expect(fn () => $guard->assertRequiredEnvironment())
            ->toThrow(RuntimeException::class, 'Missing required variable: DB_CONNECTION');
    } finally {
        if ($originalEnv !== null) {
            $_ENV['DB_CONNECTION'] = $originalEnv;
        }
        if ($originalGetenv !== false) {
            putenv("DB_CONNECTION=$originalGetenv");
        }
    }
});
