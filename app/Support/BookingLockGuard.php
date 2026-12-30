<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Laravel\Connection;

class BookingLockGuard
{
    public const RESULT_BUSY = 'busy';

    public const RESULT_CONFLICT = 'conflict';

    public const RESULT_INSERTED = 'inserted';

    private const MAX_RETRIES = 10;

    private const RETRY_DELAY_MS = 5;

    public function __construct(private readonly Connection $connection) {}

    public function attempt(string $spaceId, Carbon $start, Carbon $end): string
    {
        if ($spaceId === '' || $start >= $end) {
            throw new InvalidArgumentException('Invalid booking window.');
        }

        if (! filter_var(config('slotlock.booking_lock', true), FILTER_VALIDATE_BOOLEAN)) {
            return $this->checkAndInsert($spaceId, $start, $end);
        }

        $token = $this->acquireLock($spaceId);
        if ($token === null) {
            return self::RESULT_BUSY;
        }

        try {
            return $this->checkAndInsert($spaceId, $start, $end);
        } finally {
            $this->releaseLock($spaceId, $token);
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
                return self::RESULT_CONFLICT;
            }

            $this->maybeHold();

            $this->connection->table('bookings')->insert([
                'space_id' => $spaceId,
                'reference_code' => 'SLK26-'.Str::upper(Str::random(12)),
                'start_utc' => $start,
                'end_utc' => $end,
                'created_at' => now('UTC'),
            ]);

            return self::RESULT_INSERTED;
        });
    }

    protected function transactionHook(): void
    {
        // Test seam. No-op in production. Tests may override to throw.
    }

    private function maybeHold(): void
    {
        $holdMs = (int) config('slotlock.probe_hold_ms', 0);
        if ($holdMs > 0 && app()->environment('local', 'testing')) {
            usleep($holdMs * 1000);
        }
    }

    private function acquireLock(string $spaceId): ?string
    {
        for ($i = 0; $i < self::MAX_RETRIES; $i++) {
            $token = (string) Str::uuid();
            try {
                $this->connection->getCollection('space_locks')->insertOne([
                    '_id' => $spaceId,
                    'owner' => $token,
                    'acquired_at' => new UTCDateTime,
                ]);

                return $token;
            } catch (BulkWriteException $e) {
                $writeErrors = $e->getWriteResult()->getWriteErrors();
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
                if ($this->clearStaleLock($spaceId)) {
                    continue;
                }
                if ($i < self::MAX_RETRIES - 1) {
                    usleep(self::RETRY_DELAY_MS * 1000);
                }
            }
        }

        return null;
    }

    private function clearStaleLock(string $spaceId): bool
    {
        $ttlSeconds = (int) config('slotlock.lock_ttl_seconds', 30);
        if ($ttlSeconds <= 0) {
            return false;
        }

        $cutoff = new UTCDateTime((int) ((microtime(true) - $ttlSeconds) * 1000));
        $result = $this->connection->getCollection('space_locks')->deleteOne([
            '_id' => $spaceId,
            'acquired_at' => ['$lte' => $cutoff],
        ]);

        return $result->getDeletedCount() > 0;
    }

    private function releaseLock(string $spaceId, string $token): void
    {
        $this->connection->getCollection('space_locks')->deleteOne([
            '_id' => $spaceId,
            'owner' => $token,
        ]);
    }
}
