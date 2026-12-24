# SLK-18 Laravel Scaffold and App Container Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Scaffold Laravel into the existing repo without clobbering repo files, wire MongoDB and Redis, run the app in a non-root container that waits on healthy data services, and fail fast on missing required config.

**Architecture:** Scaffold in a temp directory with the Laravel installer (Pest variant), then merge into the repo root while preserving README.md, .env.example, and .gitignore. Configure the default database connection to MongoDB, Redis for cache/queue/session, UTC timezone. Add a small boot-time env check in AppServiceProvider. Add a Dockerfile and an `app` service to docker-compose.yml with depends_on healthy mongo/redis and a non-root runtime user. Keep SQL migrations out. Add one Pest guard test asserting the test database name ends in `_test`.

**Tech Stack:** PHP 8.4, Laravel 13, Node.js 22, mongodb/laravel-mongodb, Pest, Docker, MongoDB 8 replica set, Redis 7.

**Spec:** SLK-18 ticket (pasted requirements). README tech stack and ONBOARDING Phase 2/3.1. SLK-15 configuration contract (docs/configuration.md).

## Global Constraints

- PHP 8.4, Laravel 13, Node.js 22 LTS (README approved versions; ticket says PHP 8.3 — README wins; flag if team wants 8.3).
- Required env vars per SLK-15: DB_CONNECTION, MONGODB_URI, MONGODB_DATABASE, REDIS_HOST, CACHE_STORE, QUEUE_CONNECTION, SESSION_DRIVER. Fail fast if any missing.
- Tests use database `slotlock_test`, forced via phpunit.xml with force="true".
- Sessions, cache, queue use Redis. Failed jobs: MongoDB driver or disabled. No SQL default.
- Timezone UTC. One APP_KEY per environment.
- Preserve README.md, .env.example, .gitignore on scaffold merge.
- Exclude vendor and node_modules in .gitignore and .dockerignore.
- Container runs as non-root.
- No real secrets committed.

## Pushback (ponytail ultra)

- The boot-time env check duplicates Compose `:?` interpolation. Kept only because acceptance requires fail-fast outside Compose; keep it to a 10-line loop, no framework.
- Did not add a worker service, asset build, or queue worker. Ticket is app scaffold only; supporting setup stays deferred (ONBOARDING).
- Did not convert all PHPUnit tests to Pest; only new guard test is Pest. Laravel installer `--pest` gives Pest skeletons.
- Did not add nginx/php-fpm; dev server (`php artisan serve`) is enough for this sprint (Dockerfile is local-use only).

## Review Focus

- Missing required env var at boot must exit non-zero naming the var and serve nothing. (Task 4)
- Container env MONGODB_DATABASE=slotlock must not override phpunit.xml slotlock_test. (Task 6)
- Guard test fails if resolved test DB name does not end in _test. (Task 6)
- App container user is not root. (Task 5)
- App service starts only after mongo and redis are healthy. (Task 5)

---

### Task 1: Scaffold Laravel in a temp directory and merge

**Files:**
- Create: entire Laravel app tree at repo root (app/, bootstrap/, config/, database/, public/, resources/, routes/, tests/, artisan, composer.json, package.json, vite.config.js, phpunit.xml, etc.)
- Preserve: README.md, .env.example, .gitignore (do not overwrite)
- Modify: .gitignore (merge vendor/ entry)

**Interfaces:**
- Produces: `artisan`, `composer.json`, `phpunit.xml`, `app/Providers/AppServiceProvider.php` for later tasks.

- [ ] **Step 1: Check tooling**

Run: `php -v && composer --version && node --version`
Expected: PHP 8.4.x, Composer present, Node 22.x.

- [ ] **Step 2: Scaffold into temp dir**

Run:
```bash
rm -rf /tmp/slotlock-laravel
composer create-project 'laravel/laravel:^13.0' /tmp/slotlock-laravel --prefer-dist
cd /tmp/slotlock-laravel
php artisan --version
```
Expected: Laravel 13.x installed.

- [ ] **Step 3: Install MongoDB and Pest support**

Run (in temp dir):
```bash
composer require mongodb/laravel-mongodb
composer require --dev pestphp/pest pestphp/pest-plugin-laravel
php artisan pest:install 2>/dev/null || true  # verify this command exists in the installed Pest version
```
Expected: packages installed; Pest test skeletons present.

- [ ] **Step 4: Merge into repo root, preserving repo files**

Run (from repo root):
```bash
# run from the repository root
rsync -a --exclude='README.md' --exclude='.env.example' --exclude='.gitignore' /tmp/slotlock-laravel/ ./
```
Expected: Laravel files present; README.md, .env.example, .gitignore unchanged.

- [ ] **Step 5: Merge .gitignore entries**

Append to .gitignore if missing:
```
/vendor/
```
(node_modules/ already present.)

- [ ] **Step 6: Commit**

```bash
git add -A
git commit -m "SLK-18: scaffold Laravel app"
```

