# SLK-30 CI MongoDB Replica Set and Redis for Tests Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make CI run Pest against a real MongoDB replica set (`rs0`) and Redis, with non-secret workflow env values and no Infisical/GitHub secrets.

**Architecture:** Add a `tests` job to `.github/workflows/ci.yml` that starts MongoDB (`--replSet rs0`) and Redis as Docker containers, initiates/waits for PRIMARY, then runs Pest on the runner with PHP 8.4. Wire the job into `ci-status` and update `docs/ci.md`. Make `phpunit.xml` allow host/URI override (keep DB name guard forced) so runner hostnames work.

**Tech Stack:** GitHub Actions, Docker (mongo:8.0.40, redis:7.4.12-alpine), PHP 8.4 (shivammathur/setup-php), Composer, Pest.

**Spec:** SLK-30 ticket (user request). Epic SLK-14 DoD (tests against a MongoDB replica set). SLK-19 (CI supplies non-secret test values; SLK-30 owns the replica-set/Redis part). SLK-15 (config contract / `${VAR:?}` guards). SLK-35 (ci-status aggregate, docs/ci.md).

## Global Constraints

- No Infisical and no GitHub/Actions secrets. All test values are non-secret and set in the workflow.
- Replica set name is `rs0` (same as local `docker-compose.yml`) so the URI shape matches.
- CI test values (job env): `DB_CONNECTION=mongodb`, `MONGODB_DATABASE=slotlock_test`, `MONGODB_URI` pointing at the CI replica set, `REDIS_HOST`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis`, and a throwaway `APP_KEY` generated in the job.
- `MONGODB_DATABASE` stays forced to `slotlock_test` in `phpunit.xml` (test DB guard). `DB_CONNECTION` stays forced to `mongodb`.
- Required vars missing from the workflow must fail the job naming the variable.
- Do not add Pint/Larastan/Docker build (SLK-19/others).
- `timeout-minutes: 10` on the new job. Pin actions to exact tags. `permissions` stays `contents: read`.

## Pushback (ponytail ultra)

- No GH service-container syntax for Mongo: it cannot pass `--replSet` as a command cleanly. Use explicit `docker run` steps (literal, no race with compose healthcheck).
- No compose `app` build/run for tests: runner + setup-php is smaller and tests the checkout directly.
- No SLK-28 test files: they do not exist yet. This plan makes CI ready; SLK-28 tests will fail for the right reason (no PRIMARY / no transaction support) when added.
- Do not weaken phpunit DB guard or existing forced test drivers.

## Review Focus

- `MONGODB_URI` / `REDIS_HOST` forced in `phpunit.xml` would ignore workflow values and point at `mongo`/`redis` hostnames that do not exist on the runner. (Task 1)
- Replica set started but not initiated/waited: tests hit "not a replica set" and fail unclearly instead of a clear PRIMARY check. (Task 2)
- `APP_KEY` missing or not generated: Laravel boot fails before Pest reports. (Task 2)
- Job not added to `ci-status` `needs`: tests can fail without blocking the aggregate required check. (Task 2)
- "No tests ran" exits 0 without `--fail-on-empty-test-suite`, hiding a broken test bootstrap. (Task 2)

---

### Task 1: Allow `MONGODB_URI` / `REDIS_HOST` override in `phpunit.xml`

**Files:**
- Modify: `phpunit.xml`

**Interfaces:**
- Consumes: nothing new.
- Produces: `MONGODB_URI` and `REDIS_HOST` entries lose `force="true"` (keep their existing default values `mongodb://mongo:27017/slotlock?replicaSet=rs0` and `redis`); `DB_CONNECTION` and `MONGODB_DATABASE` keep `force="true"`.

- [ ] **Step 1: Write the failing check**

Run: `grep -n 'force="true"' phpunit.xml`
Expected before edit: `MONGODB_URI`, `REDIS_HOST`, `DB_CONNECTION`, `MONGODB_DATABASE`, `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER` all forced.

