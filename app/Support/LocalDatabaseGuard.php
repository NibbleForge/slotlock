<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use MongoDB\Driver\Exception\Exception as MongoDriverException;
use MongoDB\Driver\Manager;
use RuntimeException;
use SensitiveParameter;

class LocalDatabaseGuard
{
    private const ALLOWED_ENVIRONMENTS = ['local', 'testing'];

    private const ALLOWED_HOSTS = ['mongo', '127.0.0.1', 'localhost'];

    private const MALFORMED_URI = 'MongoDB URI is missing or malformed.';

    public function assertAllowed(
        string $environment,
        mixed $driver,
        #[SensitiveParameter] mixed $uri
    ): void {
        if (! in_array($environment, self::ALLOWED_ENVIRONMENTS, true)) {
            throw new RuntimeException('Unsafe application environment.');
        }

        if ($driver !== 'mongodb') {
            throw new RuntimeException('A MongoDB connection is required.');
        }

        if (! is_string($uri) || $uri === '') {
            throw new RuntimeException(self::MALFORMED_URI);
        }

        if (! str_starts_with($uri, 'mongodb://')) {
            throw new RuntimeException('MongoDB URI must use mongodb://.');
        }

        if (
            preg_match('/[\x00-\x20\x7F]/', $uri)
            || str_contains($uri, '#')
            || preg_match('/%(?![A-Fa-f0-9]{2})/', $uri)
        ) {
            throw new RuntimeException(self::MALFORMED_URI);
        }

        $authority = explode('/', substr($uri, strlen('mongodb://')), 2)[0];

        if ($authority === '' || str_contains($authority, '?')) {
            throw new RuntimeException(self::MALFORMED_URI);
        }

        $authorityParts = explode('@', $authority);

        if (count($authorityParts) > 2 || in_array('', $authorityParts, true)) {
            throw new RuntimeException(self::MALFORMED_URI);
        }

        $hostList = end($authorityParts);

        foreach (explode(',', $hostList) as $host) {
            if (! preg_match(
                '/\A([A-Za-z0-9.-]+|\[[A-Fa-f0-9:.]+\])(?::([0-9]+))?\z/',
                $host,
                $matches
            )) {
                throw new RuntimeException(self::MALFORMED_URI);
            }

            $hostname = strtolower($matches[1]);
            $port = $matches[2] ?? null;

            if ($port !== null && ((int) $port < 1 || (int) $port > 65535)) {
                throw new RuntimeException(self::MALFORMED_URI);
            }

            if (! in_array($hostname, self::ALLOWED_HOSTS, true)) {
                throw new RuntimeException('MongoDB host is not allowlisted.');
            }
        }

        try {
            new Manager($uri, [], ['disableClientPersistence' => true]);
        } catch (MongoDriverException) {
            throw new RuntimeException(self::MALFORMED_URI);
        }
    }

    public function assertRequiredEnvironment(): void
    {
        foreach (['DB_CONNECTION', 'MONGODB_URI', 'MONGODB_DATABASE', 'REDIS_HOST', 'CACHE_STORE', 'QUEUE_CONNECTION', 'SESSION_DRIVER'] as $var) {
            if (empty($_ENV[$var] ?? getenv($var))) {
                fwrite(STDERR, "Missing required variable: {$var}\n");
                exit(1);
            }
        }
    }

    public function assertDefaultConnectionAllowed(): void
    {
        $connection = DB::getDefaultConnection();

        $this->assertAllowed(
            app()->environment(),
            config("database.connections.{$connection}.driver"),
            config("database.connections.{$connection}.dsn")
        );
    }
}
