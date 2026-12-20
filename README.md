# SlotLock

Room and space rental management that never double-books.

A web platform where customers discover spaces, check availability, and request hourly or daily bookings, and where small rental operators approve, track, and manage reservations in one place instead of messages and spreadsheets.

> **Status:** Pre-MVP. Planning is complete; Sprint 0 (foundation and booking-lock spike) is next. Features below describe the MVP target, not what is built today.

## Who it is for

Meeting room operators, coworking spaces, photography studios, event spaces, and other small room rental businesses.

## MVP features

- Space listings with photos, amenities, capacity, and pricing
- Availability calendar (public and admin)
- Hourly and daily booking with guest checkout and a reference code
- Booking approval, rejection, and cancellation with reasons
- Customer records and booking history
- Manual payment and booking status tracking
- Admin dashboard (today's bookings, pending approvals, revenue, utilization)

Out of scope for the MVP: online payments, customer accounts, recurring bookings, self-serve operator signup. See the project plan for the full roadmap.

## Tech stack

| Area | Choice |
|---|---|
| Framework | Laravel + Blade (Alpine.js, Tailwind) |
| Database | MongoDB (Atlas; replica set required for transactions) |
| Queue / cache | Redis-compatible (Render Key Value) |
| Containers | Docker |
| CI/CD | GitHub Actions |
| Hosting | Render |
| Secrets | Infisical |
| Tickets | Jira |

## Getting started

### Prerequisites

- Docker and Docker Compose
- Git
- Infisical CLI (for secrets), or a local `.env` copied from `.env.example`
- An Infisical invite with `dev` access for Option A (ask a team lead). No invite is needed for Option B.

### Run locally

```bash
git clone <repo-url>
cd slotlock
git checkout dev
pre-commit install   # once per clone: blocks commits that contain secrets (Gitleaks v8.30.1)
```

Then run `./scripts/preflight.sh`. It checks tools, the Docker daemon, local TCP ports 27017, 6379 and 8025, confirms no secret file is tracked, and confirms `.env` is ignored. `warn` lines before Phase 2 (no Compose file yet) are expected. A `fail` line tells you what to fix.

> **Note:** Sprint 0 has not added the Compose file yet. The commands below are the target commands. Use them once the Compose file exists. Do not treat them as tested until Sprint 0 adds the file.

Infisical is the main way to inject secrets. The local `.env` file is only a fallback for offline or unauthenticated Docker-based development. For the full fallback steps and rules, see [Local setup without Infisical](docs/local-setup.md).

**Option A: Infisical (preferred)**

```bash
infisical login
infisical init                      # run once; select the SlotLock project
# Verify required dev variables without printing them (see docs/configuration.md).
infisical run --env=dev -- docker compose up -d
```

Use one secret path per run. With Option A, run *every* `docker compose` command as `infisical run --env=dev -- docker compose ...` (for example `ps`, `logs`, `exec`). With Option B, run plain `docker compose ...`. Do not mix the two in one session. See `docs/configuration.md` for why.

> **Preflight (both options):** `./scripts/preflight.sh` checks tools and confirms `git status` shows no secret file. It also checks the local Docker daemon and required host ports; running Compose containers from this checkout do not count as conflicts. Run from the repository root with Docker started. On Linux/WSL, use `ss` (iproute2); on macOS, use `lsof`. It does not start containers.

**Option B: local `.env` file**

```bash
git clone <repo-url>
cd slotlock
[ -f .env ] && echo ".env exists, not overwriting" || cp .env.example .env   # safe copy; do not overwrite an existing .env
chmod 600 .env                      # Linux/macOS: only you can read it (Windows: restrict to your user)
docker compose up -d
```

Fill in local-safe values in `.env`. Inside Docker, use the Compose service names as hosts: `MONGODB_URI=mongodb://mongo:27017/slotlock?replicaSet=rs0`, `REDIS_HOST=redis` with `REDIS_PORT=6379`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `SESSION_DRIVER=redis`, and `MAIL_HOST=mailpit` with `MAIL_MAILER=smtp` and `MAIL_PORT=1025`. These names resolve only inside the Compose network. If you run PHP or Artisan directly on your host machine, use `127.0.0.1` instead of the service names and add `directConnection=true` to the MongoDB replica-set URI (see the local setup guide). Never paste a production or staging URI, an Infisical token, or a real API key into `.env.example` or documentation. Do not commit `.env`. Do not use a plain `cp .env.example .env` command. A plain `cp` command overwrites your local changes without warning. It can also delete keys you generated in later steps. You can also use `cp -n .env.example .env`. The `-n` option means do not overwrite an existing file. The guard works the same in POSIX shells (the standard shell type on Linux, including Fedora, and on macOS). See [Local setup without Infisical](docs/local-setup.md).

The local compose setup runs the app, MongoDB as a **single-node replica set** (required for transactions), Redis, and Mailpit.

Infisical sets secrets for the command on your machine. It does not set secrets inside a running container. A container gets a secret only if the Compose file passes it on. A container reads its secrets at start. See "After a secret changes" below.

### Day-to-day commands

Use these commands once the Compose file exists:

```bash
# Check tools, Compose v2, Docker daemon and ports (run before starting the stack)
./scripts/preflight.sh

# Start and stop the stack
docker compose up -d
docker compose ps
docker compose logs -f              # Ctrl+C to leave the log view
docker compose down                 # stop; keep local data
docker compose down -v              # stop and delete local data

# With Infisical secrets
infisical run --env=dev -- docker compose up -d

# App (the app container must be running)
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
docker compose exec app php artisan test

# Quality checks (the app container must be running)
docker compose exec app ./vendor/bin/pint --test
docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=1G
```

> The exact commands will change in Sprint 0 when the Docker setup is built. Update this section in the same work. Add the real app URL, the Mailpit URL, and the MongoDB and Redis ports then. See `ONBOARDING.md` Phase 2 for the full Sprint 0 setup steps.

### After a secret changes

A running container does not get a new secret. Recreate the containers after you change a secret in Infisical. Use `--force-recreate` for this. This works only once the Compose file exists:

```bash
infisical run --env=dev -- docker compose up -d --force-recreate
```

If you use a local `.env` file, change the value in `.env` first. Then recreate the containers:

```bash
docker compose up -d --force-recreate
```

### Run tests

```bash
docker compose exec app php artisan test
```

The suite includes **concurrency tests** that fire parallel booking requests at the same space and time and assert exactly one succeeds. These must pass before merging.

## Project documentation

- Project plan: scope, architecture, backlog, delivery plan, risks (planned; not in this repo yet)
- Architecture Decision Records: why key decisions were made (planned; not in this repo yet)
- Status (SLK-25): the project plan and ADRs are not in this repo and could not be located. ADR-008 will be written by the lead architect before the booking-lock spike starts.
- Git hooks (Husky): setup, hooks, and troubleshooting — see [docs/husky.md](docs/husky.md)

## How double-booking is prevented

Bookings are stored as `[start, end)` UTC intervals. Creating a booking runs in a database transaction that serializes concurrent requests per space, checks for overlaps (including buffer time and blocked periods), and then inserts the booking. The final design is confirmed in ADR-008 after the Sprint 0 spike.

## Development workflow

- Tickets live in Jira. Branch names: `<name>/<type-or-ticket>/<short-desc>` (examples: `kryss/SLK-123/add-login`, `kryss/feat/add-login`)
- PR titles include the ticket key
- Every PR runs code style (Pint), static analysis (Larastan), tests against a MongoDB replica set, and a Docker build
- Merge to `dev` deploys to staging; merge to `main` deploys to production after manual approval
- Integration branch: `dev` (canonical).
- Definition of Done: acceptance criteria met, tests passing, reviewed, deployed to staging

## Configuration and secrets

- Secrets are managed in Infisical (`dev`, `staging`, `prod`) and synced to Render.
- Edit secrets only in Infisical; the sync is one-way (Infisical to Render), so changes made directly in Render are not reflected back and will be lost.
- **New variable rule:** in the same PR, add the name to `.env.example` *and* add the value in Infisical in **all three** environments (`dev`, `staging`, `prod`).
- After a secret changes in Infisical, recreate the local containers with `infisical run --env=dev -- docker compose up -d --force-recreate` (once the Compose file exists). A running container does not get the new secret.
- Never commit real secrets. `.env.example` lists the variable names only.
- A pre-commit hook blocks commits with secrets. It uses Gitleaks `v8.30.1`. Run `pre-commit install` once after you clone the repo. CI runs the same scan on each pull request and on pushes to `dev` and `main`. See `.github/workflows/secrets.yml`.
- `.infisical.json` (created by `infisical init`) is per-developer local config and is **not committed**. After `infisical login`, run `infisical init` once to select the SlotLock project locally; see `SETUP.md` / `ONBOARDING.md` for the full flow.

### If a secret is committed by mistake

Do these steps in this order:

1. Revoke the secret at its provider. Do this first. Revoke means the provider rejects the old secret.
2. Issue a new secret at the provider.
3. Update the new secret in Infisical in the correct environment (`dev`, `staging`, or `prod`).
4. Recreate the containers so they read the new secret at start. Use `infisical run --env=dev -- docker compose up -d --force-recreate` locally (once the Compose file exists). For staging and prod, let the Render sync deploy the new secret. Do not edit secrets in Render.
5. Review the access logs at the provider and in the app. Look for use of the old secret.
6. Remove the secret from git history if it is still in the repo. Revoke first, because deletion alone does not make the secret safe. People can still copy the old secret from old commits or clones.

## Contributing

1. Pick a ticket and create a branch from `dev`
2. Write tests alongside the change
3. Open a PR with the ticket key in the title
4. Get one review and a green pipeline before merging

## License

MIT. See [LICENSE](LICENSE).