- [ ] **Step 2: Remove `force="true"` from `MONGODB_URI` and `REDIS_HOST` only**

Change:
```xml
<env name="MONGODB_URI" value="mongodb://mongo:27017/slotlock?replicaSet=rs0" force="true"/>
```
to
```xml
<env name="MONGODB_URI" value="mongodb://mongo:27017/slotlock?replicaSet=rs0"/>
```
and
```xml
<env name="REDIS_HOST" value="redis" force="true"/>
```
to
```xml
<env name="REDIS_HOST" value="redis"/>
```
(Defaults stay container hostnames; CI overrides via process env.)
Keep `DB_CONNECTION`, `MONGODB_DATABASE=slotlock_test`, `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER` forced (test isolation).

- [ ] **Step 3: Verify forced lines remain for the guards**

Run: `grep -n 'force="true"' phpunit.xml`
Expected: `DB_CONNECTION`, `MONGODB_DATABASE`, `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER`.

- [ ] **Step 4: Commit**

```bash
git add phpunit.xml
git commit -m "SLK-30: allow MONGODB_URI and REDIS_HOST override in phpunit"
```

### Task 2: Add the `tests` job to CI

**Files:**
- Modify: `.github/workflows/ci.yml`
- Modify: `docs/ci.md`

**Interfaces:**
- Consumes: job id `tests`, display name "Tests".
- Produces: `tests` job with `timeout-minutes: 10`, `needs` not required (independent), and `ci-status` `needs: [shell, compose, commits, tests]`.

- [ ] **Step 1: Add the `tests` job after `commits`**

```yaml
  tests:
    name: Tests
    runs-on: ubuntu-latest
    timeout-minutes: 10
    env:
      DB_CONNECTION: mongodb
      MONGODB_DATABASE: slotlock_test
      MONGODB_URI: "mongodb://127.0.0.1:27017/slotlock?replicaSet=rs0"
      REDIS_HOST: 127.0.0.1
      CACHE_STORE: redis
      QUEUE_CONNECTION: redis
      SESSION_DRIVER: redis
    steps:
      - name: Check out repository
        uses: actions/checkout@v7.0.1

      - name: Set up PHP
        uses: shivammathur/setup-php@2.41.0
        with:
          php-version: '8.4'
          extensions: mongodb, redis
          coverage: none

      - name: Verify required test values
        run: |
          set -euo pipefail
          for name in DB_CONNECTION MONGODB_URI MONGODB_DATABASE REDIS_HOST CACHE_STORE QUEUE_CONNECTION SESSION_DRIVER; do
            if [ -z "${!name:-}" ]; then
              echo "::error::Missing required test value: $name"
              exit 1
            fi
          done
          echo "Required test values: OK"

      - name: Install dependencies
        run: composer install --no-interaction --prefer-dist --no-scripts

      - name: Start MongoDB (replica set rs0)
        run: |
          docker run -d --name ci-mongo -p 27017:27017 \
            mongo:8.0.40 --replSet rs0 --bind_ip_all
          echo "Started MongoDB (rs0) on 127.0.0.1:27017"

      - name: Start Redis
        run: |
          docker run -d --name ci-redis -p 6379:6379 \
            redis:7.4.12-alpine
          echo "Started Redis on 127.0.0.1:6379"

      - name: Initiate replica set and wait for PRIMARY
        run: |
          for i in $(seq 1 30); do
            if docker exec ci-mongo mongosh --quiet --eval 'db.adminCommand({ ping: 1 }).ok' >/dev/null 2>&1; then break; fi
            sleep 1
          done
          docker exec ci-mongo mongosh --quiet --eval '
            try { rs.status(); } catch (e) {
              if (e.code === 94) {
                const r = rs.initiate({ _id: "rs0", members: [{ _id: 0, host: "127.0.0.1:27017" }] });
                if (r.ok !== 1) { printjson(r); quit(1); }
              } else { throw e; }
            }
          '
          for i in $(seq 1 60); do
            state=$(docker exec ci-mongo mongosh --quiet --eval 'try { rs.status().myState; } catch (e) { print(0); }' 2>/dev/null || echo 0)
            if [ "$state" = "1" ]; then
              echo "MongoDB replica set rs0 is PRIMARY"
              exit 0
            fi
            sleep 1
          done
          echo "::error::rs0 did not become PRIMARY"
          docker exec ci-mongo mongosh --quiet --eval 'rs.status()' || true
          exit 1

      - name: Generate throwaway APP_KEY
        run: echo "APP_KEY=$(php artisan key:generate --show)" >> "$GITHUB_ENV"

      - name: Print service status
        run: |
          echo "Services started: MongoDB (rs0), Redis"
          docker exec ci-mongo mongosh --quiet --eval 'print("rs0 state: " + rs.status().myState + " (" + rs.status().members[0].stateStr + ")")'
          docker exec ci-redis redis-cli ping

      - name: Run Pest
        run: php artisan test --fail-on-empty-test-suite

      - name: Tear down
        if: always()
        run: docker rm -f ci-mongo ci-redis || true
```

