# SLK-23 Queue Worker, Health Check and Smoke Test Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Run a queue worker from Compose, expose a safe public health endpoint for app/MongoDB/Redis, and add an end-to-end smoke route plus tests, without adding booking write code.

**Architecture:** Add a `HealthController` returning fixed status keys only, a `/smoke` route that reads MongoDB and dispatches a queued `SendSmokeEmail` job, and a Compose `worker` service plus an app health check. Reuse existing MongoDB/Redis/Mail config; no new env vars.

**Tech Stack:** PHP 8.4, Laravel 13, Pest, Docker Compose, MongoDB, Redis, Mailpit.

**Spec:** SLK-23 ticket (acceptance criteria in user request). Blocked by SLK-18 (app scaffold/container). SLK-15 configuration contract. SLK-30 CI (mongo rs0 + Redis).

## Global Constraints

- PHP 8.4, Laravel 13, Node.js 22 LTS.
- Health response body contains only status values: keys `app`, `mongodb`, `redis`; values `ok` or `down`. No hostnames, connection strings, credentials, or raw error text.
- Health endpoint is public (no auth) and returns HTTP 200 when all healthy, 503 otherwise.
- Compose `app` health check uses `/health`.
- Worker uses the default queue connection (Redis in runtime, sync in tests via phpunit.xml).
- No booking models, controllers, or writes are added.
- No new environment variables; therefore no `.env.example` or Infisical changes.
- Tests use the existing `slotlock_test` database guard and forced drivers.

## Pushback (ponytail ultra)

- Smoke uses a read (`User::count()`) rather than a write, to avoid a smoke collection and data accumulation. Acceptance allows read or write.
- No automated Mailpit assertion in Pest; `Mail::fake()` covers the email path. Mailpit delivery is verified manually/local via Compose.
- No curl in the image; the Compose health check uses PHP `get_headers`.
- Added `pcntl`/`posix` to the Dockerfile for graceful worker shutdown on restart.
- Did not update README; routes and health endpoint are self-documenting.
- No scheduler service; only the worker is required by this ticket.

## Review Focus

- Health response leaking hostnames or exception text. (Task 1)
- Compose health check pointing at the wrong path/port, so `app` never becomes healthy. (Task 4)
- Worker not processing jobs because the queue connection is not Redis at runtime. (Task 2, Task 4)
- Sync queue in tests hiding Redis-only failures; production uses Redis. Code must use the default connection, not force sync. (Task 2)
- Missing `pcntl` causing unclean worker restarts. (Task 4)

---

### Task 1: Health endpoint

**Files:**
- Create: `app/Http/Controllers/HealthController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/HealthTest.php`

**Interfaces:**
- Consumes: `config('database.connections.mongodb')`, `Redis` facade.
- Produces: `GET /health` -> JSON `{"app":"ok|down","mongodb":"ok|down","redis":"ok|down"}` with HTTP 200/503.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/HealthTest.php`:
```php
<?php

it('reports app, mongodb and redis status', function () {
    $this->get('/health')
        ->assertOk()
        ->assertJson(['app' => 'ok', 'mongodb' => 'ok', 'redis' => 'ok']);
});

it('health response contains only status values', function () {
    $data = $this->get('/health')->json();

    expect(array_keys($data))->toBe(['app', 'mongodb', 'redis']);

    foreach ($data as $value) {
        expect($value)->toBeIn(['ok', 'down']);
    }
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=Health`
Expected: FAIL (route not defined).

- [ ] **Step 3: Implement `HealthController`**

Create `app/Http/Controllers/HealthController.php`:
```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class HealthController
{
    public function __invoke(): JsonResponse
    {
        $status = [
            'app' => 'ok',
            'mongodb' => $this->mongoStatus(),
            'redis' => $this->redisStatus(),
        ];

        $healthy = ! in_array('down', $status, true);

        return response()->json($status, $healthy ? 200 : 503);
    }

    private function mongoStatus(): string
    {
        try {
            DB::connection('mongodb')->getCollection('_health')->countDocuments([]);

            return 'ok';
        } catch (\Throwable) {
            return 'down';
        }
    }

    private function redisStatus(): string
    {
        try {
            Redis::ping();

            return 'ok';
        } catch (\Throwable) {
            return 'down';
        }
    }
}
```

- [ ] **Step 4: Register the route**

In `routes/web.php`, add:
```php
use App\Http\Controllers\HealthController;

Route::get('/health', HealthController::class);
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test --filter=Health`
Expected: PASS (requires MongoDB and Redis reachable).

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/HealthController.php routes/web.php tests/Feature/HealthTest.php
git commit -m "SLK-23: add public health endpoint for app, mongodb and redis"
```

---

### Task 2: Smoke route, queued job, and email

**Files:**
- Create: `app/Jobs/SendSmokeEmail.php`
- Create: `app/Mail/SmokeEmail.php`
- Create: `resources/views/emails/smoke.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/SmokeTest.php`

**Interfaces:**
- Consumes: `App\Models\User` (read), `Mail` facade, default queue connection.
- Produces: `GET /smoke` -> JSON `{"status":"ok"}`; dispatches `SendSmokeEmail` to the default queue; job sends `SmokeEmail`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/SmokeTest.php`:
```php
<?php

use App\Mail\SmokeEmail;
use Illuminate\Support\Facades\Mail;

it('smoke route reads mongo and queues an email', function () {
    Mail::fake();

    $this->get('/smoke')->assertOk();

    Mail::assertSent(SmokeEmail::class);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=Smoke`
Expected: FAIL (route not defined).

- [ ] **Step 3: Create the mailable**

Create `app/Mail/SmokeEmail.php`:
```php
<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SmokeEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'SlotLock smoke test');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.smoke');
    }
}
```

Create `resources/views/emails/smoke.blade.php`:
```blade
SlotLock smoke test email.
```

- [ ] **Step 4: Create the queued job**

Create `app/Jobs/SendSmokeEmail.php`:
```php
<?php

namespace App\Jobs;

use App\Mail\SmokeEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendSmokeEmail implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Mail::to(config('mail.from.address'))->send(new SmokeEmail());
    }
}
```

- [ ] **Step 5: Register the route**

In `routes/web.php`, add:
```php
use App\Jobs\SendSmokeEmail;
use App\Models\User;

