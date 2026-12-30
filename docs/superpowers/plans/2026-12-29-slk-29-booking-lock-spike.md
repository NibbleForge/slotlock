# SLK-29 Booking-Lock Spike Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Choose and prove a per-space serialization method for booking writes (ADR-008), with concurrency tests showing two simultaneous requests for the same overlapping slot cannot both succeed.

**Architecture:** Serialize all writes to one space through a dedicated `space_locks` collection (one document per space, acquired via unique insert, released in finally). Inside the lock, run the overlap check and insert in the same transaction. A disabled lock falls back to an unprotected check-then-insert so the concurrency test fails, proving the guard is the cause.

**Tech Stack:** PHP 8.4, Laravel 13, Pest, mongodb/laravel-mongodb ^5.13, MongoDB replica set (rs0), Symfony Process.

**Spec:** User request (booking-lock spike / ADR-008). Source: ONBOARDING Phase 4, project plan §6.1 q6 and §6.2, docs/mongodb-indexes.md. Blocked by SLK-18, SLK-20, SLK-24, SLK-25, SLK-28 (all present in repo).

## Global Constraints

- No production booking models, controllers, or routes. The spike adds only a probe command and a guard class under `app/Support/`.
- The spike proves the locking mechanism, not the full availability policy (buffers, status, expiry). Those are added by later tickets.
- Stored datetimes are BSON UTC dates (SLK-28). Use UTC for every stored timestamp (e.g. `now('UTC')`).
- Run tests with `docker compose exec app php artisan test`.
- Do not touch `.env` or `.env.*`.
- The lock is toggled by env `SLOTLOCK_BOOKING_LOCK` (default true). When false, the guard skips serialization.
- Spike-only: the guard reads `env()` directly. Do not enable config caching during this spike, because `env()` returns null when config is cached.

## Review Focus

- The concurrency test passes because both processes serialize on the DB lock but the test never actually runs them at the same time (false positive). (Task 3)
- The probe leaves bookings in the collection between runs and hides a failed cleanup. (Task 3)
- The disabled-lock path still serializes through some other mechanism (e.g. MongoDB document-level lock on the same collection) and the test does not catch the regression. (Task 4)
- The lock document is never released on exception, so the second process always fails with BookingBusy instead of slot-taken. (Task 2)
- The overlap query uses string comparison on dates instead of BSON date comparison. (Task 2)

---

### Task 1: Record the chosen method in ADR-008

**Files:**
- Create: `docs/adr/ADR-008-booking-lock.md`

**Interfaces:**
- Produces: the decision record that later tickets reference.

- [ ] **Step 1: Write ADR-008**

Create `docs/adr/ADR-008-booking-lock.md`:

```markdown
# ADR-008: Booking-Lock Strategy

## Status
Accepted — spike proof pending CI.

## Context
Check-then-insert inside a transaction is unsafe under concurrent writes. MongoDB transactions do not provide predicate locks across arbitrary intervals. We need a serialization point per space.

## Decision
Serialize all booking writes for one space through a dedicated `space_locks` collection. One document per space (`_id = space_id`). Acquire by `insertOne` (unique `_id`); release by `deleteOne` in `finally`. Inside the lock, run the overlap query and insert in the same transaction. Retry acquisition up to 10 times with 5 ms backoff; on exhaustion return `BookingBusy` (retryable, not "slot taken").

## Rejected alternatives
- Check-then-insert without lock: unsafe, proven by Task 4.
- Unique index on (space_id, start_utc, end_utc): misses overlapping but non-identical intervals.
- Per-document optimistic versioning on a space record: serializes correctly but couples lock lifetime to the space document and complicates retries.

## Consequences
- Throughput is bounded by per-space serialization; acceptable for MVP (one space, low concurrency).
- A crashed process leaves a stale lock; production adds a TTL or heartbeat (tracked separately).
- The spike proves the mechanism only. Buffers, status filtering, and expiry are added by later tickets.
```

- [ ] **Step 2: Verify the file exists**

Run: `test -f docs/adr/ADR-008-booking-lock.md && echo OK`
Expected: `OK`

- [ ] **Step 3: Commit**

