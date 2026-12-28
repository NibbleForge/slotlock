# Local Setup Without Infisical

## Purpose

Infisical is the main way to give secrets to the local Docker stack. Use the `.env` file only as a fallback. Use it when you have no Infisical access, or when you choose not to use Infisical for local work.

The `.env` fallback is for offline, unauthenticated, Docker-based local development only. It is not for staging or production. It does not replace Infisical.

Start the local infrastructure with `docker compose up -d --wait` and inspect it with `docker compose ps`. The three services run without application secrets. Follow the [README](../README.md#start-the-local-data-services) for ports, health checks, and data-preserving shutdown. The application fallback below applies when the Laravel services are added.

## Rules for the fallback

- Copy `.env.example` to `.env` with the safe guard in step 1. Do not use a plain `cp` command. A plain `cp` overwrites your local file without warning. Fill in local-safe values only.
- Never put a real staging or production secret in `.env`. Do not put a real Jira token or other real token in `.env`.
- Never paste a production or staging URI, an Infisical token, or a real API key into `.env.example` or into documentation. `.env.example` and the docs must have safe local values only, or no values.
- Never commit `.env`. It is in `.gitignore`. Check this before you commit.
- Use only one path for a run: Infisical (`infisical run --env=dev -- docker compose up -d`) **or** the `.env` fallback (`docker compose up -d`). Do not mix the two in one run.
- Give each environment its own `APP_KEY`. For the fallback, generate a local key and keep it in `.env` only. See step 4 below.

## Steps

### 1. Create `.env`

```bash
git clone <repo-url>
cd slotlock
[ -f .env ] && echo ".env exists, not overwriting" || cp .env.example .env
chmod 600 .env        # Linux/macOS: only you can read it
                      # Windows: restrict the file to your user only
```

Use the guard command above. Do not use a plain `cp .env.example .env` command. A plain `cp` command silently overwrites your file. It can delete your local changes. It can also delete keys you generated in later steps.

The guard copies `.env.example` only if `.env` does not exist. If `.env` exists, the guard prints a message and stops. Your local file stays safe.

You can also use `cp -n .env.example .env`. The `-n` option means do not overwrite an existing file. The guard works the same in POSIX shells. POSIX means the standard shell type on Linux, including Fedora, and on macOS.

Confirm Git ignores it:

```bash
git check-ignore -v .env
```

### 2. Fill in local-safe values

`.env.example` lists variable names only. Fill in values for your machine. Use the Compose service names as hosts, not `localhost`, for services that run in containers. For example, the app container reaches MongoDB at host `mongo`, not at your host machine.

Use these exact local-safe values. The hostnames are the Docker Compose service names:

```dotenv
# Database (MongoDB Replica Set for [start, end) interval transactions)
MONGODB_URI=mongodb://mongo:27017/slotlock?replicaSet=rs0

# Cache & Queue (Redis-compatible service)
REDIS_HOST=redis
REDIS_PORT=6379
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

# Local Mail Catcher (Mailpit)
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

Service hostname note: `mongo`, `redis`, and `mailpit` resolve inside the Docker Compose network. Use these names when the app runs in a container. Each container finds the other services by these names.

If you run PHP or Artisan directly on your host machine, do not use the service names. Use `127.0.0.1` instead. `127.0.0.1` means your own machine:

```dotenv
MONGODB_URI=mongodb://127.0.0.1:27018/slotlock?replicaSet=rs0&directConnection=true
REDIS_HOST=127.0.0.1
MAIL_HOST=127.0.0.1
```

The replica set advertises `mongo:27017`, which does not resolve on the host. `directConnection=true` keeps the host client connected to the published single-node replica set without attempting discovery of the container hostname. Keep this option out of the container URI and do not use it for multi-node production deployments.

Keep `REDIS_PORT=6379` and `MAIL_PORT=1025`. Both ports are published on `127.0.0.1`. The Mailpit inbox is at [http://127.0.0.1:8025](http://127.0.0.1:8025).

Other local-safe starting points:

| Variable | Local-safe value |
|---|---|
| `APP_NAME` | `SlotLock` |
| `APP_ENV` | `local` |
| `APP_DEBUG` | `true` |
| `APP_URL` | The local app URL once the Laravel service is available |
| `DB_CONNECTION` | `mongodb` |
| `MONGODB_DATABASE` | `slotlock` |
| `REDIS_PASSWORD` | Leave empty for the local Redis service |
| `MAIL_FROM_ADDRESS` | A local test address, for example `local@example.test` |
| `JIRA_BASE_URL`, `JIRA_EMAIL`, `JIRA_API_TOKEN`, `JIRA_ORG_ID` | Leave empty unless you need Jira locally. Never put a real token in `.env`. |
| `APP_KEY` | Leave empty for now. Step 4 fills it in. |

Do not copy values from staging or production into this file. Never paste a production or staging URI, an Infisical token, or a real API key into `.env`, `.env.example`, or documentation.

### 3. Start the stack

From the repository root:

```bash
docker compose up -d --wait
docker compose ps
```

The local stack runs MongoDB as a single-node replica set, Redis, and Mailpit. Run `docker compose down` to stop the stack and keep MongoDB data. Adding `--volumes` also deletes the database and replica set metadata.

### 4. Generate the local `APP_KEY`

Once the app container runs:

```bash
docker compose exec app php artisan key:generate
```

This writes a local key to `.env`. Keep it only on your machine. Do not commit it. Do not reuse this key in staging or production.

### 5. Change a value

A running container does not get a new value. Change the value in `.env` first. Then recreate the containers:

```bash
docker compose up -d --force-recreate
```

## Verify the replica set and transaction proof

Confirm the MongoDB replica set is `PRIMARY`:

```bash
sh scripts/compose.sh exec -T mongo mongosh --quiet --eval "db.hello().isWritablePrimary"
```

Expected output: `true`.

Run the transaction proof tests inside the app container:

```bash
sh scripts/compose.sh exec -T app php artisan test --filter=MongoTransaction
```

Expected result: the commit, rollback, and UTC round-trip tests pass.

## Switch the future application services back to Infisical

When you get Infisical access, use the main path again:

```bash
infisical login
infisical init                      # once; select the SlotLock project
# Run the non-printing dev verification in docs/configuration.md first.
infisical run --env=dev -- docker compose up -d --force-recreate
```

Recreate the containers so they read the Infisical values at start. Edit secrets only in Infisical. Do not edit them in Render; the Infisical-to-Render sync is one-way.

## Reset and seed

Once the local Compose stack is healthy, apply the [provisional indexes](mongodb-indexes.md) and seed the fixtures.

```bash
sh scripts/compose.sh exec -T app php artisan slotlock:indexes --no-interaction
sh scripts/compose.sh exec -T app php artisan db:seed --no-interaction
```

Use the same secret source as startup. The wrapper auto-detects Infisical or the local `.env` file. Use the same `SECRETS_SOURCE` override if you set one at startup. On PowerShell, replace `sh scripts/compose.sh` with `./scripts/compose.ps1`.

The following command restores just the fixtures, including on an empty local database.

```bash
sh scripts/compose.sh exec -T app php artisan slotlock:reset-fixtures --no-interaction
```

The seed and reset paths ensure the indexes exist before writing documents. The reset replaces only the reserved fixture IDs carrying the SLK-20 fixture marker. It preserves collections, indexes, and unrelated data. All fixture document writes use a replica-set transaction. An ID, email, slug, or reference collision with unrelated data aborts the transaction. An earlier index build can remain in place after a fixture write fails.

### Fixture dataset

The dataset contains two spaces, eight bookings across all five statuses, one maintenance block, two guest customers, and an inactive administrator and operator with no usable credentials. Prices are synthetic PHP amounts in minor units. The spaces use `Asia/Manila` operating hours. The daily studio booking on March 16 covers 09:00–17:00 local time, or 01:00–09:00 UTC.

Use **2027-03-15 01:00 UTC** to evaluate the fixed fixture dates. At that instant, the pending meeting-room booking still holds its slot. It expires at **03:00 UTC on March 15**, capped by its booking start. Actual clock-based availability releases that hold when the clock reaches the recorded expiry. Reseeding restores the same dates.

On March 18, two approved studio bookings occupy 09:00–10:00 and 11:00–12:00 local time. With a 60-minute after-buffer and a 30-minute before-buffer, their 60-minute gap satisfies the maximum applicable buffer. An additive calculation would require 90 minutes. The zero-buffer meeting room also has back-to-back fixtures that share a boundary.

### Safety and limits

The supported commands invoke `App\Support\LocalDatabaseGuard` before any database operation. They require the `mongodb` driver, a valid single-endpoint `mongodb://` URI targeting `mongo`, `127.0.0.1`, or `localhost`, and a database name that matches the application environment.

| Application environment | Required database |
| --- | --- |
| `local` | `slotlock` |
| `testing` | `slotlock_test` |

The commands select the database from the Laravel connection configuration and connect directly to the allowlisted endpoint. The host check assumes the endpoint is a trusted local MongoDB instance. A proxy or tunnel can make a remote service appear local. Guard refusals produce a nonzero exit and a credential-free message. The dedicated commands have no force option, and Laravel's `db:seed --force` still runs the same guard.

Use `slotlock:reset-fixtures` for fixture maintenance. Laravel's `db:wipe`, `migrate:fresh`, `migrate:refresh`, and `migrate:reset` retain their framework behavior outside this fixture workflow. In particular, `migrate:fresh --seed` can wipe collections before reaching the seeder guard. Direct MongoDB deletion and `docker compose down --volumes` also operate outside the guard.

## Platform notes

### Linux / Fedora (SELinux)

The dev stack does not bind-mount application code; the image copies it at build time (`COPY . .`). Because of this, SELinux `:z` labels and host UID/GID build args are not needed, and `storage/` and `bootstrap/cache` are owned by the `app` user (uid 1000) inside the image.

If you later add a bind mount for live reload, add `:z` to that mount on SELinux systems and pass `USER_UID`/`USER_GID` as build args so the container user matches the host user. Symptom of a missing label: `Permission denied` on `storage/` and an AVC denial in `ausearch -m avc`. Symptom of a UID mismatch: `Permission denied` writing `storage/` or `bootstrap/cache/` with no AVC denial.

### Windows / WSL2

- Symptom: `preflight.sh` fails with `$'\r': command not found` or `bad interpreter`. Cause: CRLF line endings. Fix: `git config --global core.autocrlf true` (Windows) or `sed -i 's/\r$//' scripts/preflight.sh`, then re-checkout; `.gitattributes` already forces LF for `*.sh`, `Dockerfile`, and compose files.
- Symptom: very slow builds or file-watching errors. Cause: repo lives under `/mnt/c`. Fix: clone into the WSL filesystem (`~/slotlock`) and run all commands there.
- Symptom: `docker: command not found` inside WSL. Fix: enable WSL integration for the distro in Docker Desktop (Settings -> Resources -> WSL Integration).

Keep the repo inside the WSL filesystem (not `/mnt/c`) and run `./scripts/preflight.sh` before `docker compose up -d --wait`.

### Apple Silicon (arm64)

- Symptom: `image ... no matching manifest for linux/arm64`. Cause: a pinned image without an arm64 variant. Fix: confirm the pin with `docker buildx imagetools inspect <image>` (or `docker manifest inspect`); do not change the pin without a ticket — raise it with the team lead.
- Symptom: `pecl install mongodb` or `redis` fails to compile. Cause: missing build tooling in the image. Fix: the `Dockerfile` installs `build-essential` and `libssl-dev` before `pecl install`; keep those lines and rebuild with `--no-cache`.
- Symptom: `npm ci` fails on a native module. Fix: rebuild with `--no-cache` and confirm Node 22 is used (`node:22-bookworm-slim` base for the copied binaries).

On the reference Linux machine, `mongo:8.0.40` and `redis:7.4.12-alpine` were confirmed to publish `linux/arm64/v8` manifests. `axllent/mailpit:v1.31.0` could not be confirmed here because registry access was blocked; verify it on a machine with network access before relying on it for Apple Silicon.

## See also

- `README.md` — "Getting started" and "Configuration and secrets"
- `ONBOARDING.md` Phase 1.3 — the Infisical path and the `.env` fallback
- `SETUP.md` — tool installation and Infisical CLI setup
