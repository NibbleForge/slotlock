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

### Start the local data services

Install Docker with the Compose plugin and Git. Preflight checks listening ports with `ss` (from iproute2) on Linux and WSL, or `lsof` on macOS. See [Tooling setup](SETUP.md) for platform-specific setup.

From the repository root:

```bash
./scripts/preflight.sh
./scripts/kill-ports.sh
docker compose up -d --wait
docker compose ps
```

On Windows (PowerShell), free the ports first with `./scripts/kill-ports.ps1` (or `node scripts/kill-compose-ports.mjs`) before `docker compose up -d --wait`.

Auto-select the secret source with the wrapper: `npm run docker:up` (or `sh scripts/compose.sh up -d --wait` / `./scripts/compose.ps1 up -d --wait`). It uses Infisical when `.infisical.json` is present and secrets load; otherwise it falls back to `.env`.
On `up`, the wrapper adds `--force-recreate` by default when it uses Infisical (so rotated secrets are picked up); set `FORCE_RECREATE=0` to disable, or `FORCE_RECREATE=1` to force it on the `.env` path.

The stack runs three authentication-free services for local development only. All published ports bind to IPv4 loopback.

| Service | Image | Host endpoint | Compose endpoint |
|---|---|---|---|
| MongoDB | `mongo:8.0.40` | `127.0.0.1:27018` | `mongo:27017` |
| Redis | `redis:7.4.12-alpine` | `127.0.0.1:6379` | `redis:6379` |
| Mailpit | `axllent/mailpit:v1.31.0` | SMTP `127.0.0.1:1025`, UI [http://127.0.0.1:8025](http://127.0.0.1:8025) | SMTP `mailpit:1025` |

The MongoDB health check initializes `rs0` on first boot and waits for its sole member, `mongo:27017`, to become PRIMARY. It checks the same topology on subsequent starts. Redis reports healthy when its probe receives `PONG`.

```bash
docker compose exec -T mongo mongosh --quiet --eval 'const s = rs.status(); printjson({ set: s.set, members: s.members.map(m => ({ name: m.name, state: m.stateStr })) })'
docker compose exec -T redis redis-cli ping
```

- Compose clients use `mongodb://mongo:27017/slotlock?replicaSet=rs0`.
- Host clients use `mongodb://127.0.0.1:27018/slotlock?replicaSet=rs0&directConnection=true`.
- Configure local email with `MAIL_MAILER=smtp`, `MAIL_PORT=1025`, and `MAIL_HOST=mailpit` on the Compose network or `MAIL_HOST=127.0.0.1` on the host.

Run `docker compose stop` to stop the containers or `docker compose down` to remove the containers and network. Both preserve the project-scoped `mongo-data` volume. Adding `--volumes` to `down` deletes that volume, including MongoDB documents and replica set metadata.

### Application setup

PHP 8.4, Laravel 13, and Node.js 22 LTS are the approved versions. The application runs with `docker compose up -d --wait` (app service waits on healthy mongo/redis) or `php artisan serve`. Generate `APP_KEY` with `php artisan key:generate --show` and store it in Infisical in all three environments (`dev`, `staging`, `prod`); for local-only use, put it in `.env` (never commit). The app uses the [SLK-15 configuration contract](docs/configuration.md) with Infisical or the [local fallback](docs/local-setup.md). See the [Husky guide](docs/husky.md) for hook setup.

Use the [local reset and seed workflow](docs/local-setup.md#reset-and-seed) to install the provisional indexes, seed the demo data, or restore the fixtures.

#### Frontend dev server

- Dev server: `docker compose exec app npm run dev`
- Host URL: `http://127.0.0.1:5173`
- Production build: `docker compose exec app npm run build` (also runs in the Docker build)
- Sample page: `http://127.0.0.1:8000/sample`

## Project documentation

- [Project plan](docs/project-plan.md) — scope, architecture, backlog, delivery plan, and risks
- Architecture Decision Records: why key decisions were made (planned; not in this repo yet)
- ADR-008 will be written by the lead architect before the booking-lock spike starts.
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

### Code quality (local)

Larastan runs at level 5. Run the local checks in the app container:

```bash
docker compose exec app composer run lint
docker compose exec app composer run lint:fix
docker compose exec app composer run analyse
```

## Configuration and secrets

- Secrets are managed in Infisical (`dev`, `staging`, `prod`) and synced to Render.
- Edit secrets only in Infisical; the sync is one-way (Infisical to Render), so changes made directly in Render are not reflected back and will be lost.
- **New variable rule:** in the same PR, add the name to `.env.example` *and* add the value in Infisical in **all three** environments (`dev`, `staging`, `prod`).
- Once application services are wired, recreate them after an Infisical change with `infisical run --env=dev -- docker compose up -d --force-recreate`. Running containers retain their startup environment.
- Never commit real secrets. `.env.example` lists the variable names only.
- A pre-commit hook blocks commits with secrets. It uses Gitleaks `v8.30.1`. Run `pre-commit install` once after you clone the repo. CI runs the same scan on each pull request and on pushes to `dev` and `main`. See `.github/workflows/secrets.yml`.
- `.infisical.json` (created by `infisical init`) is per-developer local config and is **not committed**. After `infisical login`, run `infisical init` once to select the SlotLock project locally; see `SETUP.md` / `ONBOARDING.md` for the full flow.

### If a secret is committed by mistake

Do these steps in this order:

1. Revoke the secret at its provider. Do this first. Revoke means the provider rejects the old secret.
2. Issue a new secret at the provider.
3. Update the new secret in Infisical in the correct environment (`dev`, `staging`, or `prod`).
4. Once application services are wired, recreate them locally with `infisical run --env=dev -- docker compose up -d --force-recreate` to read the new secret. For staging and prod, let the Render sync deploy the new secret. Do not edit secrets in Render.
5. Review the access logs at the provider and in the app. Look for use of the old secret.
6. Remove the secret from git history if it is still in the repo. Revoke first, because deletion alone does not make the secret safe. People can still copy the old secret from old commits or clones.

## Contributing

1. Pick a ticket and create a branch from `dev`
2. Write tests alongside the change
3. Open a PR with the ticket key in the title
4. Get one review and a green pipeline before merging

## License

MIT. See [LICENSE](LICENSE).
