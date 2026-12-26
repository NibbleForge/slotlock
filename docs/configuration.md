# Configuration Contract (Phase 1 for Phase 2 Docker Compose)

This document defines the Phase 1 configuration contract for the Phase 2 Docker Compose setup (ticket SLK-12). It defines which variables the `app` and `worker` services need, where each value comes from, and how Docker Compose reads them.

SLK-17 starts MongoDB, Redis, and Mailpit independently of this application contract. Run `docker compose up -d --wait` for the [local data services](../README.md#start-the-local-data-services). The required interpolation and secret-source rules below apply to the SLK-12 app and worker wiring.

## Variables

Both `app` and `worker` receive the same explicit allowlist. Values come from Infisical or the local `.env` fallback. Never pass `JIRA_*` variables or the entire host environment into either container.

| Variable            | Required | Local value / default                                            |
| ------------------- | -------- | ---------------------------------------------------------------- |
| `DB_CONNECTION`     | Yes      | `mongodb` (explicitly set)                                       |
| `MONGODB_URI`       | Yes      | `mongodb://mongo:27017/slotlock?replicaSet=rs0` (explicitly set) |
| `MONGODB_DATABASE`  | Yes      | `slotlock` (explicitly set)                                      |
| `REDIS_HOST`        | Yes      | `redis` (explicitly set)                                         |
| `CACHE_STORE`       | Yes      | `redis` (explicitly set)                                         |
| `QUEUE_CONNECTION`  | Yes      | `redis` (explicitly set)                                         |
| `SESSION_DRIVER`    | Yes      | `redis` (explicitly set)                                         |
| `APP_NAME`          | No       | `SlotLock`                                                       |
| `APP_ENV`           | No       | `local`                                                          |
| `APP_DEBUG`         | No       | `false`                                                          |
| `APP_URL`           | No       | `http://localhost`                                               |
| `APP_KEY`           | No       | Empty                                                            |
| `REDIS_PORT`        | No       | `6379`                                                           |
| `REDIS_PASSWORD`    | No       | Empty                                                            |
| `MAIL_MAILER`       | No       | `smtp`                                                           |
| `MAIL_HOST`         | No       | `mailpit`                                                        |
| `MAIL_PORT`         | No       | `1025`                                                           |
| `MAIL_FROM_ADDRESS` | No       | `local@example.test`                                             |

These defaults are for local development. Set environment-specific values in Infisical for staging and production; provision a unique `APP_KEY` before serving traffic there. For local key generation, follow [the fallback setup guide](local-setup.md). `SESSION_DRIVER=redis` must be configured in the `dev` environment for SLK-15. Staging and production configuration is deferred with team lead approval.

## Canonical Phase 2 Compose environment snippet

Use the same environment mapping for both services via a YAML anchor. This is a standalone configuration-validation fixture; replace the placeholder images with the actual service definitions during SLK-12.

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

Do not mix the two sources in one run. Use Infisical or use `.env`, not both.

## Operational rule

The `:?` check runs during Compose interpolation. Because of this, **every `docker compose` subcommand fails** when a required variable is missing (for example `up`, `ps`, `config`, `exec`, and `logs`).

This means all Compose commands in one session must use the same secret source. For example:

- Infisical path: run every command as `infisical run --env=dev -- docker compose <subcommand>`.
- `.env` path: make sure `.env` is present, then run `docker compose <subcommand>`.

If you switch sources, recreate the containers so they start with the new values (see `docs/local-setup.md`).

## Verify Infisical dev values

After adding `SESSION_DRIVER=redis` to the `dev` environment, run this from the initialized repository:

```sh
infisical run --env=dev -- sh -c '
  for name in DB_CONNECTION MONGODB_URI MONGODB_DATABASE REDIS_HOST CACHE_STORE QUEUE_CONNECTION SESSION_DRIVER; do
    if [ -z "$(printenv "$name")" ]; then
      printf "Missing required variable: %s\n" "$name" >&2
      exit 1
    fi
  done
  if [ "$SESSION_DRIVER" != redis ]; then
    echo "SESSION_DRIVER must be redis" >&2
    exit 1
  fi
  echo "Required dev variables: OK"
'
```

Only variable names and status are printed, not their values. Run this without pre-exporting the contract variables in your shell.

## How to test this contract (before SLK-12 wiring)

Copy the complete YAML snippet above to a temporary file (for example `/tmp/slotlock-compose-test.yml`). Run inside a clean shell, isolated from your project `.env` via `--env-file /dev/null`.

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

Use `config --quiet` because plain `docker compose config` prints the resolved configuration, which may include secrets. Get lead review before wiring this contract into SLK-12.
