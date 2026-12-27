# Pint and Larastan local config (SLK-29)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make Pint and Larastan runnable locally in the app container, both exiting 0 on a clean scaffold, with Composer scripts and documented commands.

**Architecture:** No new runtime code. Config-only plus two phpdoc annotations and one scaffold-test deletion. Pint keeps the Laravel preset (no `pint.json`). Larastan stays at level 5 (already in `phpstan.neon.dist` and `docs/ci.md`); README is silent, so record level 5 there. Widen analysis paths to app/config/database/routes/tests and pull in Pest's phpstan extensions.

**Tech Stack:** Laravel 13, Pint ^1.27, Larastan ^3.16, Pest ^4.7, PHP 8.4, Docker Compose.

**Spec:** SLK-29 ticket (this request).

## Global Constraints

- Level 5 for Larastan (recorded in README; already in `phpstan.neon.dist` and `docs/ci.md`).
- No `pint.json` unless defaults change (they don't).
- No baseline file: clean scaffold must pass; new errors must fail CI.
- Composer script names agreed with team: `lint`, `lint:fix`, `analyse`.
- Commands run in the app container via `docker compose exec app`.

## Review Focus

- Pest tests use `$this` bound to the TestCase; Larastan reports `method.notFound` unless annotated. Fixed with one-line `/** @var \Tests\TestCase $this */` (two sites).
- Scaffold `Unit/ExampleTest` asserts `assertTrue(true)`; always-narrowed type. Delete it (scaffold noise, no value).
- `tests/` in static analysis can surface Pest macro calls; only the two above remain after Pest extensions are included.
- Widening paths to `config/` and `database/` may pull in Laravel config arrays; level 5 is lenient enough. Verify.
- Container image is stale (built before Larastan landed); rebuild after changes or analysis command won't exist in container.

## Tasks

### Task 1: Confirm dependencies present

**Files:** `composer.json`, `composer.lock`

- [ ] **Step 1:** Verify `laravel/pint` and `larastan/larastan` are in `require-dev`. Already present (^1.27, ^3.16). No install needed.
- [ ] **Step 2:** Run `composer validate` locally; expect no errors.
- [ ] **Step 3:** No commit (no change).

### Task 2: Configure Larastan paths and Pest extensions

**Files:** Modify `phpstan.neon.dist`.

**Interfaces:** Produces the config used by `composer run analyse`.

- [ ] **Step 1: Write the updated config**

```neon
includes:
    - vendor/larastan/larastan/extension.neon
    - vendor/pestphp/pest/extension.neon
    - vendor/pestphp/pest/phpstan-pest-extension.neon

parameters:
    level: 5
    paths:
        - app
        - config
        - database
        - routes
        - tests
    tmpDir: storage/framework/cache/phpstan
    treatPhpDocTypesAsCertain: false
```

- [ ] **Step 2:** Run `vendor/bin/phpstan analyse --memory-limit=512M`; expect 3 errors (2 Pest `$this`, 1 `assertTrue(true)`).
- [ ] **Step 3:** Commit config change.

```bash
git add phpstan.neon.dist
git commit -m "configure Larastan paths and Pest extensions (SLK-29)"
```

### Task 3: Fix Pest `$this` typing

**Files:** Modify `tests/Feature/SampleAssetsTest.php`, `tests/Unit/Support/LocalDatabaseGuardTest.php`.

- [ ] **Step 1:** Add annotation in `SampleAssetsTest.php` before `$this->get(...)`:

```php
/** @var \Tests\TestCase $this */
```

- [ ] **Step 2:** Add the same annotation before `$this->fail(...)` in `LocalDatabaseGuardTest.php`.
- [ ] **Step 3:** Run `vendor/bin/phpstan analyse --memory-limit=512M`; expect 1 error (`assertTrue(true)`).
- [ ] **Step 4:** Commit.

```bash
git add tests/Feature/SampleAssetsTest.php tests/Unit/Support/LocalDatabaseGuardTest.php
git commit -m "annotate Pest TestCase for Larastan (SLK-29)"
```

### Task 4: Remove scaffold noise test

**Files:** Delete `tests/Unit/ExampleTest.php`.

- [ ] **Step 1:** Delete the file (scaffold `assertTrue(true)`; no value).
- [ ] **Step 2:** Run `vendor/bin/phpstan analyse --memory-limit=512M`; expect `[OK] No errors`.
- [ ] **Step 3:** Commit.

```bash
git rm tests/Unit/ExampleTest.php
git commit -m "remove scaffold placeholder test (SLK-29)"
```

### Task 5: Add Composer scripts

**Files:** Modify `composer.json`.

- [ ] **Step 1:** Add to `scripts` and set memory limit on `analyse`:

```json
"lint": "vendor/bin/pint --test",
"lint:fix": "vendor/bin/pint",
"analyse": ["vendor/bin/phpstan analyse --memory-limit=512M"]
```

- [ ] **Step 2:** Run `composer run lint` and `composer run analyse`; both exit 0.
- [ ] **Step 3:** Commit.

```bash
git add composer.json
git commit -m "add Pint Composer scripts (SLK-29)"
```

### Task 6: Document commands and record level

**Files:** Modify `README.md` (Development workflow section), `docs/ci.md`.

- [ ] **Step 1:** README: state Larastan level 5; add container commands:

```bash
docker compose exec app composer run lint
docker compose exec app composer run lint:fix
docker compose exec app composer run analyse
```

- [ ] **Step 2:** `docs/ci.md`: update "Static analysis" to level 5 covering app/config/database/routes/tests; note Pint runs locally via `composer run lint`.
- [ ] **Step 3:** Commit.

```bash
git add README.md docs/ci.md
git commit -m "document Pint and Larastan commands (SLK-29)"
```

### Task 7: Rebuild container and verify

- [ ] **Step 1:** `docker compose build app` (image stale).
- [ ] **Step 2:** `docker compose up -d --wait`.
- [ ] **Step 3:** `docker compose exec app composer run lint` -> exit 0.
- [ ] **Step 4:** `docker compose exec app composer run analyse` -> exit 0.
- [ ] **Step 5:** No commit (verification only).

### Task 8: Failure-path check (throwaway branch)

- [ ] **Step 1:** On a temp branch, add a style violation (e.g., wrong indentation) and a type error (e.g., `return 'x' . 1` where int expected).
- [ ] **Step 2:** `docker compose exec app composer run lint` -> non-zero, names file.
- [ ] **Step 3:** `docker compose exec app composer run analyse` -> non-zero, names file.
- [ ] **Step 4:** Discard branch; no commit.

## Self-Review

- Spec coverage: all six implementation tasks mapped (deps, phpstan config, level, baseline decision, scripts, run/fix).
- No baseline committed; clean scaffold passes; new errors fail.
- Type consistency: script names `lint`, `lint:fix`, `analyse` used consistently.
- Review Focus items each have a task or note.
- Proportion: config + annotations only; no transcript of code bodies beyond signatures.

## Execution Handoff

Plan complete and saved to `docs/superpowers/plans/2026-12-27-pint-larastan-config.md`. Please review the plan. Does it capture what you want?