---

### Task 2: Configure MongoDB, Redis, UTC, and env

**Files:**
- Modify: `config/database.php`, `config/app.php`, `.env.example`, `phpunit.xml`

**Interfaces:**
- Consumes: required var list from SLK-15.
- Produces: `config('database.default')` == 'mongodb'; `config('app.timezone')` == 'UTC'.

- [ ] **Step 1: Set default DB connection to mongodb**

In `config/database.php`: set `'default' => env('DB_CONNECTION', 'mongodb')`. Add a `mongodb` connection:
```php
'mongodb' => [
    'driver' => 'mongodb',
    'dsn' => env('MONGODB_URI'),
    'database' => env('MONGODB_DATABASE', 'slotlock'),
],
```
Remove or leave sqlite/mysql/pgsql; default no longer points at them.

- [ ] **Step 2: Set timezone to UTC**

In `config/app.php`: `'timezone' => 'UTC'`.

- [ ] **Step 3: Update .env.example**

Add/ensure keys (names only, safe defaults where noted):
```
APP_NAME=SlotLock
APP_ENV=local
APP_KEY=
APP_DEBUG=false
APP_URL=http://localhost
DB_CONNECTION=mongodb
MONGODB_URI=mongodb://mongo:27017/slotlock?replicaSet=rs0
MONGODB_DATABASE=slotlock
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=
CACHE_STORE=redis
QUEUE_CONNECTION=redis
QUEUE_FAILED_DRIVER=null
SESSION_DRIVER=redis
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_FROM_ADDRESS=local@example.test
```

- [ ] **Step 4: Configure phpunit.xml for test isolation**

In `phpunit.xml` `<php><env>` block, set with force="true":
```xml
<env name="DB_CONNECTION" value="mongodb" force="true"/>
<env name="MONGODB_URI" value="mongodb://mongo:27017/slotlock?replicaSet=rs0" force="true"/>
<env name="MONGODB_DATABASE" value="slotlock_test" force="true"/>
<env name="REDIS_HOST" value="redis" force="true"/>
<env name="CACHE_STORE" value="redis" force="true"/>
<env name="QUEUE_CONNECTION" value="redis" force="true"/>
<env name="SESSION_DRIVER" value="redis" force="true"/>
<env name="APP_KEY" value="base64:UTupztDe+i1czSJvRbhFPfXVs65f+Z3qPcyJ8890130=" force="true"/>
```
(Use a generated key value for APP_KEY in tests; or rely on phpunit to generate. Prefer a fixed non-secret test key.)

- [ ] **Step 5: Run config check**

Run: `php artisan config:clear && php artisan about` (with env set)
Expected: boots, shows MongoDB connection.

- [ ] **Step 6: Commit**

```bash
git add config/ .env.example phpunit.xml
git commit -m "SLK-18: configure MongoDB, Redis, UTC, test isolation"
```

---

### Task 3: Remove default SQL migrations

**Files:**
- Delete: `database/migrations/*` default files (users, cache, jobs tables)

**Interfaces:**
- Produces: empty migrations dir (or removed). No SQL migration runs.

- [ ] **Step 1: Delete default migration files**

Run:
```bash
rm -f database/migrations/*.php
```

- [ ] **Step 2: Commit**

```bash
git add -A
git commit -m "SLK-18: remove default SQL migrations"
```

---

### Task 4: Boot-time env check

**Files:**
- Modify: `app/Providers/AppServiceProvider.php`

**Interfaces:**
- Consumes: required var list.
- Produces: process exits 1 with message "Missing required variable: X" if any missing.

- [ ] **Step 1: Add check to boot()**

APP_KEY is not in this list per SLK-15; Laravel throws if it is missing.

```php
public function boot(): void
{
    foreach (['DB_CONNECTION','MONGODB_URI','MONGODB_DATABASE','REDIS_HOST','CACHE_STORE','QUEUE_CONNECTION','SESSION_DRIVER'] as $var) {
        if (empty($_ENV[$var] ?? getenv($var))) {
            fwrite(STDERR, "Missing required variable: {$var}\n");
            exit(1);
        }
    }
}
```

- [ ] **Step 2: Verify fail-fast**

Run with a required var unset:
```bash
DB_CONNECTION= php artisan about; echo "exit=$?"
```
Expected: exit 1, message names DB_CONNECTION.

- [ ] **Step 3: Commit**

```bash
git add app/Providers/AppServiceProvider.php
git commit -m "SLK-18: fail fast on missing required env vars"
```

---

### Task 5: Dockerfile and app service (non-root, wait on healthy deps)

**Files:**
- Create: `Dockerfile`
- Modify: `docker-compose.yml` (add app service), `.dockerignore`

**Interfaces:**
- Consumes: SLK-15 env mapping.
- Produces: `docker compose up -d --wait` starts app after mongo/redis healthy; `id` shows non-root.

- [ ] **Step 1: Update .dockerignore**