- [ ] **Step 2: Update `ci-status` needs and result check**

Change:
```yaml
needs: [shell, compose, commits, gitleaks]
```
to
```yaml
needs: [shell, compose, commits, gitleaks, tests]
```
and add `"${{ needs.tests.result }}"` to the loop. Update the notice to `- Pint, Larastan, Docker build: not yet implemented.` (drop `tests`).

- [ ] **Step 3: Verify YAML parses**

Run: `python3 -c "import yaml; d=yaml.safe_load(open('.github/workflows/ci.yml')); print(sorted(d['jobs'].keys())); print(d['jobs']['ci-status']['needs'])"`
Expected: includes `tests`; keys include `tests`.

- [ ] **Step 4: Update `docs/ci.md` job table**

Add row: `tests` / "Tests" / "Pest against MongoDB replica set rs0 and Redis" / "No (covered by ci-status)". Update "Not run yet" note if present.

- [ ] **Step 5: Commit**

```bash
git add .github/workflows/ci.yml docs/ci.md
git commit -m "SLK-30: add CI tests job with MongoDB rs0 and Redis"
```

### Task 3: Verify missing required value fails the job naming the variable

**Files:**
- Modify: none (verification step; documents the guard behavior already present via `ci-status`/compose guards; workflow env itself is the source of truth).

**Interfaces:**
- Consumes: the `tests` job env block.
- Produces: a note in the plan only.

- [ ] **Step 1: Confirm required vars are set literally in the workflow**

Run: `grep -E 'DB_CONNECTION:|MONGODB_DATABASE:|MONGODB_URI:|REDIS_HOST:|CACHE_STORE:|QUEUE_CONNECTION:|SESSION_DRIVER:' .github/workflows/ci.yml`
Expected: all present in the `tests` job `env:`.

- [ ] **Step 2: Confirm `phpunit.xml` still forces the test DB guard**

Run: `grep -n 'MONGODB_DATABASE' phpunit.xml`
Expected: `MONGODB_DATABASE` ... `slotlock_test` with `force="true"`.

- [ ] **Step 3: Commit (no-op if nothing changed)**

```bash
git status --short
```
Expected: clean.

---

## Self-review notes

- Spec coverage: start Mongo --replSet rs0 + Redis (Task 2), initiate + wait PRIMARY (Task 2), non-secret values in workflow (Task 2 env), Pest + fail-on-empty (Task 2), print services + rs status (Task 2), ci-status wiring (Task 2), docs (Task 2).
- Type consistency: job id `tests`, display name "Tests" used in ci-status needs and docs.
- Review Focus items each map to Task 1/2 and are pinned by the checks above.
- Proportion: one task per file group; no full workflow body beyond the added job.