```bash
git add docs/adr/ADR-008-booking-lock.md
git commit -m "SLK-29: record booking-lock decision in ADR-008"
```

---

### Task 2: Implement the booking-lock guard

**Files:**
- Create: `app/Support/BookingLockGuard.php`
- Create: `tests/Unit/BookingLockGuardTest.php`

**Interfaces:**
- Consumes: `DB::connection('mongodb')`, `Carbon\Carbon`.
- Produces: `BookingLockGuard::attempt(string $spaceId, Carbon $start, Carbon $end): string` — `'inserted'` when the booking was inserted, `'conflict'` when the slot is taken, `'busy'` when the lock could not be acquired.

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/BookingLockGuardTest.php`:

```php
<?php

use App\Support\BookingLockGuard;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::connection('mongodb')->getCollection('bookings')->deleteMany([]);
    DB::connection('mongodb')->getCollection('space_locks')->deleteMany([]);
});

it('inserts a booking when the slot is free', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));
    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')))->toBe('inserted');
    expect(DB::connection('mongodb')->table('bookings')->count())->toBe(1);
});

it('rejects an overlapping booking', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));
    $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:30:00Z'), Carbon::parse('2026-12-29 11:30:00Z')))->toBe('conflict');
    expect(DB::connection('mongodb')->table('bookings')->count())->toBe(1);
});

it('allows non-overlapping bookings for the same space', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));
    $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 11:00:00Z'), Carbon::parse('2026-12-29 12:00:00Z')))->toBe('inserted');
    expect(DB::connection('mongodb')->table('bookings')->count())->toBe(2);
});

it('reports busy and leaves the stale lock in place when a stale lock exists', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));

    DB::connection('mongodb')->getCollection('space_locks')->insertOne([
        '_id' => 'space-1',
        'acquired_at' => new \MongoDB\BSON\UTCDateTime(),
    ]);

    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')))->toBe('busy');
    expect(DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']))->toBe(1);
});

it('releases the lock after a stale lock is cleared', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));

    DB::connection('mongodb')->getCollection('space_locks')->insertOne([
        '_id' => 'space-1',
        'acquired_at' => new \MongoDB\BSON\UTCDateTime(),
    ]);
    DB::connection('mongodb')->getCollection('space_locks')->deleteOne(['_id' => 'space-1']);

    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')))->toBe('inserted');
    expect(DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']))->toBe(0);
});

