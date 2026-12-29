# Local setup

<a id="local-setup-without-infisical"></a>

## Purpose

Infisical is the main way to configure the local Docker stack. Use local shell exports or an ignored `.env` when you have no Infisical access or choose local-only settings.

Start the Laravel app and Redis queue worker with MongoDB, Redis, and Mailpit. The same steps apply to a regular checkout and the [isolated fresh-clone check](#isolated-fresh-clone-check). Follow the [README](../README.md#start-the-local-data-services) for endpoints, including the published ports and host client addresses.

## Rules for the fallback

- Use local-safe values for local development. Keep staging or production database URIs, Jira credentials, and other shared values out of local fallback files and shell exports.
- If you use a file, create `.env` only if absent and confirm that Git ignores it. Preserve any existing configuration and application key.
- Choose one configuration source for the session. Keep a separate `APP_KEY` for each environment.
- Keep secrets out of `.env.example` and documentation.

## Steps

### 1. Verify prerequisites

Install Git, Docker Engine or Docker Desktop with the `docker compose` plugin, and `curl`. Preflight uses `ss` (iproute2) on Linux and WSL or `lsof` on macOS. See [tooling setup](../SETUP.md) for installation. The commands below use Bash on Linux, macOS, or WSL. On PowerShell, use `./scripts/compose.ps1` for Compose and run the shell-based preflight in WSL. Keep a WSL clone on the Linux filesystem and enable Docker Desktop integration for that distro.

```sh
git --version
docker --version
docker compose version
docker info --format '{{.OSType}} {{.ServerVersion}}'
curl --version
```

Use a local Docker daemon. The image installs PHP 8.4, Composer, the MongoDB and Redis PHP extensions, and Node.js 22. Host PHP and Node are optional for this Docker setup. Install Node 22 and the `pre-commit` CLI on the host for [Git hooks](husky.md).

### 2. Select a configuration source

In Bash, define this function from the repository root. It passes every Compose command through the SLK-28 wrapper.

```sh
compose() { sh scripts/compose.sh "$@"; }
```

Use one source in the same terminal for the whole run. The [configuration contract](configuration.md) describes the wrapper's `auto` mode, required variables, and precedence.

#### Infisical dev

Ask Kristian for SlotLock project access. Install the CLI, initialize the project in this checkout, and use the `dev` secret environment.

```sh
infisical --version
infisical login
infisical init
export SECRETS_SOURCE=infisical INFISICAL_ENV=dev
```

Follow the [non-printing configuration check](configuration.md#verify-infisical-dev-values). Verify that the injected settings target this local stack and supply an `APP_KEY`. Start without local configuration exports from a previous session. After a dev value changes, rerun `compose up -d --wait` to recreate the containers. Kristian coordinates shared secret changes.

#### Local values without Infisical

The following exports configure a local-only run. Use them from a fresh shell, especially if this checkout was previously started with Infisical.

```sh
export SECRETS_SOURCE=env
export DB_CONNECTION=mongodb MONGODB_DATABASE=slotlock
export MONGODB_URI='mongodb://mongo:27017/slotlock?replicaSet=rs0'
export REDIS_HOST=redis REDIS_PORT=6379 REDIS_PASSWORD=''
export CACHE_STORE=redis QUEUE_CONNECTION=redis QUEUE_FAILED_DRIVER=null SESSION_DRIVER=redis
export APP_NAME=SlotLock APP_ENV=local APP_DEBUG=false APP_URL=http://127.0.0.1:8000
export MAIL_MAILER=smtp MAIL_HOST=mailpit MAIL_PORT=1025 MAIL_FROM_ADDRESS=local@example.test
unset APP_KEY
```

<a id="1-create-env"></a>
<a id="2-fill-in-local-safe-values"></a>

For persistent local settings, create a new ignored `.env` from `.env.example` with `test -e .env || (umask 077 && cp .env.example .env)`. Verify that Git ignores it with `git check-ignore -- .env` and keep any existing configuration and key. Start a shell without the configuration exports above, select `SECRETS_SOURCE=env`, and set the local values in `.env` with one assignment per line.

```dotenv
# Database (MongoDB replica set)
DB_CONNECTION=mongodb
MONGODB_URI=mongodb://mongo:27017/slotlock?replicaSet=rs0
MONGODB_DATABASE=slotlock

# Cache and queue (Redis)
REDIS_HOST=redis
REDIS_PORT=6379
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

# Local mail catcher (Mailpit)
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

The [configuration contract](configuration.md#variables) lists the optional settings. Use `APP_URL=http://127.0.0.1:8000` and supply a local `APP_KEY` in the key step below. Reuse that key across restarts if you want to retain encrypted local state.

Service hostname note: `mongo`, `redis`, and `mailpit` resolve inside the Docker Compose network. Use these names when the app runs in a container. Each container finds the other services by these names.

For PHP, Artisan, and other clients running directly on the host, use these addresses in a separate host configuration. The Compose app still uses the service names.

```dotenv
MONGODB_URI=mongodb://127.0.0.1:27018/slotlock?replicaSet=rs0&directConnection=true
REDIS_HOST=127.0.0.1
MAIL_HOST=127.0.0.1
```

The replica set advertises `mongo:27017`, which does not resolve on the host. `directConnection=true` keeps the host client connected to the published single-node replica set without attempting discovery of the container hostname. Keep this option out of the container URI and do not use it for multi-node production deployments.

Keep `REDIS_PORT=6379` and `MAIL_PORT=1025`. Both ports are published on `127.0.0.1`. The Mailpit inbox is at [http://127.0.0.1:8025](http://127.0.0.1:8025).

### 3. Run preflight and build

```sh
./scripts/preflight.sh && compose config --quiet
```

Continue after both commands pass.

A missing `.env` warning is expected with Infisical or the shell-export path. Preflight checks `27017`, `6379`, `1025`, and `8025`. Compose actually publishes MongoDB on `27018` and also uses `8000` and `5173`. For a fresh stack, confirm all six published ports are free separately. On Linux and WSL, run the following and expect no output.

```sh
ss -H -ltn '( sport = :27018 or sport = :6379 or sport = :1025 or sport = :8025 or sport = :8000 or sport = :5173 )'
```

On macOS, use `lsof -nP -iTCP -sTCP:LISTEN` and inspect the six ports. To verify Windows listeners too, run this in a Windows PowerShell session.

```powershell
Get-NetTCPConnection -State Listen |
  Where-Object LocalPort -in 27018,6379,1025,8025,8000,5173
```

If a required port is occupied by another workload, use a separate local Docker host or VM where preflight and the published ports are clear. For a normal build, run `compose build`. For the isolated fresh-clone check, run `compose build --pull --no-cache` to install dependencies and build assets from scratch.

<a id="4-generate-the-local-app_key"></a>

#### Generate the local application key

If your local shell exports or `.env` do not already supply an `APP_KEY`, run this after the build. The command captures the generated key and supplies it to Compose without printing it. The export also works when `.env` supplies the other values.

```sh
set +x
APP_KEY="$(compose run --rm --no-deps -T app php artisan key:generate --show --no-interaction)" &&
  test -n "$APP_KEY" &&
  export APP_KEY
```

Keep an existing key in Infisical or `.env`. The generated export lasts for this shell. If you want to reuse the key, store it privately as `APP_KEY` in your ignored `.env` or use your local credential manager to supply it in future shells. The image contains a copy of the application and excludes the host `.env`. Keep distinct keys for local, staging, and production use.

<a id="3-start-the-stack"></a>

### 4. Start and verify the stack

```sh
compose up -d --wait
compose ps
curl -fsS http://127.0.0.1:8000/health
curl -fsS -o /dev/null http://127.0.0.1:8000/sample
curl -fsS -o /dev/null http://127.0.0.1:8025/
compose exec -T redis redis-cli ping
```

Expect all five services to be running. MongoDB, Redis, and the app have Compose health checks. The app health endpoint returns HTTP 200 with `{"app":"ok","mongodb":"ok","redis":"ok"}` when its dependency checks pass and HTTP 503 when one fails. Mailpit's UI should respond, and Redis should return `PONG`. The smoke check below verifies the worker can process a job.

#### Verify the replica set and transaction proof

The MongoDB health check initializes `rs0` on a fresh volume. Check that `mongo:27017` is the sole writable PRIMARY.

```sh
compose exec -T mongo mongosh --quiet --eval '
const s = rs.status();
const m = s.members[0];
printjson({ set: s.set, member: m.name, state: m.stateStr, writable: db.hello().isWritablePrimary });
quit(s.ok === 1 && s.set === "rs0" && s.members.length === 1 &&
  m.name === "mongo:27017" && m.stateStr === "PRIMARY" && db.hello().isWritablePrimary ? 0 : 1);'
```

The SLK-28 transaction test verifies commit, rollback, and UTC date storage. Run it with the [isolated test database](#run-application-tests). The booking-concurrency suite is pending.

### 5. Run migrations

Run migrations only after confirming the configured database is the local Compose MongoDB instance.

```sh
compose exec -T app php artisan migrate --no-interaction
```

There are currently no tracked application migrations in `database/migrations`. On a fresh database Laravel can initialize its migration repository and report that there is nothing to migrate. The provisional indexes and fixture data are installed by the commands below.

<a id="5-change-a-value"></a>

## Change a value

A running container does not get a new value. Change the local shell export or your local `.env` setting first, then recreate the containers with `compose up -d --wait --force-recreate`. Use the same source for subsequent Compose commands.

<a id="switch-the-future-application-services-back-to-infisical"></a>

## Switch back to Infisical

When you get Infisical access, start a fresh shell and follow the [Infisical dev steps](#infisical-dev). Recreate the containers so they read the Infisical values at start. Coordinate shared secret changes with Kristian. The Infisical-to-Render sync is one-way.

## Reset and seed

### Install indexes and seed fixtures

```sh
compose exec -T app php artisan slotlock:indexes --no-interaction
compose exec -T app php artisan db:seed --no-interaction
```

The [provisional index reference](mongodb-indexes.md) lists and shows how to inspect the nine definitions. Use the same source as startup. Repeat seeding preserves the fixture IDs.

### Fixture dataset

The dataset contains two spaces, eight bookings across all five statuses, one maintenance block, two guest customers, and an inactive administrator and operator with no usable credentials. Prices are synthetic PHP amounts in minor units. The spaces use `Asia/Manila` operating hours. The daily studio booking on March 16 covers 09:00–17:00 local time, or 01:00–09:00 UTC.

Use **2027-03-15 01:00 UTC** to evaluate the fixed fixture dates. Under the planned availability rules, the pending meeting-room booking still holds its slot at that instant. It expires at **03:00 UTC on March 15**, capped by its booking start. Reseeding restores the same dates.

On March 18, two approved studio bookings occupy 09:00–10:00 and 11:00–12:00 local time. With a 60-minute after-buffer and a 30-minute before-buffer, their 60-minute gap satisfies the maximum applicable buffer. An additive calculation would require 90 minutes. The zero-buffer meeting room also has back-to-back fixtures that share a boundary.

### Run the smoke test

```sh
curl -fsS http://127.0.0.1:8000/smoke
```

Expect `{"status":"ok"}`. The route reads MongoDB and dispatches a Redis job. Open [Mailpit](http://127.0.0.1:8025/) and confirm a new message titled **SlotLock smoke test** arrives. Run the check only on a local stack configured for Mailpit. The route is available in the `local` and `testing` environments.

For a fresh Mailpit instance, this terminal check waits up to 30 seconds for the message.

```sh
smoke_delivered() {
  for attempt in $(seq 1 30); do
    if curl -fsS http://127.0.0.1:8025/api/v1/messages |
      grep -Eq '"Subject"[[:space:]]*:[[:space:]]*"SlotLock smoke test"'; then
      printf '%s\n' 'Mailpit received SlotLock smoke test'
      return 0
    fi
    sleep 1
  done
  printf '%s\n' 'Smoke email was not received in 30 seconds' >&2
  return 1
}
smoke_delivered
```

### Reset fixtures

The command restores the fixtures, including on an empty local database.

```sh
compose exec -T app php artisan slotlock:reset-fixtures --no-interaction
```

The seed and reset paths ensure the indexes exist before writing documents. The reset replaces only the reserved fixture IDs carrying the SLK-20 fixture marker. It preserves collections, indexes, and unrelated data. All fixture document writes use a replica-set transaction. An ID, email, slug, or reference collision with unrelated data aborts the transaction. An earlier index build can remain in place after a fixture write fails.

### Safety and limits

The supported commands invoke `App\Support\LocalDatabaseGuard` before any database operation. They require the `mongodb` driver, a valid single-endpoint `mongodb://` URI targeting `mongo`, `127.0.0.1`, or `localhost`, and a database name that matches the application environment.

| Application environment | Required database |
| --- | --- |
| `local` | `slotlock` |
| `testing` | `slotlock_test` |

The commands select the database from the Laravel connection configuration and connect directly to the allowlisted endpoint. The host check assumes the endpoint is a trusted local MongoDB instance. A proxy or tunnel can make a remote service appear local. Guard refusals produce a nonzero exit and a credential-free message. The dedicated commands have no force option, and Laravel's `db:seed --force` still runs the same guard.

Use `slotlock:reset-fixtures` for fixture maintenance. Laravel's `db:wipe`, `migrate:fresh`, `migrate:refresh`, and `migrate:reset` retain their framework behavior outside this fixture workflow. In particular, `migrate:fresh --seed` can wipe collections before reaching the seeder guard. Direct MongoDB deletion and `docker compose down --volumes` also operate outside the guard.

## Run application tests

Point the suite at the separate `slotlock_test` database on the local replica set.

```sh
compose exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test
compose exec -T -e APP_ENV=testing -e MONGODB_DATABASE=slotlock_test app php artisan test --filter=MongoTransaction
```

## Stop the stack

Run `compose stop` to stop services or `compose down` to remove services and the project network. Both preserve the MongoDB volume. Use `down --volumes` only for a project you intend to discard.

## Platform notes

### Linux / Fedora (SELinux)

The dev stack does not bind-mount application code; the image copies it at build time (`COPY . .`). Because of this, SELinux `:z` labels and host UID/GID build args are not needed, and `storage/` and `bootstrap/cache` are owned by the `app` user (uid 1000) inside the image.

If you later add a bind mount for live reload, add `:z` to that mount on SELinux systems and ensure the container user can read and write any mapped files. Symptom of a missing label: `Permission denied` on `storage/` and an AVC denial in `ausearch -m avc`. Symptom of a UID mismatch: `Permission denied` writing `storage/` or `bootstrap/cache/` with no AVC denial.

### Windows / WSL2

- Symptom: `preflight.sh` fails with `$'\r': command not found` or `bad interpreter`. Cause: CRLF line endings. Fix: Use a fresh checkout with the repository’s `.gitattributes`, which forces LF for `*.sh`, `Dockerfile`, and Compose files.
- Symptom: very slow builds or file-watching errors. Cause: repo lives under `/mnt/c`. Fix: clone into the WSL filesystem (`~/slotlock`) and run all commands there.
- Symptom: `docker: command not found` inside WSL. Fix: enable WSL integration for the distro in Docker Desktop (Settings -> Resources -> WSL Integration).

Keep the repo inside the WSL filesystem (not `/mnt/c`) and run `./scripts/preflight.sh` before starting the stack with the wrapper. If the Windows listener query or Docker credential helper fails in WSL, see the Linux-side scope and temporary Docker client configuration in the [isolated check](#isolated-fresh-clone-check).

### Apple Silicon (arm64)

- Symptom: `image ... no matching manifest for linux/arm64`. Cause: a pinned image without an arm64 variant. Fix: confirm the pin with `docker buildx imagetools inspect <image>` (or `docker manifest inspect`); do not change the pin without a ticket — raise it with the team lead.
- Symptom: `pecl install mongodb` or `redis` fails to compile. Cause: missing build tooling in the image. Fix: the `Dockerfile` installs `build-essential` and `libssl-dev` before `pecl install`; keep those lines and rebuild with `--no-cache`.
- Symptom: `npm ci` fails on a native module. Fix: rebuild with `--no-cache` and confirm Node 22 is used (`node:22-bookworm-slim` base for the copied binaries).

On the reference Linux machine, `mongo:8.0.40` and `redis:7.4.12-alpine` were confirmed to publish `linux/arm64/v8` manifests. `axllent/mailpit:v1.31.0` could not be confirmed here because registry access was blocked; verify it on a machine with network access before relying on it for Apple Silicon.

## See also

- [README](../README.md#getting-started) — Getting started and configuration
- [Onboarding Phase 1](../ONBOARDING.md#phase-1-environment--prerequisites-setup) — prerequisites, Infisical, and the local fallback
- [Tooling setup](../SETUP.md) — installation and Infisical CLI setup

## Isolated fresh-clone check

Run this procedure from Linux or WSL with a local Docker daemon. The clean shell uses Linux system tools and checks Linux listeners. For Windows-side readiness, also run the [six-port PowerShell check](#3-run-preflight-and-build). This procedure verifies a new checkout and empty Compose volumes. On a completely clean machine, also install the prerequisites from [tooling setup](../SETUP.md) and record that separately.

From the checkout that contains the proposed documentation, clone the source revision into a temporary directory. For an uncommitted docs review, apply just the four guide changes to the clone. If the guide changes are already committed on the source revision, the patch block does nothing.

```sh
prepare_slotlock_check() {
  SLOTLOCK_SOURCE="$(pwd -P)" &&
    SLOTLOCK_CHECK_DIR="$(mktemp -d /tmp/slk21-XXXXXXXX)" &&
    git clone --no-local "$SLOTLOCK_SOURCE" "$SLOTLOCK_CHECK_DIR/slotlock" &&
    git -C "$SLOTLOCK_SOURCE" diff --binary HEAD -- ONBOARDING.md README.md docs/local-setup.md docs/configuration.md > "$SLOTLOCK_CHECK_DIR/guides.patch" &&
    { test ! -s "$SLOTLOCK_CHECK_DIR/guides.patch" || git -C "$SLOTLOCK_CHECK_DIR/slotlock" apply "$SLOTLOCK_CHECK_DIR/guides.patch"; } &&
    cd "$SLOTLOCK_CHECK_DIR/slotlock"
}
prepare_slotlock_check && env -i HOME="$HOME" PATH=/usr/local/bin:/usr/bin:/bin SLOTLOCK_CHECK_DIR="$SLOTLOCK_CHECK_DIR" bash --noprofile --norc
```

In the clean shell, select the local Docker context and a project name unique to this clone. Use `default` for the tested WSL socket or a native Docker Engine with the default context. For Docker Desktop on Linux, select `desktop-linux` if that is your local Unix-socket context. Confirm the project name is unused and the clone contains no generated dependencies.

For public image pulls with the built-in `default` context, the following block uses an empty Docker client directory so it can run without saved registry credentials. For a named local context, keep your regular Docker client directory so the context remains available.

```sh
SLOTLOCK_EXPECTED_CONTEXT=default
export DOCKER_CONTEXT="$SLOTLOCK_EXPECTED_CONTEXT"
if test "$DOCKER_CONTEXT" = default; then
  mkdir -m 700 "$SLOTLOCK_CHECK_DIR/docker-client" || exit 1
  export DOCKER_CONFIG="$SLOTLOCK_CHECK_DIR/docker-client"
fi
SLOTLOCK_EXPECTED_PROJECT="$(basename "$SLOTLOCK_CHECK_DIR" | tr '[:upper:]' '[:lower:]')"
export COMPOSE_PROJECT_NAME="$SLOTLOCK_EXPECTED_PROJECT"
SLOTLOCK_DOCKER_SOCKET="$(docker context inspect "$DOCKER_CONTEXT" --format '{{.Endpoints.docker.Host}}')" || exit 1
case "$SLOTLOCK_DOCKER_SOCKET" in unix://*) ;; *) exit 1 ;; esac
SLOTLOCK_DOCKER_ID="$(docker info --format '{{.ID}}')" || exit 1
printf '%s\n' "$SLOTLOCK_DOCKER_SOCKET"
docker info --format '{{.OperatingSystem}}' || exit 1

isolated_project_selected() {
  test "$(pwd -P)" = "$SLOTLOCK_CHECK_DIR/slotlock" &&
    test "$COMPOSE_PROJECT_NAME" = "$SLOTLOCK_EXPECTED_PROJECT" &&
    test "$DOCKER_CONTEXT" = "$SLOTLOCK_EXPECTED_CONTEXT" &&
    test -n "$SLOTLOCK_DOCKER_ID" &&
    current_docker_id="$(docker info --format '{{.ID}}')" &&
    test "$current_docker_id" = "$SLOTLOCK_DOCKER_ID"
}
isolated_project_empty() {
  project_label="label=com.docker.compose.project=$COMPOSE_PROJECT_NAME"
  containers="$(docker ps -aq --filter "$project_label")" && test -z "$containers" &&
    networks="$(docker network ls -q --filter "$project_label")" && test -z "$networks" &&
    volumes="$(docker volume ls -q --filter "$project_label")" && test -z "$volumes"
}
if ! isolated_project_selected || ! isolated_project_empty || test -e .env ||
  test -e vendor || test -e node_modules || test -e public/build; then
  printf '%s\n' 'Cannot confirm an unused project and a fresh checkout. Stop here.' >&2
  exit 1
fi
git rev-parse HEAD
git hash-object "$SLOTLOCK_CHECK_DIR/guides.patch"
```

Expect a local Unix socket. Follow steps 1–5 using the shell-export values, the no-cache build, and the separate Linux port check **before** building. Confirm the fixture commands target `slotlock` inside this Compose project. A port-publishing error from Docker is a failed startup check.

### Verify fixtures and the reset guard

After installing indexes and seeding, verify all nine provisional indexes and compare the fixture counts and IDs across two seed runs.

```sh
fixture_indexes() {
  compose exec -T mongo mongosh slotlock --quiet --eval '
const indexes = {};
for (const name of ["users", "spaces", "bookings", "blocked_periods"]) {
  indexes[name] = db.getCollection(name).getIndexes().map(index => index.name).filter(name => name !== "_id_").sort();
}
printjson(indexes);
quit(Object.values(indexes).flat().length === 9 ? 0 : 1);'
}
fixture_snapshot() {
  compose exec -T mongo mongosh slotlock --quiet --eval '
const counts = { users: 2, spaces: 2, customers: 2, bookings: 8, blocked_periods: 1 };
const snapshot = {};
for (const [name, count] of Object.entries(counts)) {
  const ids = db.getCollection(name).find({ fixture_set: "slk20-v1" }, { _id: 1 }).sort({ _id: 1 }).toArray();
  if (ids.length !== count) quit(1);
  snapshot[name] = ids.map(row => row._id.toString());
}
print(JSON.stringify(snapshot));'
}
fixture_indexes &&
  before_seed="$(fixture_snapshot)" &&
  compose exec -T app php artisan db:seed --no-interaction &&
  after_seed="$(fixture_snapshot)" &&
  test "$before_seed" = "$after_seed" &&
  printf '%s\n' 'Fixture counts and IDs match across seed runs'
```

Run the [smoke check](#run-the-smoke-test), including confirmation in Mailpit. Then add two probes in the disposable database, run the documented reset, and check the results.

```sh
compose exec -T mongo mongosh slotlock --quiet --eval '
db.spaces.insertOne({ _id: "slk21-unrelated", slug: "slk21-unrelated" });
const result = db.spaces.updateOne({ fixture_set: "slk20-v1", slug: "slk20-meeting-room" }, { $set: { slk21_probe: true } });
quit(result.modifiedCount === 1 ? 0 : 1);' &&
  before_reset_indexes="$(fixture_indexes)" &&
  compose exec -T app php artisan slotlock:reset-fixtures --no-interaction &&
  after_reset_indexes="$(fixture_indexes)" &&
  test "$before_reset_indexes" = "$after_reset_indexes" &&
  after_reset_fixtures="$(fixture_snapshot)" &&
  test "$after_seed" = "$after_reset_fixtures" &&
  compose exec -T mongo mongosh slotlock --quiet --eval '
const unrelated = db.spaces.countDocuments({ _id: "slk21-unrelated" }) === 1;
const restored = db.spaces.countDocuments({ fixture_set: "slk20-v1", slug: "slk20-meeting-room", slk21_probe: { $exists: false } }) === 1;
printjson({ unrelatedPreserved: unrelated, fixtureRestored: restored });
quit(unrelated && restored ? 0 : 1);'
```

Verify the reset refuses a mismatched database name using the same local Compose connection. Expect nonzero status and a message saying `Fixture operations require the slotlock database.`

```sh
guard_status=0
guard_output="$(compose exec -T -e MONGODB_DATABASE=slotlock_invalid app php artisan slotlock:reset-fixtures --no-interaction 2>&1)" || guard_status=$?
printf 'Reset guard exit status: %s\n' "$guard_status"
test "$guard_status" -ne 0 &&
  printf '%s\n' "$guard_output" | grep -F 'Fixture operations require the slotlock database.'
```

Run both commands in [Run application tests](#run-application-tests) and `sh tests/config-contract.test.sh` to verify the app, transaction proof, and documented configuration contract before cleanup.

### Clean up the isolated check

From the fresh clone and in the same shell as startup, verify the project and daemon before deleting volumes.

```sh
if ! isolated_project_selected; then
  printf '%s\n' 'Cannot confirm the original verification project and daemon. Stop here.' >&2
  exit 1
fi
if ! compose down --volumes --remove-orphans || ! isolated_project_empty; then
  printf '%s\n' 'Isolated Compose cleanup could not be confirmed. Stop here.' >&2
  exit 1
fi
printf '%s\n' 'Isolated Compose containers, networks, and volumes removed'
```

Exit the clean shell. From the outer shell, leave the temporary clone and remove the uniquely named check directory. Docker images and build cache can remain available to the host.

```sh
exit
```

```sh
cd "$SLOTLOCK_SOURCE"
case "$SLOTLOCK_CHECK_DIR" in
  /tmp/slk21-????????) rm -rf -- "$SLOTLOCK_CHECK_DIR" ;;
esac
test ! -e "$SLOTLOCK_CHECK_DIR"
```
