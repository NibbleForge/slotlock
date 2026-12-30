# Configuration Contract (Phase 1 for Phase 2 Docker Compose)

This document defines the Phase 1 configuration contract for the Phase 2 Docker Compose setup (ticket SLK-12). It defines which variables the `app` and `worker` services need, where each value comes from, and how Docker Compose reads them.

The running app and worker share this mapping in [Docker Compose](../docker-compose.yml). Compose interpolates it before commands that target only MongoDB, Redis, or Mailpit as well. Use the [local setup guide](local-setup.md) to start the stack.

## Variables

Both `app` and `worker` receive the same explicit allowlist. Values come from Infisical, local shell exports, or the local `.env` fallback. Never pass `JIRA_*` variables or the entire host environment into either container.

| Variable            | Required | Local value / default                                            |
| ------------------- | -------- | ---------------------------------------------------------------- |
| `DB_CONNECTION`     | Yes      | `mongodb` (explicitly set)                                       |
| `MONGODB_URI`       | Yes      | `mongodb://mongo:27017/slotlock?replicaSet=rs0` (explicitly set) |
| `MONGODB_DATABASE`  | Yes      | `slotlock` (explicitly set)                                      |
| `REDIS_HOST`        | Yes      | `redis` (explicitly set)                                         |
| `CACHE_STORE`       | Yes      | `redis` (explicitly set)                                         |
| `QUEUE_CONNECTION`  | Yes      | `redis` (explicitly set)                                         |
| `QUEUE_FAILED_DRIVER` | No     | `null`                                                           |
| `SESSION_DRIVER`    | Yes      | `redis` (explicitly set)                                         |
| `APP_NAME`          | No       | `SlotLock`                                                       |
| `APP_ENV`           | No       | `local`                                                          |
| `APP_DEBUG`         | No       | `false`                                                          |
| `APP_URL`           | No       | Defaults to `http://localhost`. Use `http://127.0.0.1:8000` locally. |
| `APP_KEY`           | No       | Empty at interpolation. Supply a unique key before serving the app. |
| `REDIS_PORT`        | No       | `6379`                                                           |
| `REDIS_PASSWORD`    | No       | Empty                                                            |
| `MAIL_MAILER`       | No       | `smtp`                                                           |
| `MAIL_HOST`         | No       | `mailpit`                                                        |
| `MAIL_PORT`         | No       | `1025`                                                           |
| `MAIL_FROM_ADDRESS` | No       | `local@example.test`                                             |
| `SLOTLOCK_BOOKING_LOCK` | No   | `true`                                                           |
| `SLOTLOCK_PROBE_HOLD_MS` | No  | `0`                                                              |
| `SLOTLOCK_LOCK_TTL_SECONDS` | No | `30`                                                           |

