<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Exception\Exception as MongoDriverException;
use RuntimeException;

class LocalMongoDatabase
{
    public function __construct(private readonly LocalDatabaseGuard $guard) {}

    public function connect(): Database
    {
        $this->guard->assertDefaultConnectionAllowed();

        $connection = DB::getDefaultConnection();
        $dsn = config("database.connections.{$connection}.dsn");
        $databaseName = app()->environment('testing') ? 'slotlock_test' : 'slotlock';

        if (config("database.connections.{$connection}.database") !== $databaseName) {
            throw new RuntimeException("Fixture operations require the {$databaseName} database.");
        }

        assert(is_string($dsn));

        try {
            $client = new Client($dsn, [
                'directConnection' => true,
                'readPreference' => 'primary',
                'serverSelectionTimeoutMS' => 3000,
                'w' => 'majority',
            ], ['disableClientPersistence' => true]);

            return $client->selectDatabase($databaseName);
        } catch (MongoDriverException) {
            throw new RuntimeException('Fixture operations require a valid single-endpoint MongoDB connection.');
        }
    }
}
