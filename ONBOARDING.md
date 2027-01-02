# SlotLock Developer Onboarding & Implementation Guide

*Audience: engineers joining on Day 1. Status: Pre-MVP. You need GitHub repo access, a Jira account in the SlotLock project, and an Infisical invite if you use the shared dev configuration. By the end of Day 1 you should have the stack running, the replica set showing PRIMARY, and your first ticket picked.*

### Phases at a glance

1. [Phase 1: Environment & Prerequisites Setup](#phase-1-environment--prerequisites-setup): tools, repository, secrets
2. [Phase 2: Local Container & Replica Set Initialization](#phase-2-local-container--replica-set-initialization): the stack, replica set, indexes, seed data
3. [Phase 3: Testing & Concurrency Verification](#phase-3-testing--concurrency-verification): the test suite and what a passing concurrency test means
4. [Phase 4: Sprint 0 Execution, the Booking-Lock Spike](#phase-4-sprint-0-execution-the-booking-lock-spike): decisions, transaction design, ADR-008
5. [Supporting setup](#supporting-setup-sprint-0): frontend assets, queue worker, and CI
6. [Phase 5: Day-to-Day Contribution & CI/CD Workflow](#phase-5-day-to-day-contribution--cicd-workflow): tickets, branches, checks, deploys
7. [Skills](#skills): agent skills in `.agents/skills/`
8. [Troubleshooting](#troubleshooting) and [Who to ask](#who-to-ask)

## How to read this guide

SlotLock is **Pre-MVP**. The local stack and its application tests are available. The booking-lock spike and concurrency verification are still Sprint 0 work. Throughout this guide:

- **[EXISTS]** means it is in the repo or documented today (README, `.env.example`). See the [project plan](docs/project-plan.md) for current scope and ADR status.
- **[SPRINT 0]** means you will build, configure, and document it. The examples in the booking-lock sections are design sketches for that work. Update the README when the spike is complete.

> **Core rule of the project:** a space can never be double-booked. The design uses `[start, end)` UTC intervals and calls for a database transaction that serializes concurrent requests per space. Every design choice below protects that guarantee.

### Status at a glance

| Item | State | Notes |
| --- | --- | --- |
| README and project plan | Exists | [Project plan](docs/project-plan.md), restored after SLK-25 |
| ADRs, including ADR-008 | Pending | The booking-lock spike will provide the design and verification for ADR-008. |
| `.env.example` and the Compose wrapper | Exists | See the [configuration contract](docs/configuration.md) for SLK-28 secret-source selection. |
| Local Docker Compose stack | Available | Laravel app and Redis worker with MongoDB, Redis, and Mailpit. |
| Laravel app and `APP_KEY` | Available | Generate or supply one key per environment. |
| Replica set initialization | Automated | The MongoDB health check initializes `rs0` and verifies PRIMARY. |
| Migrations, indexes, and seeders | Available | No tracked application migrations. SLK-20 provides repeatable indexes, deterministic fixtures, and a guarded reset. |
| Frontend, health, and queue smoke | Available | Blade, Alpine.js, Tailwind, Vite, `/health`, and a local `/smoke` route. |
| Application tests | Available | SLK-28 covers transaction commit, rollback, and UTC storage. |
| Booking lock and concurrency verification | Pending | Follow Phases 3 and 4 for the spike requirements. |
| CI pipeline | Implemented | See the [CI job list](docs/ci.md) and the branch coverage in Phase 5. |
| Render staging and production deploys | Confirm with Kristian | Verify the live deployment mapping and approvals before promotion. |

### Names and commands to verify

The app, worker, and local data services are configured in `docker-compose.yml`. Check version and command changes against these files.

| Tool or setting | Check against |
| --- | --- |
| `mongo:8.0.40` image | `docker-compose.yml` |
| `mongodb/laravel-mongodb` package | `composer.json` |
| Infisical flags such as `--env=dev` | `infisical --help` and the Infisical docs |
| `./vendor/bin/phpstan analyse` for Larastan | `phpstan.neon.dist` and the CI workflow |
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
infisical --version   # when using Infisical
```

If anything is missing:

1. Install Docker Desktop (or Docker Engine + the Compose plugin on Linux). Use Compose v2 (`docker compose`, not `docker-compose`).
2. Install Git.
3. Install the Infisical CLI for your OS if you use the shared dev configuration. See [tooling setup](SETUP.md).

The Infisical CLI is optional when you use local values in 1.3. You still need access to the Jira project and the GitHub repo.

### 1.2 Clone the repository

```bash
git clone <repo-url>
cd slotlock
git checkout dev
npm install          # installs Husky hooks; run once per clone
git config commit.template .gitmessage   # optional: load the commit message template
```

Install the `pre-commit` CLI for the Gitleaks hook. Husky invokes the scan in `.pre-commit-config.yaml`. See the [Husky guide](docs/husky.md) for hook setup.

For a one-off local hook issue, see [skipping hooks for one commit](docs/husky.md#skip-hooks-for-one-commit).

Read these before writing code:

1. `README.md`
2. [Project plan](docs/project-plan.md) — scope, architecture, backlog, and risks
3. The [booking-lock spike requirements](#phase-4-sprint-0-execution-the-booking-lock-spike). ADR-008 is pending and will record the spike’s decision and evidence.

<a id="13-configure-environment-variables-for-the-laravel-services-sprint-0"></a>

### 1.3 Configure environment variables for the Laravel services

Choose a secret source before Phase 2. Use the SLK-28 wrapper, `sh scripts/compose.sh` or `./scripts/compose.ps1` on PowerShell, for all Compose commands.

**Option A: Infisical (preferred).** Ask Kristian to add you to the Infisical project with access to the `dev` environment.

```bash
infisical login
infisical init                      # select the SlotLock project (writes .infisical.json)
export SECRETS_SOURCE=infisical INFISICAL_ENV=dev
```

Run the [non-printing dev check](docs/configuration.md#verify-infisical-dev-values) before startup. The wrapper injects secrets into the command’s environment without writing the secret values to disk.

`infisical run` sets variables in the shell that launches Compose, not inside your containers. A container only receives the ones the Compose file passes on (through `environment:`, `env_file:` or `${VAR}` substitution). Containers also read their environment once at start, so after a secret changes in Infisical, recreate them:

```bash
sh scripts/compose.sh up -d --wait
```

**Option B: local values without Infisical.** Use the [shell exports or ignored `.env` fallback](docs/local-setup.md#local-values-without-infisical). For an optional file, create it only if absent and then select the local source:

```bash
test -e .env || (umask 077 && cp .env.example .env)
export SECRETS_SOURCE=env
```

The guard preserves your existing configuration and key. Restrict a new file to your user on Windows.

`.env.example` lists variable names only. Fill in local-safe values yourself. Inside Docker, use the Compose service names as hosts: `MONGODB_URI=mongodb://mongo:27017/slotlock?replicaSet=rs0`, `REDIS_HOST=redis` with `REDIS_PORT=6379`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, and `MAIL_HOST=mailpit` with `MAIL_MAILER=smtp` and `MAIL_PORT=1025`. These names resolve only inside the Compose network. For host clients, use `127.0.0.1:27018` for MongoDB and add `directConnection=true` to the URI. Never paste a production or staging URI, an Infisical token, or a real API key into `.env.example` or documentation. See the full snippet and host note in [local setup](docs/local-setup.md#local-values-without-infisical). Confirm `.env` is git-ignored:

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

<a id="21-start-the-local-data-services-exists"></a>

### 2.1 Start the local stack [EXISTS]

Follow the [local setup steps](docs/local-setup.md#3-run-preflight-and-build) for preflight, port checks, the image build, and application key generation. Once those pass, start the stack and check readiness.

```bash
sh scripts/compose.sh up -d --wait
sh scripts/compose.sh ps
curl -fsS http://127.0.0.1:8000/health
sh scripts/compose.sh exec -T mongo mongosh --quiet --eval 'printjson(rs.status().members.map(m => ({ name: m.name, state: m.stateStr })))'
sh scripts/compose.sh exec -T redis redis-cli ping
```

Expect a single member, `mongo:27017`, in `PRIMARY`, and a Redis response of `PONG`. The MongoDB probe initializes `rs0` when MongoDB reports that the set is uninitialized. For readiness diagnostics, inspect the container health log or use `sh scripts/compose.sh logs mongo`.

The stack uses `mongo:8.0.40`, `redis:7.4.12-alpine`, and `axllent/mailpit:v1.31.0`. The six published ports bind to `127.0.0.1`. See the [README endpoint table](README.md#start-the-local-data-services) for both MongoDB URIs, Mailpit SMTP settings, and the web UI at [http://127.0.0.1:8025](http://127.0.0.1:8025).

### 2.2 Stop the stack

`sh scripts/compose.sh stop` and `sh scripts/compose.sh down` preserve the project-scoped MongoDB volume. Removing the volume with `sh scripts/compose.sh down --volumes` deletes the database and replica set configuration.

<a id="23-remaining-sprint-0-application-tasks-sprint-0"></a>

### 2.3 Set up the local application [EXISTS]

The Laravel services use PHP 8.4, Laravel 13, Node.js 22 LTS, and the MongoDB PHP extension. They use the [SLK-15 app and worker contract](docs/configuration.md) and wait for MongoDB and Redis health. Run migrations against the local instance once it is healthy. Laravel can initialize the migration repository and report that there is nothing to migrate because there are no tracked application migrations.

```bash
sh scripts/compose.sh exec -T app php artisan migrate --no-interaction
```

#### Task D: Create indexes [EXISTS]

```bash
sh scripts/compose.sh exec -T app php artisan slotlock:indexes --no-interaction
```

The [provisional MongoDB index baseline](docs/mongodb-indexes.md) documents each index, its query, and how to inspect it. The booking-lock spike and ADR-008 will revisit the interval indexes.

#### Task E: Seed test data [EXISTS]

```bash
sh scripts/compose.sh exec -T app php artisan db:seed --no-interaction
```

See [local reset and seed](docs/local-setup.md#reset-and-seed) for the fixture dataset, evaluation date, and guarded reset workflow.

<a id="task-f-document-application-startup-sprint-0"></a>

#### Task F: Verify application startup [EXISTS]

Open the app at [http://127.0.0.1:8000](http://127.0.0.1:8000). Run the [local smoke test](docs/local-setup.md#run-the-smoke-test) and confirm the worker delivers the email to Mailpit. For the complete walkthrough and evidence, see the [isolated setup](docs/local-setup.md#isolated-fresh-clone-check) and [SLK-21 report](docs/clean-machine-check.md).

---

## Phase 3: Testing & Concurrency Verification

### 3.1 Run the suite

```bash
sh scripts/compose.sh exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test
```

Useful variations:

```bash
sh scripts/compose.sh exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test --filter=MongoTransaction
sh scripts/compose.sh exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test --stop-on-failure
```

> **Test database isolation:** use a separate database (for example `slotlock_test`) on the same replica set. Never point tests at the dev database, and never use an in-memory or standalone Mongo substitute. Transactions would not behave the same way.

### 3.2 What the concurrency tests must do

The SLK-28 tests above prove transaction commit, rollback, and UTC storage. The pending booking-lock suite must fire parallel booking requests at the same space and time and assert **exactly one succeeds**. A Pest test must create that contention deliberately:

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

This planned Pest test uses Laravel’s `Concurrency` facade. `Space`, `Booking`, `CreateBooking` and `SlotUnavailable` are placeholder names. Adapt them to the real code.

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
4. It passes **repeatedly**. Once the concurrency suite exists, run it a number of times:

```bash
for i in $(seq 1 20); do
  sh scripts/compose.sh exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test --filter=Concurrency || exit 1
done
```

> **Flaky concurrency tests are bugs, not noise.** A test that passes 19 times out of 20 means the locking design has a race. Do not retry-until-green, and do not merge. Require these tests before merging the booking-lock implementation.

---

## Phase 4: Sprint 0 Execution, the Booking-Lock Spike

**Goal:** prove a design that guarantees no overlapping bookings per space, then record it in **ADR-008**.

> **Why this is subtle:** MongoDB transactions use snapshot isolation. Two transactions can each read "no overlap" from their own snapshot and each insert a new document into different locations. Nothing conflicts, so both commit. A plain *check overlap, then insert* inside a transaction is **not** enough. You need something that forces concurrent transactions for the same space to conflict.

### 4.1 Decisions to settle before coding

These product and design choices change the lock design and the data model. The [SLK-24 decisions](docs/project-plan.md#61-slk-24--booking-policy-decisions) settle the first five items. Record the remaining lock decision and evidence in ADR-008.

1. **Do pending bookings hold the slot?** An approved or unexpired pending booking holds the slot. Pending expiry is capped at the booking start.
2. **What interval does a daily booking occupy?** The space’s configured local operating hours, converted to UTC.
3. **Which timezone does a space use?** Store an IANA timezone per space and convert at the edges. Reject nonexistent times and resolve ambiguous times explicitly.
4. **How do buffers combine?** Use the maximum applicable after/before buffer between adjacent bookings.
5. **Can a blocked period be created over an existing booking?** Resolve any overlapping approved booking or unexpired pending booking through the authorized workflow first.
6. **Which lock approach wins?** Decide from the spike evidence (see 4.4).

### 4.2 The spike in six steps

1. Confirm the SLK-24 policy decisions in 4.1.
2. Build the booking model and review the provisional indexes from Phase 2, Task D.
3. Prototype `CreateBooking` with the lock-document approach (Option 1 in 4.4) and evaluate the alternatives.
4. Write the boundary unit tests and the concurrency suite from Phase 3.
5. Run it at 10, 25 and 50 parallel workers, 50 or more repetitions each, on the local replica set and then on an approved isolated Atlas test cluster. Atlas validation belongs to the future booking-lock spike.
6. Write ADR-008, update the README section on double-booking, and run the suite in CI.

### 4.3 Transaction sketch

This design sketch illustrates one serialization candidate. `hasBlockingConflict` represents the overlap and buffer checks from 4.4. The spike and ADR-008 will settle the query, storage representation, and MongoDB retry handling.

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

                // 2. Apply SLK-24 blocking statuses, periods, and maximum adjacent buffers.
                $clash = hasBlockingConflict($space, $startUtc, $endUtc);

                if ($clash) {
                    throw new SlotUnavailable();   // business conflict: never retried
                }

                // 3. Insert. Reference code has a unique index; retry on duplicate key.
                return Booking::create([
                    'space_id'        => $spaceId,
                    'start_utc'       => $startUtc,
                    'end_utc'         => $endUtc,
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
- [ ] Verify that approved and unexpired pending bookings block the slot, as defined in SLK-24.

**Overlap rule**

For a new interval `[S, E)`, raw overlap with a blocking booking or blocked period `[s, e)` occurs when:

```
s < E  AND  e > S
```

- [ ] For adjacent bookings, require a gap of at least the maximum of the earlier booking’s after-buffer and the later booking’s before-buffer.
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
- [ ] Return a slot conflict when overlap is confirmed. Return a retryable busy response when retries are exhausted.
- [ ] Keep transactions short: no HTTP calls, emails, or queue dispatches inside them. Dispatch after commit.
- [ ] Generate the booking `reference_code` safely, with a unique index and retry on duplicate key.

**Validation**

- [ ] Run all scenarios from Phase 3.3 with 10, 25, and 50 parallel workers.
- [ ] Repeat each run 50 or more times and confirm zero double-bookings.
- [ ] Measure p50/p95 latency and retry rates under contention on a single space, and confirm unrelated spaces are not slowed.
- [ ] Test against an **approved isolated Atlas test cluster** (or a closely matching replica set) in addition to the local single-node replica set.
- [ ] Confirm behavior when the primary steps down or a transaction aborts mid-flight.

**Exit criteria and ADR-008**

- [ ] Finalize ADR-008 with: context, options considered, the chosen approach, the evidence (test counts, latency, failure modes), consequences, and known limits. (ADR folder is planned, not in this repo yet.)
- [ ] Update the README section "How double-booking is prevented" so it no longer says the design is pending.
- [ ] Ensure the concurrency suite runs in CI against a MongoDB replica set.
- [ ] Get the ADR reviewed before building MVP booking features on top of it.

---

<a id="supporting-setup-sprint-0"></a>

## Supporting setup

### Frontend assets (Blade, Alpine.js, Tailwind)

Laravel uses Vite with Node 22. The Docker build installs npm dependencies and builds the Blade, Alpine.js, and Tailwind assets. Use the [sample page](http://127.0.0.1:8000/sample) for a local check.

```bash
sh scripts/compose.sh exec app npm run dev     # Vite dev server on port 5173
sh scripts/compose.sh exec app npm run build   # production assets, also run in the Docker build
```

### Queue worker (Redis)

The Compose `worker` service runs `php artisan queue:work` using the Redis connection from the [configuration contract](docs/configuration.md). Use [the local smoke test](docs/local-setup.md#run-the-smoke-test) to verify the job reaches Mailpit.

Notifications triggered by a booking must be dispatched after the booking transaction commits.

<a id="ci-workflow-sketch"></a>

### CI workflow

The [implemented CI workflow](.github/workflows/ci.yml) runs on PRs targeting `dev` and `main` and on pushes to those branches. The `CI status` job aggregates shell quality, Gitleaks, configuration and commit checks, Pint, Larastan, Pest with MongoDB `rs0` and Redis, Docker build, and dependency audits. The [PR base check](.github/workflows/pr-base-check.yml) also runs on PRs targeting `staging`. See [CI](docs/ci.md) for the job details.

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
sh scripts/compose.sh exec -T app composer run lint:fix
sh scripts/compose.sh exec -T app composer run analyse
sh scripts/compose.sh exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test
```

To check style without changing files (matches what CI will do):

```bash
sh scripts/compose.sh exec -T app composer run lint
```

Larastan uses level 5 in `phpstan.neon.dist`. Also verify the image still builds:

```bash
docker build -t slotlock:local .
```

### 5.5 Commit and open a PR

```bash
git add -- path/to/changed-file
git commit -m "feat(SLK-123): short description"
git push -u origin kryss/SLK-123/short-description
```

Use Conventional Commits. Husky checks for the branch’s Jira key in the commit message and limits the subject to 74 characters. See the [Husky guide](docs/husky.md).

Open the PR **into `dev`**, with the ticket key in the title, for example `SLK-123: Add availability calendar query`. Include what changed, how you tested it, and any config or secret changes. When adding a variable, confirm the corresponding Infisical values were provisioned.

### 5.6 Pass CI and review

Full CI on `dev` and `main` includes:

1. Code style (Laravel Pint)
2. Static analysis (Larastan)
3. Pest against a MongoDB **replica set** and Redis
4. Docker build
5. Shell, configuration, commit, secret, and dependency checks

Wait for the required review and green checks before merging. The PR base check also covers `staging`. Verify the live branch-protection requirements and the applicable workflow runs for each promotion.

> **Do not work around CI.** If tests pass locally but fail in CI, suspect environment differences first (replica set state, timing, test DB isolation), not the pipeline.

### 5.7 Environments and deployment

| Branch | Purpose | Gate |
| --- | --- | --- |
| `dev` | Canonical integration branch | Feature PR review and green CI |
| `staging` | Staging verification | Promotion PR from `dev` |
| `main` | Production release | Promotion PR from `staging` after explicit approval |

Typical flow:

1. Your feature PR merges into `dev` after review and CI.
2. Review all included changes and open a promotion PR from `dev` to `staging`. Verify staging readiness and applicable checks with Kristian.
3. After explicit approval, open a promotion PR from `staging` to `main`. Confirm Render’s deployment mapping and approvals with Kristian.

> **Definition of Done:** acceptance criteria met, tests passing, reviewed, and deployed to and verified on staging when applicable.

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
| `create-pr` | `.agents/skills/create-pr/SKILL.md` | Creates a GitHub pull request for the current branch with the `gh` CLI: runs Pint/Larastan/tests/Docker build (normal path), pushes, opens the PR into `dev` (title has the Jira ticket key when the branch has one; docs/ignore-only changes can use the PR fast path), and reports CI status. Never merges, never pushes to `main` directly. | "create a PR", "open a PR", "raise a PR" |
| `auto-commit` | `.agents/skills/auto-commit/SKILL.md` | Commits the current working-tree changes with a concise message when a task is finished. | "commit", "done", "wrap up", "save progress" |

**Prerequisite:** `gh auth login` once (needs `repo` scope), with `git` installed. See `SETUP.md` for tooling versions.

Notes:

- `.agents/skills/` is the source. `.claude/skills/<name>` is a symlink to `../../.agents/skills/<name>`, so edits to the source are visible in both places. Do not replace the symlink with a real directory.
- `create-pr` is a custom local skill. It is not in `skills-lock.json` on purpose. That file lists installed skills from other projects only (now: `ponytail`).

## Troubleshooting

For MongoDB startup or replica set errors, check container health first with `sh scripts/compose.sh ps mongo`. To see the latest probe output, run:

```bash
docker inspect --format '{{json .State.Health}}' "$(sh scripts/compose.sh ps -q mongo)"
```

**Destructive reset:** `sh scripts/compose.sh down --volumes` deletes persistent database volumes for this Compose project, including MongoDB documents and replica set metadata. Use it only when intentionally resetting disposable local data.

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| "Transaction numbers are only allowed on a replica set member or mongos" | Standalone `mongod`, or the replica set was never initiated | Check MongoDB health and logs from Phase 2. Confirm `MONGODB_URI` includes `replicaSet=rs0`. |
| Server selection timeout from the app, but `mongosh` from the host works | Replica set member host was set to `localhost:27017` | Check the probe output for the configured member address. The expected address is `mongo:27017`. Preserve the volume if it contains data you need. |
| `rs.status()` says no replset config has been received | Automatic initialization is pending or failed | Check the health probe output for initialization errors. The probe initializes an uninitialized set and reports healthy after the member becomes PRIMARY. |
| Transient transaction or write conflict errors surface as 500s | Missing or incomplete retry loop | In the future booking flow, retry transient errors with a bound and return a retryable busy response on exhaustion. |
| "No application encryption key has been specified" | `APP_KEY` missing | Follow [local key generation](docs/local-setup.md#generate-the-local-application-key). |
| `infisical run` fails with an auth or project error | Not logged in, or `infisical init` not run | `infisical login`, then `infisical init`; check the environment flag |
| Port already in use (27018, 6379, 1025, 8025, 8000, 5173) | A local service holds the port | Use the [port checks](docs/local-setup.md#3-run-preflight-and-build). For isolated verification, choose a separate host or VM if the ports are occupied. |
| Concurrency test passes alone, fails in CI | Replica set not initiated in CI, or fixtures not committed for worker processes | For the future concurrency suite, verify PRIMARY readiness and see the shared-fixture notes in Phase 3. |

## Who to ask

| Topic | Ask | Name |
| --- | --- | --- |
| Jira access and sprint scope | Product owner or scrum lead | Kristian |
| Infisical access and secrets | Team lead or admin | Kristian |
| Render and deploy approvals | Whoever approves production deploys | Kristian |
| ADR-008 and booking-lock design review | Lead architect | Kristian |

---

## Quick reference

```bash
# Start / stop (after local configuration, preflight, build, and key setup)
sh scripts/compose.sh up -d --wait
sh scripts/compose.sh down

# With Infisical secrets
SECRETS_SOURCE=infisical INFISICAL_ENV=dev sh scripts/compose.sh up -d --wait

# App
sh scripts/compose.sh exec -T app php artisan slotlock:indexes --no-interaction
sh scripts/compose.sh exec -T app php artisan db:seed --no-interaction
sh scripts/compose.sh exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test

# Quality
sh scripts/compose.sh exec -T app composer run lint
sh scripts/compose.sh exec -T app composer run analyse
```

**Day 1 checklist**

- [ ] Tools installed, repo cloned, and Infisical `dev` or local configuration selected
- [ ] Stack running; replica set shows `PRIMARY`
- [ ] Health and Mailpit smoke checks passed, and tests run against `slotlock_test`
- [ ] Read the project plan and know where to find the ADR-008 spike requirements
- [ ] Picked or been assigned your first `SLK-XXX` ticket
