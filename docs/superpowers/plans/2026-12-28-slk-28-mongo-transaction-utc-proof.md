# SLK-28 MongoDB Transaction and UTC Proof Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Prove that multi-document MongoDB transactions and UTC BSON date storage work through the Laravel MongoDB driver from the app container.

**Architecture:** Add one Pest feature test that uses `DB::connection('mongodb')` against the throwaway `txn_probe` collection in `slotlock_test`. Add a short manual-check section to `docs/local-setup.md`. No production code, no booking code.

**Tech Stack:** PHP 8.4, Laravel 13, Pest, `mongodb/laravel-mongodb` ^5.13, MongoDB replica set (`rs0`), Docker Compose.

**Spec:** SLK-28 ticket (user request). Source: ONBOARDING Phase 2 ("a transaction runs"). Blocked by SLK-18. Blocks SLK-26.

## Global Constraints

- No booking models, controllers, or write code.
- Use the throwaway collection `txn_probe` in the test database `slotlock_test` only.
- Stored datetimes are BSON UTC dates. A non-UTC input (example: `Asia/Manila`) must round-trip as the same instant and be stored as UTC.
- Application timezone stays `UTC` (`config/app.php`).
- Run tests with `docker compose exec app php artisan test`; SLK-30 runs them in CI.
- Do not touch `.env` or `.env.*` (except `.env.example`, not needed here).

## Review Focus

- Transaction test passes on a standalone MongoDB (no replica set) by accident — it must fail with a clear transactions-not-supported error when no replica set exists. (Task 1)
- Cleanup leaks `txn_probe` documents between tests and hides a rollback failure. (Task 1)
- UTC test checks only the string value, not the instant and UTC offset, so a wrong-offset "same local time" passes. (Task 1)
- The manual check uses host-only hostnames/ports that do not work from the documented container command. (Task 2)
- The test uses a non-MongoDB connection path, so it does not prove the Laravel MongoDB driver transaction behavior. (Task 1)

---

### Task 1: Transaction and UTC proof test

**Files:**
- Create: `tests/Feature/MongoTransactionTest.php`

**Interfaces:**
- Consumes: `DB::connection('mongodb')` (default MongoDB connection), `Carbon\Carbon`.
- Produces: Pest coverage proving commit, rollback, and UTC round-trip through the Laravel MongoDB driver.

- [ ] **Step 1: Write the test**

Create `tests/Feature/MongoTransactionTest.php`:

```php
<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;

beforeEach(function () {
    DB::connection('mongodb')->getCollection('txn_probe')->deleteMany([]);
});

it('commits a transaction that writes two documents', function () {
    $connection = DB::connection('mongodb');

    $connection->transaction(function () use ($connection) {
        $connection->table('txn_probe')->insert(['_id' => 'a', 'value' => 1]);
        $connection->table('txn_probe')->insert(['_id' => 'b', 'value' => 2]);
    });

    expect($connection->table('txn_probe')->count())->toBe(2);
    expect($connection->table('txn_probe')->where('_id', 'a')->value('value'))->toBe(1);
    expect($connection->table('txn_probe')->where('_id', 'b')->value('value'))->toBe(2);
});

it('rolls back a transaction when an exception is thrown', function () {
    $connection = DB::connection('mongodb');

    try {
        $connection->transaction(function () use ($connection) {
            $connection->table('txn_probe')->insert(['_id' => 'a', 'value' => 1]);
            $connection->table('txn_probe')->insert(['_id' => 'b', 'value' => 2]);

            throw new RuntimeException('force rollback');
        });
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('force rollback');
    }

    expect($connection->table('txn_probe')->count())->toBe(0);
});

it('stores a non-utc datetime as the same instant in utc', function () {
    $connection = DB::connection('mongodb');
    $manila = Carbon::parse('2026-12-28 12:00:00', 'Asia/Manila');

    $connection->table('txn_probe')->insert([
        '_id' => 'utc-proof',
        'scheduled_at' => $manila,
    ]);

    $raw = $connection->getCollection('txn_probe')->findOne(['_id' => 'utc-proof']);

    expect($raw['scheduled_at'])->toBeInstanceOf(UTCDateTime::class);

    $stored = Carbon::instance($raw['scheduled_at']->toDateTime());

    expect($stored->equalTo($manila))->toBeTrue();
    expect($stored->utcOffset())->toBe(0);
    expect($stored->format(DATE_ATOM))->toBe('2026-12-28T04:00:00+00:00');
});
```

- [ ] **Step 2: Run the test on the healthy stack**

Run: `docker compose exec app php artisan test --filter=MongoTransaction`
Expected: PASS (3 tests). On a standalone MongoDB (no replica set), the transaction cases fail with a transactions-not-supported error; that failure is expected by the ticket and must not be treated as a pass.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/MongoTransactionTest.php
git commit -m "SLK-28: prove mongodb transactions and utc date storage"
```

---

### Task 2: Manual replica-set and test-run check

**Files:**
- Modify: `docs/local-setup.md` (add one section after `### 5. Change a value`)

**Interfaces:**
- Consumes: existing local-setup flow (`docker compose up -d --wait`).
- Produces: documented manual check for replica-set PRIMARY state and for running the transaction tests.

- [ ] **Step 1: Add the manual check section**

In `docs/local-setup.md`, insert this section after `### 5. Change a value` and before `## Switch the future application services back to Infisical`:

```md
## Verify the replica set and transaction proof

Confirm the MongoDB replica set is `PRIMARY`:

```bash
docker compose exec mongo mongosh --quiet --eval "db.hello().isWritablePrimary"
```

Expected output: `true`.

Run the transaction proof tests inside the app container:

```bash
docker compose exec app php artisan test --filter=MongoTransaction
```

Expected result: the commit, rollback, and UTC round-trip tests pass.
```

- [ ] **Step 2: Verify the doc change**

Run: `rg -n "Verify the replica set and transaction proof|isWritablePrimary|--filter=MongoTransaction" docs/local-setup.md`
Expected: the new heading and both commands appear once.

- [ ] **Step 3: Commit**

```bash
git add docs/local-setup.md
git commit -m "SLK-28: document replica-set and transaction proof checks"
```

---

## Self-Review

**1. Spec coverage:** Commit test (Task 1, test 1). Rollback test (Task 1, test 2). UTC round-trip / stored as UTC (Task 1, test 3). Manual PRIMARY check and how to run tests (Task 2). Run in container / CI note (Global Constraints + Task 1 Step 2 + Task 2). No booking write code (Global Constraints). Throwaway collection `txn_probe` in `slotlock_test` (Global Constraints + Task 1).

**2. Step scan:** Each step is one action with a check. Test step contains full code with exact values. Doc step contains the exact block to insert. Verification steps give command and expected output.

**3. Type consistency:** `DB::connection('mongodb')` used consistently. Collection name `txn_probe` used consistently. `Carbon::parse(...)` / `Carbon::instance(...)` used consistently.

**4. Review Focus:** Standalone/no-replica-set failure mode is covered by Task 1 Step 2 expected note and by using real `transaction()`. Cleanup covered by `beforeEach` `deleteMany([])`. UTC assertions cover same instant + UTC offset + raw BSON `UTCDateTime` + exact UTC atom. Manual commands use `docker compose exec` service names. Test uses `DB::connection('mongodb')` explicitly.

**5. Proportion:** One test file, one doc section, two tasks. No production code.