it('releases the lock when the transaction throws', function () {
    $guard = new class (DB::connection('mongodb')) extends \App\Support\BookingLockGuard {
        protected function transactionHook(): void
        {
            throw new \RuntimeException('boom');
        }
    };

    try {
        $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
    } catch (\RuntimeException $e) {
        // expected
    }

    expect(DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']))->toBe(0);
    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')))->toBe('inserted');
});
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `docker compose exec app php artisan test --filter=BookingLockGuard`
Expected: FAIL with class not found.

- [ ] **Step 3: Implement the guard**

Create `app/Support/BookingLockGuard.php`:

```php
<?php

namespace App\Support;

use Carbon\Carbon;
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
                    'acquired_at' => new \MongoDB\BSON\UTCDateTime(),
                ]);
                return true;
            } catch (\MongoDB\Driver\Exception\BulkWriteException $e) {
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
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `docker compose exec app php artisan test --filter=BookingLockGuard`
Expected: PASS (6 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Support/BookingLockGuard.php tests/Unit/BookingLockGuardTest.php
git commit -m "SLK-29: implement per-space booking-lock guard"
```

---

### Task 3: Add the concurrency probe command

**Files:**
- Create: `app/Console/Commands/BookingLockProbe.php`

**Interfaces:**
- Consumes: `BookingLockGuard`, `DB::connection('mongodb')`.
- Produces: artisan command `slotlock:probe-booking {--space-id=} {--start=} {--end=}` that exits 0 on success (`inserted`), 1 on slot-taken (`conflict`), 2 on error or lock busy (`busy` or invalid input).

- [ ] **Step 1: Create the command**

Create `app/Console/Commands/BookingLockProbe.php`:

```php
<?php

namespace App\Console\Commands;

use App\Support\BookingLockGuard;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BookingLockProbe extends Command
{
    protected $signature = 'slotlock:probe-booking {--space-id=space-1} {--start=} {--end=}';
    protected $description = 'Attempt one guarded booking write (spike probe).';

    public function handle(): int
    {
        $spaceId = (string) $this->option('space-id');
        $startRaw = (string) $this->option('start');
        $endRaw = (string) $this->option('end');

        if ($startRaw === '' || $endRaw === '') {
            $this->error('Both --start and --end are required.');
            return self::INVALID;
        }

        try {
            $start = Carbon::parse($startRaw);
            $end = Carbon::parse($endRaw);
        } catch (\Throwable $e) {
            $this->error('Invalid --start or --end value.');
            return self::INVALID;
        }

        if ($end->lte($start)) {
            $this->error('--end must be after --start.');
            return self::INVALID;
        }

        $guard = new BookingLockGuard(DB::connection('mongodb'));
        $result = $guard->attempt($spaceId, $start, $end);

        return match ($result) {
            'inserted' => self::SUCCESS,
            'conflict' => 1,
            'busy' => 2,
            default => self::FAILURE,
        };
    }
}
```

- [ ] **Step 2: Register and verify**

Laravel auto-discovers commands in `app/Console/Commands` (Laravel 11+). Confirm by listing: `docker compose exec app php artisan list | grep slotlock`.

Clean up test data before and after manual smoke:

```bash
docker compose exec app php artisan tinker --execute="DB::connection('mongodb')->getCollection('bookings')->deleteMany([]); DB::connection('mongodb')->getCollection('space_locks')->deleteMany([]);"
docker compose exec app php artisan slotlock:probe-booking --space-id=space-1 --start="2026-12-29 10:00:00Z" --end="2026-12-29 11:00:00Z"; echo "exit=$?"
```

Expected: `exit=0`. Run the same command again; second should print `exit=1`. Clean up again afterward.

- [ ] **Step 3: Commit**

```bash
git add app/Console/Commands/BookingLockProbe.php
git commit -m "SLK-29: add booking-lock probe command"
```

---

### Task 4: Concurrency proof test

**Files:**
- Create: `tests/Feature/BookingLockConcurrencyTest.php`

**Interfaces:**
- Consumes: `Symfony\Component\Process\Process`, the probe command, env `SLOTLOCK_BOOKING_LOCK`, env `SLOTLOCK_PROBE_HOLD_MS`.
- Produces: Pest coverage proving exactly one success under concurrency, and failure when the lock is disabled.

- [ ] **Step 1: Write the happy-path test**

Create `tests/Feature/BookingLockConcurrencyTest.php`:

```php
<?php

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $connection = DB::connection('mongodb');
    $connection->getCollection('bookings')->deleteMany([]);
    $connection->getCollection('space_locks')->deleteMany([]);
});

function inheritedEnv(array $overrides = []): array
{
    $base = getenv();
    if (! is_array($base)) {
        $base = [];
    }

    return array_merge($base, $overrides);
}

it('allows exactly one of two concurrent bookings for the same slot', function () {
    // Both processes try the same slot. One process holds the lock for 1000 ms
    // inside the transaction. The other process cannot complete its insert while
    // the lock is held and must end as busy or conflict.
    $command = [PHP_BINARY, 'artisan', 'slotlock:probe-booking', '--space-id=space-1', '--start=2026-12-29 10:00:00Z', '--end=2026-12-29 11:00:00Z'];

    $p1 = new Process($command, base_path(), inheritedEnv([
        'APP_ENV' => 'testing',
        'SLOTLOCK_BOOKING_LOCK' => 'true',
        'SLOTLOCK_PROBE_HOLD_MS' => '1000',
    ]));
    $p2 = new Process($command, base_path(), inheritedEnv([
        'APP_ENV' => 'testing',
        'SLOTLOCK_BOOKING_LOCK' => 'true',
        'SLOTLOCK_PROBE_HOLD_MS' => '1000',
    ]));

    $p1->start();
    usleep(100000); // reduce start-order race; assertion below is still order-independent
    $p2->start();
    $p1->wait();
    $p2->wait();

    $codes = [$p1->getExitCode(), $p2->getExitCode()];
    sort($codes);

    expect($codes)->toBe([0, 2]); // one inserted, one busy while lock is held
    expect(DB::connection('mongodb')->table('bookings')->count())->toBe(1);
});

it('inserts twice when the lock is disabled (race proof)', function () {
    // With the lock disabled, both processes pass the overlap check before
    // either inserts, so both insert. The hold makes that overlap deterministic.
    $command = [PHP_BINARY, 'artisan', 'slotlock:probe-booking', '--space-id=space-1', '--start=2026-12-29 10:00:00Z', '--end=2026-12-29 11:00:00Z'];

    $p1 = new Process($command, base_path(), inheritedEnv([
        'APP_ENV' => 'testing',
        'SLOTLOCK_BOOKING_LOCK' => 'false',
        'SLOTLOCK_PROBE_HOLD_MS' => '1000',
    ]));
    $p2 = new Process($command, base_path(), inheritedEnv([
        'APP_ENV' => 'testing',
        'SLOTLOCK_BOOKING_LOCK' => 'false',
        'SLOTLOCK_PROBE_HOLD_MS' => '1000',
    ]));

    $p1->start();
    usleep(100000); // reduce scheduling flake; both still hold before insert
    $p2->start();
    $p1->wait();
    $p2->wait();

    expect($p1->getExitCode())->toBe(0);
    expect($p2->getExitCode())->toBe(0);
    expect(DB::connection('mongodb')->table('bookings')->count())->toBe(2);
});
```

- [ ] **Step 2: Run the test**

Run: `docker compose exec app php artisan test --filter=BookingLockConcurrency`
Expected: PASS (2 tests). If the happy-path test is flaky, increase the hold time or the startup delay; do not remove assertions or widen expected codes.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/BookingLockConcurrencyTest.php
git commit -m "SLK-29: add concurrency proof test for booking lock"
```

---

### Task 5: Update the indexes doc

**Files:**
- Modify: `docs/mongodb-indexes.md`

**Interfaces:**
- Consumes: ADR-008.
- Produces: note that `space_locks` is a new collection requiring no additional index beyond `_id`.

- [ ] **Step 1: Add a note**

Append to `docs/mongodb-indexes.md`:

```markdown
## Booking-lock spike (ADR-008)

The spike adds a `space_locks` collection (one document per space, `_id = space_id`). No additional index is required beyond the default `_id_`. The `bookings_space_interval` index remains provisional; ADR-008 will finalize effective-window representation.
```

- [ ] **Step 2: Verify**

Run: `grep -n "space_locks" docs/mongodb-indexes.md`
Expected: one match.

- [ ] **Step 3: Commit**

```bash
git add docs/mongodb-indexes.md
git commit -m "SLK-29: document space_locks collection in indexes doc"
```

---

## Self-Review

**1. Spec coverage:** Happy path (Task 4, test 1) with deterministic lock contention. Failure when disabled (Task 4, test 2) shows a real double insert. ADR-008 records the method (Task 1). Concurrency tests run in CI via Pest (Task 4). Lock release on exception (Task 2, test 6). No booking write code in production (Global Constraints + Task 2 scope note).

**2. Step scan:** Each step is one action with a check. Test steps contain full code with exact values. Verification steps give command and expected output.

**3. Type consistency:** `BookingLockGuard::attempt(string, Carbon, Carbon): string` used consistently. Command exit codes `0/1/2` mapped to `inserted/conflict/busy`. Collection names `bookings` and `space_locks` used consistently. Env names `SLOTLOCK_BOOKING_LOCK` and `SLOTLOCK_PROBE_HOLD_MS` used consistently.

**4. Review Focus:** False-positive concurrency (Task 4 uses a real hold to force overlap). Cleanup leak (Task 3 Step 2 cleans up; tests use beforeEach). Disabled path (Task 4 test 2 proves double insert). Lock release (Task 2 test 6 plus finally block). Date comparison (Task 2 uses Carbon/BSON dates in where clauses and stores UTC).

**5. Proportion:** One guard class, one command, one test file, one ADR, one doc note. No production booking code.
