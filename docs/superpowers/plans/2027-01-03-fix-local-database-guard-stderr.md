# Fix LocalDatabaseGuard STDERR crash plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make `assertRequiredEnvironment()` fail without calling `exit()` or writing to `STDERR`, so it works under php-fpm.

**Architecture:** Replace `fwrite(STDERR, ...); exit(1);` with `throw new RuntimeException(...)`. This matches the existing pattern in `assertAllowed()` and surfaces the error to the caller.

**Tech Stack:** PHP 8.4, Pest, Laravel 12

**Spec:** None (bug fix)

## Global Constraints

- Do not edit `.env`.
- Keep changes minimal.
- Follow project conventions (Pint, PHPStan level 8).
- Out of scope: SLK-57 (empty() on required values) is tracked separately.

## Review Focus

- Test must verify the exception is thrown with the exact message.
- Caller (`AppServiceProvider`) already lets exceptions bubble; verify no silent failure.
- No reliance on `STDERR` being defined.

---

### Task 1: Make assertRequiredEnvironment throw instead of exit

**Files:**
- Modify: `app/Support/LocalDatabaseGuard.php`
- Test: `tests/Unit/Support/LocalDatabaseGuardTest.php`

**Interfaces:**
- `assertRequiredEnvironment(): void` throws `RuntimeException` when any required variable is empty.

- [ ] **Step 1: Write the failing test**

Replace the existing "exits when a required environment variable is missing" test with an in-process test:

```php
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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/pest tests/Unit/Support/LocalDatabaseGuardTest.php --filter "throws when a required"`
Expected: FAIL or abort (the process currently exits)

- [ ] **Step 3: Implement fix in `app/Support/LocalDatabaseGuard.php`**

Change `assertRequiredEnvironment()`:

```php
public function assertRequiredEnvironment(): void
{
    foreach (['DB_CONNECTION', 'MONGODB_URI', 'MONGODB_DATABASE', 'REDIS_HOST', 'CACHE_STORE', 'QUEUE_CONNECTION', 'SESSION_DRIVER'] as $var) {
        if (empty($_ENV[$var] ?? getenv($var))) {
            throw new RuntimeException("Missing required variable: {$var}");
        }
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/pest tests/Unit/Support/LocalDatabaseGuardTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Support/LocalDatabaseGuard.php tests/Unit/Support/LocalDatabaseGuardTest.php
git commit -m "fix: throw instead of exit in LocalDatabaseGuard"
```

---

## Self-Review

1. Spec coverage: The issue asks for guarded stream or throw RuntimeException. We chose throw, matching existing pattern.
2. Step scan: Each step is one action.
3. Type consistency: `assertRequiredEnvironment(): void` unchanged signature.
4. Review Focus: Tests cover missing variable case; in-process test avoids shell.
5. Proportion: Minimal.

Plan complete and saved to `docs/superpowers/plans/2027-01-03-fix-local-database-guard-stderr.md`. Please review the plan. Which execution approach would you prefer?

- **Subagent-driven** - A fresh subagent implements each task and a fresh reviewer checks it before the next one starts.
- **Native** - I implement every task myself in this session.

For this plan I recommend **Native**, because it is a single small task with no cross-task dependencies. Does the plan capture what you want, and which approach should we use?