Route::get('/smoke', function () {
    User::count();

    SendSmokeEmail::dispatch();

    return response()->json(['status' => 'ok']);
});
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=Smoke`
Expected: PASS (sync queue runs the job inline; `Mail::fake()` captures it).

- [ ] **Step 7: Commit**

```bash
git add app/Jobs/SendSmokeEmail.php app/Mail/SmokeEmail.php resources/views/emails/smoke.blade.php routes/web.php tests/Feature/SmokeTest.php
git commit -m "SLK-23: add smoke route that reads mongo and queues an email"
```

---

### Task 3: Dockerfile graceful worker shutdown

**Files:**
- Modify: `Dockerfile`

**Interfaces:**
- Produces: image with `pcntl` and `posix` enabled so `queue:work` handles SIGTERM cleanly.

- [ ] **Step 1: Add pcntl/posix install**

In `Dockerfile`, after the `pecl install mongodb redis` line block, add:
```dockerfile
RUN docker-php-ext-install pcntl posix
```

- [ ] **Step 2: Verify build**

Run: `docker compose build app`
Expected: build succeeds.

- [ ] **Step 3: Commit**

```bash
git add Dockerfile
git commit -m "SLK-23: enable pcntl and posix for graceful queue worker shutdown"
```

---

### Task 4: Compose worker service and app health check

**Files:**
- Modify: `docker-compose.yml`

**Interfaces:**
- Consumes: `*slotlock-environment` anchor, existing mongo/redis health checks.
- Produces: `worker` service running `queue:work`; `app` service with a `/health` health check and `restart` not required.

- [ ] **Step 1: Add app health check**

Under the `app` service in `docker-compose.yml`, add:
```yaml
    healthcheck:
      test: ["CMD", "php", "-r", "exit(str_contains((@get_headers('http://127.0.0.1:8000/health') ?: [''])[0], '200') ? 0 : 1);"]
      interval: 10s
      timeout: 5s
      retries: 5
      start_period: 10s
```

- [ ] **Step 2: Add worker service**

Add to `docker-compose.yml`:
```yaml
  worker:
    build: .
    command: ["php", "artisan", "queue:work", "--sleep=3", "--tries=3", "--max-time=3600"]
    restart: unless-stopped
    environment: *slotlock-environment
    depends_on:
      mongo:
        condition: service_healthy
      redis:
        condition: service_healthy
```

- [ ] **Step 3: Validate compose config**

Run: `docker compose config --quiet`
Expected: exit 0.

- [ ] **Step 4: Commit**

```bash
git add docker-compose.yml
git commit -m "SLK-23: add worker service and app health check in compose"
```

---

### Task 5: End-to-end verification

**Files:**
- None (verification only).

- [ ] **Step 1: Start the stack**

Run: `docker compose up -d --wait --build`
Expected: `app` and `worker` running; `docker compose ps` shows `app` healthy.

- [ ] **Step 2: Check health endpoint**

Run: `curl -s http://127.0.0.1:8000/health`
Expected: `{"app":"ok","mongodb":"ok","redis":"ok"}`.

- [ ] **Step 3: Trigger smoke route**

Run: `curl -s http://127.0.0.1:8000/smoke`
Expected: `{"status":"ok"}`.

- [ ] **Step 4: Confirm email in Mailpit**

Run: `curl -s http://127.0.0.1:8025/api/v1/messages | head -c 200`
Expected: at least one message with subject "SlotLock smoke test".

If the worker has not processed the job yet, run once:
Run: `docker compose exec app php artisan queue:work --once --sleep=1`
Then repeat the Mailpit check.

- [ ] **Step 5: Verify worker restarts cleanly**

Run: `docker compose restart worker && docker compose ps`
Expected: worker returns to running state without errors in `docker compose logs worker`.

- [ ] **Step 6: Run Pest (container and CI)**

Run: `docker compose exec app php artisan test`
Expected: all tests pass, including `HealthTest` and `SmokeTest`.

CI note: the existing `tests` job already runs Pest against MongoDB rs0 and Redis; no CI workflow change is needed. The smoke test runs there with the sync queue and array mailer.

---

## Self-review notes

- Spec coverage: worker service (Task 4), health endpoint + compose health check (Task 1, Task 4), safe status-only response (Task 1), smoke route + email (Task 2), container + CI test (Task 5 / existing CI), no booking code (all tasks).
- Type consistency: queue connection uses the default everywhere; no hardcoded `redis`/`sync` in application code.
- Review Focus items each map to a task and are pinned by tests or verification steps.
- Proportion: four implementation tasks plus verification; no speculative services or abstractions.