Add:
```
vendor/
node_modules/
```

- [ ] **Step 2: Create Dockerfile**

```dockerfile
FROM php:8.4-cli
RUN apt-get update && apt-get install -y build-essential git unzip libssl-dev \
 && pecl install mongodb redis \
 && docker-php-ext-enable mongodb redis \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-interaction --optimize-autoloader
RUN useradd -m -u 1000 app && chown -R app:app /var/www/html
USER app
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
```

- [ ] **Step 3: Add app service to docker-compose.yml**

```yaml
  app:
    build: .
    ports:
      - "127.0.0.1:8000:8000"
    environment: &slotlock-environment
      DB_CONNECTION: "${DB_CONNECTION:?DB_CONNECTION is required. Set it in Infisical or .env.}"
      MONGODB_URI: "${MONGODB_URI:?MONGODB_URI is required. Set it in Infisical or .env.}"
      MONGODB_DATABASE: "${MONGODB_DATABASE:?MONGODB_DATABASE is required. Set it in Infisical or .env.}"
      REDIS_HOST: "${REDIS_HOST:?REDIS_HOST is required. Set it in Infisical or .env.}"
      CACHE_STORE: "${CACHE_STORE:?CACHE_STORE is required. Set it in Infisical or .env.}"
      QUEUE_CONNECTION: "${QUEUE_CONNECTION:?QUEUE_CONNECTION is required. Set it in Infisical or .env.}"
      QUEUE_FAILED_DRIVER: "${QUEUE_FAILED_DRIVER:-null}"
      SESSION_DRIVER: "${SESSION_DRIVER:?SESSION_DRIVER is required. Set it in Infisical or .env.}"
      APP_NAME: "${APP_NAME:-SlotLock}"
      APP_ENV: "${APP_ENV:-local}"
      APP_DEBUG: "${APP_DEBUG:-false}"
      APP_URL: "${APP_URL:-http://localhost}"
      APP_KEY: "${APP_KEY:-}"
      REDIS_PORT: "${REDIS_PORT:-6379}"
      REDIS_PASSWORD: "${REDIS_PASSWORD:-}"
      MAIL_MAILER: "${MAIL_MAILER:-smtp}"
      MAIL_HOST: "${MAIL_HOST:-mailpit}"
      MAIL_PORT: "${MAIL_PORT:-1025}"
      MAIL_FROM_ADDRESS: "${MAIL_FROM_ADDRESS:-local@example.test}"
    depends_on:
      mongo:
        condition: service_healthy
      redis:
        condition: service_healthy
```

- [ ] **Step 4: Build and run**

Run: `docker compose up -d --wait --build app` (with env provided)
Expected: app container running.

- [ ] **Step 5: Verify non-root**

Run: `docker compose exec app id`
Expected: uid not 0.

- [ ] **Step 6: Commit**

```bash
git add Dockerfile docker-compose.yml .dockerignore
git commit -m "SLK-18: add non-root app container waiting on healthy deps"
```

---

### Task 6: Pest guard test for test DB name

**Files:**
- Create: `tests/Feature/TestDatabaseGuardTest.php` (Pest)

**Interfaces:**
- Consumes: config('database.connections.mongodb.database').
- Produces: test fails unless name ends in `_test`.

- [ ] **Step 1: Write failing test**

```php
it('uses a test database', function () {
    $db = config('database.connections.mongodb.database');
    expect($db)->toEndWith('_test');
});
```

- [ ] **Step 2: Run test to verify it fails without force override**

Run: `php artisan test --filter="uses a test database"` with MONGODB_DATABASE=slotlock (no force)
Expected: FAIL.

- [ ] **Step 3: Confirm pass with phpunit.xml force override**

Run: `php artisan test`
Expected: PASS.

- [ ] **Step 4: Commit**

```bash
git add tests/
git commit -m "SLK-18: add test database guard"
```

---

### Task 7: Generate and store APP_KEY

**Files:**
- Modify: README.md (app setup) maybe; Infisical (external)

**Interfaces:**
- Produces: APP_KEY value in Infisical dev (and staging/prod per rule) and local .env.

- [ ] **Step 1: Generate key**

Run: `php artisan key:generate --show`
Expected: `base64:...`

- [ ] **Step 2: Store in Infisical dev (and staging, prod per new-variable rule)**

Manual: add APP_KEY to Infisical in all three environments.

- [ ] **Step 3: Local fallback**

For .env users: put the generated key in `.env` (never commit).

- [ ] **Step 4: Commit docs update**

```bash
git add README.md
git commit -m "SLK-18: document app startup and APP_KEY"
```

---

## Self-review notes

- Spec coverage: all acceptance criteria mapped (happy path Task 1/5, failure Task 6, security Task 5, fail-fast Task 4).
- Type consistency: required var list identical across Task 2, 4, 5.
- Proportion: plan is shorter than the ticket's ONBOARDING text it replaces.