These defaults are for local development. Set environment-specific values in Infisical for staging and production. For local key generation, follow the [local key step](local-setup.md#generate-the-local-application-key). The local dev contract requires `SESSION_DRIVER=redis`. Coordinate hosted configuration with Kristian.

## Canonical Phase 2 Compose environment snippet

Use the same environment mapping for both services via a YAML anchor. This is the standalone fixture used by `tests/config-contract.test.sh`. The live services are defined in `docker-compose.yml`.

```yaml
services:
  app:
    image: busybox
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
  worker:
    image: busybox
    environment: *slotlock-environment
```

- `${VAR:?message}` rejects a missing or empty required variable during interpolation.
- `${VAR:-default}` substitutes the default if the variable is unset or empty. `APP_KEY` and `REDIS_PASSWORD` default to empty for local setup.
- The explicit mapping prevents unrelated host variables, including `JIRA_*`, from entering either service.

## Precedence rules

Docker Compose reads values in this order:

1. **Shell environment variables win.** This includes values injected by `infisical run --env=dev -- docker compose ...`.
2. **`.env` file is next.** Compose reads `.env` in the project directory when a shell variable is not set.

Choose one source in a fresh shell so exports from another session do not override it.

## Operational rule

The `:?` check runs during Compose interpolation. Commands that read this Compose file fail when a required variable is missing (for example `up`, `ps`, `config`, `exec`, `logs`, and `down`).

Run commands through `sh scripts/compose.sh` or `./scripts/compose.ps1` from the repository root. Keep the same source for `build`, `up`, `ps`, `exec`, `logs`, and `down`.

| `SECRETS_SOURCE` | Wrapper behavior |
| --- | --- |
| `infisical` | Runs Compose through Infisical. `INFISICAL_ENV` defaults to `dev`. |
| `env` | Runs Compose directly with shell exports or an ignored `.env`. |
| `auto` (default) | Tries Infisical when the CLI and `.infisical.json` are present and the secret-loading probe succeeds. Falls back to an existing `.env` otherwise. |

The wrapper adds `--force-recreate` to `up` by default when it selects Infisical. Set `FORCE_RECREATE=0` to suppress that default or `FORCE_RECREATE=1` to request recreation on the local path. After modifying local settings, you can also pass `--force-recreate` explicitly. Running containers retain values from startup.

## Verify Infisical dev values

Run this from an initialized clone and a shell without pre-exported application settings. The check prints variable names and status only. Confirm any shared value changes with Kristian.

```sh
infisical run --silent --env=dev -- sh -c '
  for name in DB_CONNECTION MONGODB_URI MONGODB_DATABASE REDIS_HOST CACHE_STORE QUEUE_CONNECTION SESSION_DRIVER APP_KEY; do
    if [ -z "$(printenv "$name")" ]; then
      printf "Missing dev variable: %s\n" "$name" >&2
      exit 1
    fi
  done
  if [ "$APP_ENV" != "" ] && [ "$APP_ENV" != local ]; then
    echo "Expected APP_ENV=local for the local stack" >&2
    exit 1
  fi
  if [ "$DB_CONNECTION" != mongodb ] ||
     [ "$MONGODB_URI" != "mongodb://mongo:27017/slotlock?replicaSet=rs0" ] ||
     [ "$MONGODB_DATABASE" != slotlock ] || [ "$REDIS_HOST" != redis ] ||
     [ "$CACHE_STORE" != redis ] || [ "$QUEUE_CONNECTION" != redis ] ||
     [ "$SESSION_DRIVER" != redis ] || [ "${MAIL_MAILER:-smtp}" != smtp ] ||
     [ "${MAIL_HOST:-mailpit}" != mailpit ] || [ "${MAIL_PORT:-1025}" != 1025 ]; then
    echo "Expected the local Compose database, Redis, and Mailpit configuration" >&2
    exit 1
  fi
  echo "Local dev configuration: OK"
'
```

Use `sh scripts/compose.sh config --quiet` to validate Compose without printing the resolved configuration.

<a id="how-to-test-this-contract-before-slk-12-wiring"></a>
<a id="test-this-contract"></a>

## How to test this contract

Run the contract test to validate the documented YAML and verify rejection of all seven required variables when missing or empty.

```sh
sh tests/config-contract.test.sh
```

To inspect the fixture manually, copy the complete YAML snippet above to a temporary file (for example `/tmp/slotlock-compose-test.yml`). Run inside a clean shell, isolated from your project `.env` via `--env-file /dev/null`.

1. Test the happy path using local-only sample values:

   ```sh
   export DB_CONNECTION=mongodb
   export MONGODB_URI='mongodb://mongo:27017/slotlock?replicaSet=rs0'
   export MONGODB_DATABASE=slotlock
   export REDIS_HOST=redis CACHE_STORE=redis QUEUE_CONNECTION=redis SESSION_DRIVER=redis
   docker compose --env-file /dev/null -f /tmp/slotlock-compose-test.yml config --quiet
   ```

   Expected: exit code 0; no resolved values printed.

2. Test the failure path for each required variable, using the same shell:

   ```sh
   for name in DB_CONNECTION MONGODB_URI MONGODB_DATABASE REDIS_HOST CACHE_STORE QUEUE_CONNECTION SESSION_DRIVER; do
     (unset "$name"; docker compose --env-file /dev/null -f /tmp/slotlock-compose-test.yml config --quiet)
     status=$?
     printf '%s missing: exit %s\n' "$name" "$status"
   done
   ```

   Expected: every check exits non-zero and names the missing variable. Exit the test shell afterward to discard the sample exports.

Use `config --quiet` because plain `docker compose config` prints the resolved configuration, which may include secrets.
