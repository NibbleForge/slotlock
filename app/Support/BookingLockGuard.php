<?php

namespace App\Support;

use Carbon\Carbon;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Laravel\Connection;

class BookingLockGuard
{
    private const MAX_RETRIES = 10;

    private const RETRY_DELAY_MS = 5;

    public function __construct(private readonly Connection $connection) {}

    public function attempt(string $spaceId, Carbon $start, Carbon $end): string
    {
        if (! filter_var(env('SLOTLOCK_BOOKING_LOCK', true), FILTER_VALIDATE_BOOLEAN)) {
            return $this->checkAndInsert($spaceId, $start, $end);
        }

        $locked = $this->acquireLock($spaceId);
        if (! $locked) {
            return 'busy';
        }

        try {
            return $this->checkAndInsert($spaceId, $start, $end);
        } finally {
            $this->releaseLock($spaceId);
        }
    }

    private function checkAndInsert(string $spaceId, Carbon $start, Carbon $end): string
    {
        return $this->connection->transaction(function () use ($spaceId, $start, $end) {
            $overlap = $this->connection->table('bookings')
                ->where('space_id', $spaceId)
                ->where('start_utc', '<', $end)
                ->where('end_utc', '>', $start)
                ->exists();

            $this->transactionHook();

            if ($overlap) {
                return 'conflict';
            }

            $this->maybeHold();

            $this->connection->table('bookings')->insert([
                'space_id' => $spaceId,
                'start_utc' => $start,
                'end_utc' => $end,
                'created_at' => now('UTC'),
            ]);

            return 'inserted';
        });
    }

    protected function transactionHook(): void
    {
        // Test seam. No-op in production. Tests may override to throw.
    }

    private function maybeHold(): void
    {
        $holdMs = (int) env('SLOTLOCK_PROBE_HOLD_MS', 0);
        if ($holdMs > 0) {
            usleep($holdMs * 1000);
        }
    }

    private function acquireLock(string $spaceId): bool
    {
        for ($i = 0; $i < self::MAX_RETRIES; $i++) {
            try {
                $this->connection->getCollection('space_locks')->insertOne([
                    '_id' => $spaceId,
                    'acquired_at' => new UTCDateTime,
                ]);

                return true;
            } catch (BulkWriteException $e) {
                $writeErrors = $e->getWriteResult() ? $e->getWriteResult()->getWriteErrors() : [];
                $isDuplicate = false;
                foreach ($writeErrors as $writeError) {
                    if ($writeError->getCode() === 11000) {
                        $isDuplicate = true;
                        break;
                    }
                }
                if (! $isDuplicate) {
                    throw $e;
                }
                if ($i < self::MAX_RETRIES - 1) {
                    usleep(self::RETRY_DELAY_MS * 1000);
                }
            }
        }

        return false;
    }

    private function releaseLock(string $spaceId): void
    {
        $this->connection->getCollection('space_locks')->deleteOne(['_id' => $spaceId]);
    }
}
