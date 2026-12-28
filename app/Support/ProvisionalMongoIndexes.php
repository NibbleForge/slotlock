<?php

namespace App\Support;

use MongoDB\Database;
use MongoDB\Driver\Exception\Exception as MongoDriverException;
use RuntimeException;

class ProvisionalMongoIndexes
{
    public const VERSION = 'v1';

    private const BASELINE_V1 = [
        'users' => [
            ['name' => 'users_email_unique', 'key' => ['email' => 1], 'unique' => true],
        ],
        'spaces' => [
            ['name' => 'spaces_slug_unique', 'key' => ['slug' => 1], 'unique' => true],
            ['name' => 'spaces_operator_id', 'key' => ['operator_id' => 1]],
        ],
        'bookings' => [
            ['name' => 'bookings_space_interval', 'key' => ['space_id' => 1, 'start_utc' => 1, 'end_utc' => 1]],
            ['name' => 'bookings_reference_code_unique', 'key' => ['reference_code' => 1], 'unique' => true],
            ['name' => 'bookings_status', 'key' => ['status' => 1]],
            ['name' => 'bookings_customer_id', 'key' => ['customer_id' => 1]],
            ['name' => 'bookings_status_expires_at', 'key' => ['status' => 1, 'expires_at' => 1]],
        ],
        'blocked_periods' => [
            ['name' => 'blocked_periods_space_interval', 'key' => ['space_id' => 1, 'start_utc' => 1, 'end_utc' => 1]],
        ],
    ];

    public function apply(Database $database): void
    {
        foreach (self::BASELINE_V1 as $name => $indexes) {
            try {
                $collection = $database->selectCollection($name);
                $collection->createIndexes($indexes);
                $actual = [];
                foreach ($collection->listIndexes() as $index) {
                    $actual[$index->getName()] = $index;
                }

                foreach ($indexes as $expected) {
                    $index = $actual[$expected['name']] ?? null;
                    if ($index === null
                        || $index->getKey() !== $expected['key']
                        || $index->isUnique() !== ($expected['unique'] ?? false)
                        || $index->isSparse()
                        || isset($index['partialFilterExpression'])
                        || isset($index['expireAfterSeconds'])
                        || ($index['hidden'] ?? false)
                    ) {
                        throw new RuntimeException("Conflicting provisional index on {$name}.");
                    }
                }
            } catch (MongoDriverException $exception) {
                throw new RuntimeException(match ($exception->getCode()) {
                    85, 86 => "Conflicting provisional index on {$name}.",
                    11000 => "Existing data violates a provisional unique index on {$name}.",
                    default => "Unable to apply provisional indexes on {$name}.",
                });
            }
        }
    }
}
