# SlotLock Developer Onboarding & Implementation Guide

*Audience: engineers joining on Day 1. Status: Pre-MVP. You need GitHub repo access, a Jira account in the SlotLock project, and an Infisical invite. By the end of Day 1 you should have the stack running, the replica set showing PRIMARY, and your first ticket picked.*

### Phases at a glance

1. [Phase 1: Environment & Prerequisites Setup](#phase-1-environment--prerequisites-setup): tools, repository, secrets
2. [Phase 2: Local Container & Replica Set Initialization](#phase-2-local-container--replica-set-initialization): the stack, replica set, indexes, seed data
3. [Phase 3: Testing & Concurrency Verification](#phase-3-testing--concurrency-verification): the test suite and what a passing concurrency test means
4. [Phase 4: Sprint 0 Execution, the Booking-Lock Spike](#phase-4-sprint-0-execution-the-booking-lock-spike): decisions, transaction design, ADR-008
5. [Supporting setup](#supporting-setup-sprint-0): frontend assets, queue worker, CI sketch
6. [Phase 5: Day-to-Day Contribution & CI/CD Workflow](#phase-5-day-to-day-contribution--cicd-workflow): tickets, branches, checks, deploys
7. [Skills](#skills): agent skills in `.agents/skills/`
8. [Troubleshooting](#troubleshooting) and [Who to ask](#who-to-ask)

## How to read this guide

SlotLock is **Pre-MVP**. Planning is complete, but the local data services are available and the Laravel app and application tests are Sprint 0 deliverables. Throughout this guide:

- **[EXISTS]** means it is in the repo or documented today (README, `.env.example`). See the [project plan](docs/project-plan.md) for current scope and ADR status.
- **[SPRINT 0]** means you will build, configure, and document it. Commands marked this way are the *proposed* shape, not verified against the repo. Replace them with the real ones as you build, and update the README as part of that work (the README explicitly requires this).

> **Core rule of the project:** a space can never be double-booked. Bookings are `[start, end)` UTC intervals, and creation runs in a database transaction that serializes concurrent requests per space. Every design choice below protects that guarantee.

### Status at a glance

| Item | State | Notes |
| --- | --- | --- |
| README, project plan, ADRs | Exists | ADR-008 stays a draft until the spike finishes |
| `.env.example` | Referenced by the README | Confirm it is in the repo |
| Docker Compose data services | Available | MongoDB, Redis, and Mailpit. Laravel services are pending. |
| Laravel app and `APP_KEY` | Sprint 0 | One key per environment |
| Replica set initialization | Automated | The MongoDB health check initializes rs0 and verifies PRIMARY |
| Migrations, indexes, seeders | Sprint 0 | Index creation is a repeatable step |
| Test suite with concurrency tests | Sprint 0 | Must pass before merging |
| CI pipeline (Pint, Larastan, tests, Docker build) | Described in README | Confirm whether it is configured yet |
| Render staging and production deploys | Described in README | Confirm with the team lead |

### Names and commands to verify

The data services are configured in `docker-compose.yml`. Check proposed application tooling against the implementation as it lands.

| Assumed here | Check against |
| --- | --- |
| `mongo:8.0.40` image | `docker-compose.yml` |
| `mongodb/laravel-mongodb` package | `composer.json` |
| Infisical flags such as `--env=dev` | `infisical --help` and the Infisical docs |
| `./vendor/bin/phpstan analyse` for Larastan | `phpstan.neon` and the CI workflow |
| Mailpit UI on port 8025 | `docker-compose.yml` |
| Laravel version (affects the `Concurrency` facade) and Pest vs PHPUnit | `composer.json` |
| `CACHE_STORE` and `QUEUE_CONNECTION` variable names | `.env.example` |

---

## Phase 1: Environment & Prerequisites Setup

### 1.1 Verify tooling

```bash
docker --version
docker compose version
git --version
infisical --version
```

If anything is missing:

1. Install Docker Desktop (or Docker Engine + the Compose plugin on Linux). Use Compose v2 (`docker compose`, not `docker-compose`).
2. Install Git.
3. Install the Infisical CLI from the official Infisical docs for your OS.

The Infisical CLI is optional only if you use the `.env.example` fallback in 1.3. You still need access to the Jira project and the GitHub repo.

### 1.2 Clone the repository

```bash
git clone <repo-url>
cd slotlock
git checkout dev
pre-commit install   # once per clone: blocks commits that contain secrets (Gitleaks v8.30.1)
npm install          # installs Husky hooks (pre-commit + commit-msg); run once per clone
git config commit.template .gitmessage   # optional: load the commit message template
```

Rollback: skip hooks for one commit with `git commit --no-verify` or `HUSKY=0 git commit ...`.
Note: `.pre-commit-config.yaml` stays as the scan source Husky's pre-commit calls; `pre-commit install` is not required once Husky is active.

Read these before writing code:

1. `README.md`
2. [Project plan](docs/project-plan.md) — scope, architecture, backlog, and risks
3. ADRs (especially ADR-008, still a draft until the spike finishes) — planned, not in this repo yet

> ADR-008 will be written by the lead architect before the booking-lock spike starts.

### 1.3 Configure environment variables for the Laravel services [SPRINT 0]

Start the data services using Phase 2. The app and worker use the following secret sources once wired.

**Option A: Infisical (preferred).** Ask the team lead to add you to the Infisical project with access to the `dev` environment.

```bash
infisical login
infisical init                      # select the SlotLock project (writes .infisical.json)
infisical secrets --env=dev         # sanity check: you can read dev secrets
infisical run --env=dev -- docker compose up -d
```

The `infisical run -- <command>` pattern injects secrets into the command's environment, so nothing is written to disk.

`infisical run` sets variables in the shell that launches Compose, not inside your containers. A container only receives the ones the Compose file passes on (through `environment:`, `env_file:` or `${VAR}` substitution). Containers also read their environment once at start, so after a secret changes in Infisical, recreate them:

```bash
infisical run --env=dev -- docker compose up -d --force-recreate
```

**Option B: `.env.example` fallback.**

```bash
[ -f .env ] && echo ".env exists, not overwriting" || cp .env.example .env
chmod 600 .env        # Linux/macOS: only you can read it (Windows: restrict to your user)
```

Use the guard above. Do not use a plain `cp .env.example .env` command. A plain `cp` command overwrites your local changes without warning. It can also delete keys you generated in later steps. You can also use `cp -n .env.example .env`. The `-n` option means do not overwrite an existing file. The guard works the same in POSIX shells (the standard shell type on Linux, including Fedora, and on macOS). See `docs/local-setup.md`.

`.env.example` lists variable names only. Fill in local-safe values yourself. Inside Docker, use the Compose service names as hosts: `MONGODB_URI=mongodb://mongo:27017/slotlock?replicaSet=rs0`, `REDIS_HOST=redis` with `REDIS_PORT=6379`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, and `MAIL_HOST=mailpit` with `MAIL_MAILER=smtp` and `MAIL_PORT=1025`. These names resolve only inside the Compose network. For host clients, use `127.0.0.1` and add `directConnection=true` to the MongoDB URI. Never paste a production or staging URI, an Infisical token, or a real API key into `.env.example` or documentation. See the full snippet and host note in `docs/local-setup.md`. Confirm `.env` is git-ignored:

```bash
git check-ignore -v .env
```

> **Secrets rules (non-negotiable)**
> - Never commit real secrets. Only `.env.example` (names, no values) is committed.
> - Secrets live in Infisical, in three environments: `dev`, `staging`, `prod`.
> - **The Infisical-to-Render sync is one-way.** Edit secrets only in Infisical. Anything changed directly in the Render dashboard is *not* reflected back and will be overwritten or silently drift.
> - Adding a new variable means two things in the same PR: add the name to `.env.example`, and add the value to Infisical (all three environments).

---

## Phase 2: Local Container & Replica Set Initialization

### 2.1 Start the local data services [EXISTS]

```bash
./scripts/preflight.sh
docker compose up -d --wait
docker compose ps
docker compose exec -T mongo mongosh --quiet --eval 'printjson(rs.status().members.map(m => ({ name: m.name, state: m.stateStr })))'
docker compose exec -T redis redis-cli ping
```

Expect a single member, `mongo:27017`, in `PRIMARY`, and a Redis response of `PONG`. The MongoDB probe initializes `rs0` when MongoDB reports that the set is uninitialized. For readiness diagnostics, inspect the container health log or use `docker compose logs mongo`.

The stack uses `mongo:8.0.40`, `redis:7.4.12-alpine`, and `axllent/mailpit:v1.31.0`. The four host ports are local-only on `127.0.0.1`. See the [README endpoint table](README.md#start-the-local-data-services) for both MongoDB URIs, Mailpit SMTP settings, and the web UI at [http://127.0.0.1:8025](http://127.0.0.1:8025).

### 2.2 Stop the stack

`docker compose stop` and `docker compose down` preserve the project-scoped MongoDB volume. Removing the volume with `docker compose down --volumes` deletes the database and replica set configuration.

### 2.3 Remaining Sprint 0 application tasks [SPRINT 0]

Implement the Laravel services with PHP 8.4, Laravel 13, and Node.js 22 LTS. Wire the MongoDB PHP extension and Laravel integration, the [SLK-15 app and worker contract](docs/configuration.md), and health-based startup dependencies for MongoDB and Redis. Generate a unique application key per environment after the app service exists. See the [local setup guide](docs/local-setup.md) for local key generation.

#### Task D: Create indexes [SPRINT 0]

MongoDB has no schema migrations in the SQL sense, so treat index creation as a versioned, repeatable step (Laravel MongoDB migrations with `Schema::create`/`index`, or an artisan command).

```bash
docker compose exec app php artisan migrate
```

Indexes to define at minimum (confirm names and fields against the project plan):

1. `bookings`: compound index on `space_id`, `start_utc`, `end_utc`, to make overlap queries fast.
2. `bookings`: **unique** index on `reference_code` (guest checkout lookup).
3. `bookings`: index on `status`.
4. `blocked_periods`: compound index on `space_id`, `start_utc`, `end_utc`.
5. `spaces`: whatever the listing queries need (for example `slug`, unique).

If you store each booking's effective blocking window (start minus buffer, end plus buffer; see section 4.1), index `space_id`, `block_start_utc` and `block_end_utc` for the overlap query instead of, or in addition to, `start_utc` and `end_utc`.

Verify:

```bash
docker compose exec mongo mongosh slotlock --quiet --eval 'db.bookings.getIndexes()'
```

#### Task E: Seed test data [SPRINT 0]

```bash
docker compose exec app php artisan db:seed
```

Seed at least: one admin user, two or three spaces (with different buffer times and hourly/daily pricing), a few sample bookings in different statuses, and one blocked period. Keep the seeder deterministic so tests and demos are reproducible.

#### Task F: Document application startup [SPRINT 0]

Record the app URL, key generation, migration and seeding commands, and application checks in the README when the Laravel services are available.

---

## Phase 3: Testing & Concurrency Verification

### 3.1 Run the suite

```bash
docker compose exec app php artisan test
```

Useful variations:

```bash
docker compose exec app php artisan test --filter=Concurrency
docker compose exec app php artisan test --stop-on-failure
```

> **Test database isolation:** use a separate database (for example `slotlock_test`) on the same replica set. Never point tests at the dev database, and never use an in-memory or standalone Mongo substitute. Transactions would not behave the same way.

### 3.2 What the concurrency tests must do

The README requires tests that fire parallel booking requests at the same space and time and assert **exactly one succeeds**. Because `php artisan test` runs sequentially in one process, parallelism has to be created deliberately:

1. Use real concurrency: Laravel's `Concurrency` facade, `Http::pool` against a running app server, or several spawned PHP processes. Sequential loops inside a single test prove nothing.
2. Use a start barrier so all workers fire at nearly the same instant.
3. Fire N workers (start with 10, then 25 or more) at the **same space** and the **same interval**.
4. Assert on both the responses and the database.

### 3.3 Required scenarios

| Scenario | Expected result |
| --- | --- |
| N parallel requests, identical `[start, end)` | Exactly 1 success, N-1 conflict responses |
| N parallel requests, *overlapping* but not identical intervals | At most one booking per overlapping window |
| Back-to-back intervals `[10:00, 11:00)` and `[11:00, 12:00)` with zero buffer | Both succeed (half-open intervals do not collide at the boundary) |
| Same interval, **different** spaces | Both succeed (serialization is per space, not global) |
| Request overlapping a blocked period | Rejected |
| Request violating a space's buffer time | Rejected |
| Mixed hourly and daily bookings overlapping | Rejected |

#### Test skeleton [SPRINT 0]

This Pest-style sketch uses Laravel's `Concurrency` facade (Laravel 11 or later; confirm the version in `composer.json`). `Space`, `Booking`, `CreateBooking` and `SlotUnavailable` are placeholder names. Adapt them to the real code.

```php
use Illuminate\Support\Facades\Concurrency;

it('allows exactly one booking for the same space and interval', function () {
    $space  = Space::factory()->create();
    $start  = '2027-03-01T10:00:00Z';
    $end    = '2027-03-01T11:00:00Z';
    $fireAt = microtime(true) + 1.5;   // barrier: every worker waits for this instant

    $tasks = collect(range(1, 10))->map(fn ($i) => function () use ($space, $start, $end, $fireAt, $i) {
        while (microtime(true) < $fireAt) { usleep(100); }

        try {
            app(CreateBooking::class)->handle($space->id, $start, $end, "guest{$i}@example.test");
            return 'ok';
        } catch (SlotUnavailable) {
            return 'conflict';
        } catch (\Throwable $e) {
            return 'error: ' . $e::class;   // any 'error' fails the test
        }
    })->all();

    $results = collect(Concurrency::run($tasks));

    expect($results->filter(fn ($r) => $r === 'ok'))->toHaveCount(1)
        ->and($results->filter(fn ($r) => $r === 'conflict'))->toHaveCount(9)
        ->and(Booking::where('space_id', $space->id)->count())->toBe(1);
});
```

Three things that commonly break this kind of test:

1. **Worker processes do not share your test's data.** Do not wrap the test in a rolled-back transaction or a refresh-database trait that hides uncommitted data. Commit the fixtures for real, and delete them in teardown (or use a throwaway test database wiped between tests).
2. **No barrier means no contention.** If workers start a few hundred milliseconds apart, they may run one after another and the test passes for the wrong reason. Keep the shared start time.
3. **Count `error` results as failures.** A transaction abort that leaks out as an exception is a bug in the retry handling, not an acceptable conflict.

### 3.4 What counts as passing

A concurrency test passes only when **all** hold:

1. Exactly the expected number of bookings exist in the database. Query the `bookings` collection directly, not just HTTP statuses.
2. No two stored bookings for the same space overlap (include buffers and blocked periods in that check).
3. Failed requests returned a clean, user-facing conflict response, not a 500.
4. It passes **repeatedly**. Run it a number of times:

```bash
for i in $(seq 1 20); do
  docker compose exec -T app php artisan test --filter=Concurrency || break
done
```

> **Flaky concurrency tests are bugs, not noise.** A test that passes 19 times out of 20 means the locking design has a race. Do not retry-until-green, and do not merge. Per the README, concurrency tests must pass before merging.

---

## Phase 4: Sprint 0 Execution, the Booking-Lock Spike

**Goal:** prove a design that guarantees no overlapping bookings per space, then record it in **ADR-008**.

> **Why this is subtle:** MongoDB transactions use snapshot isolation. Two transactions can each read "no overlap" from their own snapshot and each insert a new document into different locations. Nothing conflicts, so both commit. A plain *check overlap, then insert* inside a transaction is **not** enough. You need something that forces concurrent transactions for the same space to conflict.

### 4.1 Decisions to settle before coding

These product and design choices change the lock design and the data model. Check the [project plan](docs/project-plan.md) first. Anything still undecided gets settled with the team and recorded in ADR-008.

1. **Do pending bookings hold the slot?** If yes, unapproved requests block other customers. If no, two pending requests can overlap and approval must re-check.
2. **What interval does a daily booking occupy?** For example the space's opening hours on that local date, or local midnight to midnight, converted to UTC.
3. **Which timezone does a space use?** Store an IANA timezone per space and convert only at the edges. Decide how daylight-saving days behave.
4. **How do buffers combine?** Per-space before and after buffers, and whether two adjacent bookings need the sum or only the larger buffer between them.
5. **Can a blocked period be created over an existing booking?** If yes, define what happens to that booking.
6. **Which lock approach wins?** Decided by the spike evidence (see 4.4), not up front.

### 4.2 The spike in six steps

1. Settle the decisions in 4.1.
2. Build the model and indexes from Phase 2, Task D.
3. Implement `CreateBooking` with the lock-document approach (Option 1 in 4.4).
4. Write the boundary unit tests and the concurrency suite from Phase 3.
5. Run it at 10, 25 and 50 parallel workers, 50 or more repetitions each, on the local replica set and then on Atlas.
6. Write ADR-008, update the README section on double-booking, and run the suite in CI.

### 4.3 Transaction sketch

Pseudocode, not final code. Adapt it to the Laravel MongoDB package API. Each booking stores its effective window (`block_start_utc`, `block_end_utc`, which include its own buffers) so the overlap query is symmetrical.

```php
function createBooking(string $spaceId, CarbonImmutable $startUtc, CarbonImmutable $endUtc, array $guest): Booking
{
    $attempts = 0;

    while (true) {
        try {
            return DB::connection('mongodb')->transaction(function () use ($spaceId, $startUtc, $endUtc, $guest) {
                // 1. Write to a per-space document so concurrent transactions for the
                //    SAME space conflict. A read-only check is not enough under snapshot isolation.
                Space::where('_id', $spaceId)->increment('lock_version');

                $space = Space::findOrFail($spaceId);
                $from  = $startUtc->subMinutes($space->buffer_before);
                $to    = $endUtc->addMinutes($space->buffer_after);

                // 2. Overlap check: existing.start < to AND existing.end > from
                $clash = Booking::where('space_id', $spaceId)
                        ->whereIn('status', BLOCKING_STATUSES)   // decision 4.1 (1)
                        ->where('block_start_utc', '<', $to)
                        ->where('block_end_utc', '>', $from)
                        ->exists()
                    || BlockedPeriod::where('space_id', $spaceId)
                        ->where('start_utc', '<', $to)
                        ->where('end_utc', '>', $from)
                        ->exists();

                if ($clash) {
                    throw new SlotUnavailable();   // business conflict: never retried
                }

                // 3. Insert. Reference code has a unique index; retry on duplicate key.
                return Booking::create([
                    'space_id'        => $spaceId,
                    'start_utc'       => $startUtc,
                    'end_utc'         => $endUtc,
                    'block_start_utc' => $from,
                    'block_end_utc'   => $to,
                    'status'          => 'pending',
                    'reference_code'  => ReferenceCode::generate(),
                    'guest'           => $guest,
                ]);
            });
        } catch (TransientTransactionError | WriteConflict $e) {
            // Concurrent writer won. Back off with jitter and try again, a bounded number of times.
            if (++$attempts >= 5) {
                throw new BookingBusy(previous: $e);   // not SlotUnavailable: the slot may still be free
            }
            usleep(random_int(10_000, 50_000) * $attempts);
        }
    }
}
```

Dispatch emails and queue jobs only after this function returns, never inside the transaction.

**Retries exhausted is not the same as slot taken.** `BookingBusy` means heavy contention beat the retry limit, so the customer should be told to try again (HTTP 503 or 429), never that the slot is unavailable. In the Phase 3 test, count `BookingBusy` separately and treat it as a failure for the identical-interval case: it means the retry count or backoff is too tight. Record the retry count, the backoff and the measured busy rate in ADR-008.

### 4.4 Full spike checklist (reference)

**Data model**

- [ ] Store `start_utc` and `end_utc` as UTC `Date` values. Convert from the space's local timezone at the edge of the application only.
- [ ] Treat every interval as half-open `[start, end)`. Document the rule: `end` is exclusive.
- [ ] Validate `start < end` and snap to the allowed granularity (hourly or daily rules from the space config).
- [ ] Decide and record which statuses block a slot (at minimum approved; decide on pending and whether pending requests hold the slot). This is an ADR decision, not an implementation detail.

**Overlap rule**

For a new interval `[S, E)`, expanded by the space's buffers to `[S - bufferBefore, E + bufferAfter)`, a conflict exists with any blocking booking or blocked period `[s, e)` where:

```
s < E_effective  AND  e > S_effective
```

- [ ] Apply buffers consistently, including when the *existing* booking has its own buffer.
- [ ] Include blocked periods in the same check.
- [ ] Write unit tests for the boundary cases (touching, nested, partial overlap, zero-length rejected).

**Per-space serialization**

Evaluate candidate approaches and pick one with evidence:

- [ ] **Option 1, lock document write inside the transaction:** every booking transaction first performs a write on a per-space document (for example `$inc` a `lock_version` field on the space). Two concurrent transactions for the same space then hit a write conflict, and one aborts and retries. Different spaces never contend.
- [ ] **Option 2, Redis lock per space plus a transaction:** acts as a fast gate. Redis alone is **not** a correctness guarantee (expiry, failover, clock issues), so the database must still enforce safety.
- [ ] **Option 3, a database-enforced structure** (for example slot or bucket documents with unique keys) if Option 1 proves inadequate.

Whichever you choose, the database transaction must be the final authority.

**Transaction handling**

- [ ] Run overlap check and insert in one `withTransaction` block, using appropriate read and write concern (confirm `majority` settings on Atlas).
- [ ] Retry on `TransientTransactionError` and `UnknownTransactionCommitResult` with a bounded retry count and small jittered backoff.
- [ ] Map exhausted retries and overlap detection to a clear conflict response, never a 500.
- [ ] Keep transactions short: no HTTP calls, emails, or queue dispatches inside them. Dispatch after commit.
- [ ] Generate the booking `reference_code` safely, with a unique index and retry on duplicate key.

**Validation**

- [ ] Run all scenarios from Phase 3.3 with 10, 25, and 50 parallel workers.
- [ ] Repeat each run 50 or more times and confirm zero double-bookings.
- [ ] Measure p50/p95 latency and retry rates under contention on a single space, and confirm unrelated spaces are not slowed.
- [ ] Test against an **Atlas** cluster (or a closely matching replica set), not just local single-node.
- [ ] Confirm behavior when the primary steps down or a transaction aborts mid-flight.

**Exit criteria and ADR-008**

- [ ] Finalize ADR-008 with: context, options considered, the chosen approach, the evidence (test counts, latency, failure modes), consequences, and known limits. (ADR folder is planned, not in this repo yet.)
- [ ] Update the README section "How double-booking is prevented" so it no longer says the design is pending.
- [ ] Ensure the concurrency suite runs in CI against a MongoDB replica set.
- [ ] Get the ADR reviewed before building MVP booking features on top of it.

---

## Supporting setup [SPRINT 0]

### Frontend assets (Blade, Alpine.js, Tailwind)

Laravel's default asset pipeline is Vite, so assume Node is needed. Confirm against `package.json`.

```bash
docker compose exec app npm install
docker compose exec app npm run dev     # Vite dev server; needs its port published in Compose
docker compose exec app npm run build   # production assets, also run in the Docker build
```

### Queue worker (Redis)

Set the queue connection to Redis in your environment (see `.env.example` for the exact variable names), then run a worker. In Compose this should be its own `worker` service so emails and other jobs run locally.

```bash
docker compose exec app php artisan queue:work redis --tries=3
```

Notifications triggered by a booking must be dispatched after the booking transaction commits.

### CI workflow sketch

The pipeline is a Sprint 0 deliverable. This is a starting point, not a finished file.

```yaml
name: ci
on:
  pull_request:
    branches: [dev, main]
  push:
    branches: [dev, main]

jobs:
  checks:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          extensions: mongodb, redis
      - run: composer install --no-interaction --prefer-dist
      - run: ./vendor/bin/pint --test
      - run: ./vendor/bin/phpstan analyse --memory-limit=1G
      - name: Start MongoDB replica set and Redis
        run: docker compose up -d --wait mongo redis
      - run: php artisan test

  docker-build:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - run: docker build -t slotlock:ci .
```

The MongoDB health check initializes `rs0` on an empty volume and reports healthy once `mongo:27017` is PRIMARY. Compose waits for MongoDB and Redis to become healthy before the test step starts.

---

## Phase 5: Day-to-Day Contribution & CI/CD Workflow

### 5.1 Pick a ticket

1. Choose a ticket from the current sprint in Jira (`SLK-XXX`). Assign it to yourself and move it to *In Progress*.
2. Read the acceptance criteria. If anything is unclear, ask before coding.

### 5.2 Branch from `dev`

```bash
git checkout dev
git pull origin dev
git checkout -b kryss/SLK-123/short-description
```

### 5.3 Develop with tests

Write tests alongside the change (Contributing rule 2). Booking-related changes need concurrency or boundary coverage, not only happy paths.

### 5.4 Run quality checks locally

The pipeline runs Pint, Larastan, tests, and a Docker build. Run the first three before pushing:

```bash
docker compose exec app ./vendor/bin/pint
docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec app php artisan test
```

To check style without changing files (matches what CI will do):

```bash
docker compose exec app ./vendor/bin/pint --test
```

The Larastan config (`phpstan.neon`) and the CI workflow are Sprint 0 deliverables. Confirm the exact commands against them once they exist. Also verify the image still builds:

```bash
docker build -t slotlock:local .
```

### 5.5 Commit and open a PR

```bash
git add -A
git commit -m "SLK-123: short description"
git push -u origin kryss/SLK-123/short-description
```

The README only requires the ticket key in the branch name and the PR title. The `SLK-123: ...` commit message format is a suggested convention, not a stated rule.

Open the PR **into `dev`**, with the ticket key in the title, for example `SLK-123: Add availability calendar query`. Include what changed, how you tested it, and any config or secret changes (and confirm Infisical was updated).

### 5.6 Pass CI and review

Every PR runs:

1. Code style (Laravel Pint)
2. Static analysis (Larastan)
3. Tests against a MongoDB **replica set**, including concurrency tests
4. Docker build

You need one review and a green pipeline before merging.

> **Do not work around CI.** If tests pass locally but fail in CI, suspect environment differences first (replica set state, timing, test DB isolation), not the pipeline.

### 5.7 Environments and deployment

| Branch | Deploys to | Gate |
| --- | --- | --- |
| `dev` | Staging (Render) | Merge after green CI and review |
| `main` | Production (Render) | **Manual approval** after merge |

Typical flow:

1. Your PR merges to `dev`, which auto-deploys to staging.
2. Verify your change on staging using the staging environment's secrets.
3. Promote `dev` to `main` via a PR. Production deploys after manual approval.

> **Definition of Done:** acceptance criteria met, tests passing, reviewed, and **deployed to staging**. A merged PR that has not been verified on staging is not done.

### 5.8 Common pitfalls

- Editing a secret in Render instead of Infisical. The sync is one-way, so the change is lost or drifts.
- Testing on a standalone Mongo container, then seeing transactions fail in CI.
- Doing overlap checks outside the transaction, or without a per-space write conflict.
- Storing local-time datetimes. All stored times are UTC.
- Treating `end` as inclusive. It is exclusive.

## Skills

Reusable agent skills live in `.agents/skills/<name>/SKILL.md`. When a request matches a skill's `description`, the agent loads that `SKILL.md` and follows its instructions.

| Skill | Path | What it does | Trigger |
| --- | --- | --- | --- |
| `create-pr` | `.agents/skills/create-pr/SKILL.md` | Creates a GitHub pull request for the current branch with the `gh` CLI: runs Pint/Larastan/tests/Docker build (normal path), pushes, opens the PR into `dev` (title has the Jira ticket key when the branch has one; docs/ignore-only changes go direct), and reports CI status. Never merges, never pushes to `main` directly. | "create a PR", "open a PR", "raise a PR" |
| `auto-commit` | `.agents/skills/auto-commit/SKILL.md` | Commits the current working-tree changes with a concise message when a task is finished. | "commit", "done", "wrap up", "save progress" |

**Prerequisite:** `gh auth login` once (needs `repo` scope), with `git` installed. See `SETUP.md` for tooling versions.

Notes:

- `.agents/skills/` is the source. `.claude/skills/` is a copy for Claude Code. Change the source, then copy the change to `.claude/skills/` in the same PR.
- `create-pr` is a custom local skill. It is not in `skills-lock.json` on purpose. That file lists installed skills from other projects only (now: `ponytail`).

## Troubleshooting

For MongoDB startup or replica set errors, check container health first with `docker compose ps mongo`. To see the latest probe output, run:

```bash
docker inspect --format '{{json .State.Health}}' "$(docker compose ps -q mongo)"
```

**Destructive reset:** `docker compose down -v` deletes persistent database volumes for this Compose project, including MongoDB documents and replica set metadata. Use it only when intentionally resetting disposable local data.

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| "Transaction numbers are only allowed on a replica set member or mongos" | Standalone `mongod`, or the replica set was never initiated | Check MongoDB health and logs from Phase 2. Confirm `MONGODB_URI` includes `replicaSet=rs0`. |
| Server selection timeout from the app, but `mongosh` from the host works | Replica set member host was set to `localhost:27017` | Check the probe output for the configured member address. The expected address is `mongo:27017`. Preserve the volume if it contains data you need. |
| `rs.status()` says no replset config has been received | Automatic initialization is pending or failed | Check the health probe output for initialization errors. The probe initializes an uninitialized set and reports healthy after the member becomes PRIMARY. |
| Transient transaction or write conflict errors surface as 500s | Missing or incomplete retry loop | Retry transient errors with a bound; map exhaustion to a conflict response |
| "No application encryption key has been specified" | `APP_KEY` missing | `key:generate --show`, store the value in Infisical `dev` or `.env` |
| `infisical run` fails with an auth or project error | Not logged in, or `infisical init` not run | `infisical login`, then `infisical init`; check the environment flag |
| Port already in use (27017, 6379, 1025, 8025) | A local service holds the port | Stop it or change the host port mapping in Compose |
| Concurrency test passes alone, fails in CI | Replica set not initiated in CI, or fixtures not committed for worker processes | Check that the Compose startup step waits for MongoDB health. See the test skeleton notes in Phase 3. |

## Who to ask

The README names no owners. Fill in names when you know them.

| Topic | Ask | Name |
| --- | --- | --- |
| Jira access and sprint scope | Product owner or scrum lead | To fill in |
| Infisical access and secrets | Team lead or admin | To fill in |
| Render and deploy approvals | Whoever approves production deploys | To fill in |
| ADR-008 and booking-lock design review | Lead architect | To fill in |

---

## Quick reference

```bash
# Start / stop
docker compose up -d
docker compose down

# With Infisical secrets
infisical run --env=dev -- docker compose up -d

# App
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
docker compose exec app php artisan test

# Quality
docker compose exec app ./vendor/bin/pint
docker compose exec app ./vendor/bin/phpstan analyse
```

**Day 1 checklist**

- [ ] Tools installed, repo cloned, Infisical `dev` access working (or `.env` created)
- [ ] Stack running; replica set shows `PRIMARY`
- [ ] Tests run locally (or you know which Sprint 0 task blocks them)
- [ ] Read the project plan and ADR index
- [ ] Picked or been assigned your first `SLK-XXX` ticket