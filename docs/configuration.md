# Configuration Contract (Phase 1 for Phase 2 Docker Compose)

This document defines the Phase 1 configuration contract for the Phase 2 Docker Compose setup (ticket SLK-8). It defines which variables the `app` service needs, where each value comes from, and how Docker Compose reads them.

## Variables

| Variable | Target service | Required | Source |
|---|---|---|---|
| `MONGODB_URI` | `app` | Yes | Infisical or `.env` |
| `REDIS_HOST` | `app` | Yes | Infisical or `.env` |
| `APP_KEY` | `app` | No (before generation) | Generated, then stored in `.env` or provided by the secret source |

Notes:
- `MONGODB_URI` and `REDIS_HOST` must have a value before you start the stack.
- `APP_KEY` is empty until you generate it. After the app container runs, generate it with `docker compose exec app php artisan key:generate` (see `docs/local-setup.md`).

## Canonical Phase 2 `services.app.environment` snippet

Use this snippet in the Phase 2 Compose file for the `app` service:

```yaml
services:
  app:
    environment:
      MONGODB_URI: ${MONGODB_URI:?MONGODB_URI is required. Set it in Infisical or .env.}
      REDIS_HOST: ${REDIS_HOST:?REDIS_HOST is required. Set it in Infisical or .env.}
      APP_KEY: ${APP_KEY:-}
```

- `${VAR:?message}` means the variable is required. Docker Compose stops and shows the message when the value is missing or empty.
- `${VAR:-}` means the variable is optional. Docker Compose uses an empty value when `APP_KEY` is not set. This allows the stack to start before key generation.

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

## How to test this contract (before SLK-8 wiring)

Test with a temporary Compose file. Do not link this into the real Compose setup until a lead reviews it (ticket SLK-8).

1. Create a temporary file, for example `/tmp/slotlock-compose-test.yml`, with the canonical `services.app.environment` snippet above. Add a minimal `image` value so Compose can parse the file (for example `image: busybox`).

2. Run the check **without** the required variables:

   ```bash
   docker compose -f /tmp/slotlock-compose-test.yml config --quiet
   ```

   Expected result: the command fails and prints the `:?` error message for a missing required variable.

3. Run the check **with** the required variables set:

   ```bash
   MONGODB_URI=mongodb://mongo:27017/slotlock?replicaSet=rs0 \
   REDIS_HOST=redis \
   docker compose -f /tmp/slotlock-compose-test.yml config --quiet
   ```

   Expected result: the command exits with code 0 and prints no output.

Why `--quiet`: `config --quiet` checks that the Compose file is valid and that interpolation works. It prints nothing on success. This keeps secrets and resolved values out of the terminal output. Without `--quiet`, `docker compose config` prints the full resolved configuration.

After these checks pass, get lead review before linking this contract into ticket SLK-8.
