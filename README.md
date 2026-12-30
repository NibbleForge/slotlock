# SlotLock

Room and space rental management designed to prevent double-booking.

A web platform where customers discover spaces, check availability, and request hourly or daily bookings, and where small rental operators approve, track, and manage reservations in one place instead of messages and spreadsheets.

> **Status:** Pre-MVP. The Sprint 0 local foundation is available. The booking-lock spike and ADR-008 are pending. The features below describe the MVP target.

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

Out of scope for the MVP: online payments, customer accounts, recurring bookings, self-serve operator signup. See the [project plan](docs/project-plan.md) for the full roadmap.

## Tech stack

| Area | Choice |
|---|---|
| Framework | Laravel + Blade (Alpine.js, Tailwind, Vite) |
| Database | MongoDB replica set locally, with Atlas planned for hosting |
| Queue / cache | Redis locally, with a Redis-compatible hosted service planned |
| Containers | Docker |
| CI/CD | GitHub Actions |
| Hosting target | Render |
| Secrets | Infisical |
| Tickets | Jira |

## Getting started

<a id="start-the-local-data-services"></a>

### Start the local stack

Install Docker with the Compose plugin and Git. Preflight checks listening ports with `ss` (from iproute2) on Linux and WSL, or `lsof` on macOS. See [Tooling setup](SETUP.md) for platform-specific setup.

Follow [local setup](docs/local-setup.md) to choose a configuration source, run preflight and the port checks, build the image, and supply an application key. From the repository root, start and inspect the stack:

```bash
sh scripts/compose.sh up -d --wait
sh scripts/compose.sh ps
```

Use the SLK-28 Compose wrapper for all commands. On PowerShell, use `./scripts/compose.ps1` in place of `sh scripts/compose.sh`. By default it tries Infisical when `.infisical.json` is present and secrets load, then falls back to an existing `.env`. Set `SECRETS_SOURCE=env` for local shell exports or file-based configuration.
On `up`, the wrapper adds `--force-recreate` by default when it uses Infisical (so rotated secrets are picked up); set `FORCE_RECREATE=0` to disable, or `FORCE_RECREATE=1` to force it on the `.env` path.

The stack runs Laravel, a Redis queue worker, and three authentication-free data and mail services for local development. All published ports bind to IPv4 loopback.

| Service | Image | Host endpoint | Compose endpoint |
|---|---|---|---|
| MongoDB | `mongo:8.0.40` | `127.0.0.1:27018` | `mongo:27017` |
| Redis | `redis:7.4.12-alpine` | `127.0.0.1:6379` | `redis:6379` |
| Mailpit | `axllent/mailpit:v1.31.0` | SMTP `127.0.0.1:1025`, UI [http://127.0.0.1:8025](http://127.0.0.1:8025) | SMTP `mailpit:1025` |
| Laravel app | Built from `Dockerfile` | [http://127.0.0.1:8000](http://127.0.0.1:8000) | `app:8000` |
| Queue worker | Built from `Dockerfile` | — | Reads the Redis queue |

The MongoDB health check initializes `rs0` on first boot and waits for its sole member, `mongo:27017`, to become PRIMARY. It checks the same topology on subsequent starts. Redis reports healthy when its probe receives `PONG`.

```bash
sh scripts/compose.sh exec -T mongo mongosh --quiet --eval 'const s = rs.status(); printjson({ set: s.set, members: s.members.map(m => ({ name: m.name, state: m.stateStr })) })'
sh scripts/compose.sh exec -T redis redis-cli ping
curl -fsS http://127.0.0.1:8000/health
```

- Compose clients use `mongodb://mongo:27017/slotlock?replicaSet=rs0`.
- Host clients use `mongodb://127.0.0.1:27018/slotlock?replicaSet=rs0&directConnection=true`.
- Configure local email with `MAIL_MAILER=smtp`, `MAIL_PORT=1025`, and `MAIL_HOST=mailpit` on the Compose network or `MAIL_HOST=127.0.0.1` on the host.

Run `sh scripts/compose.sh stop` to stop the containers or `sh scripts/compose.sh down` to remove the containers and network. Both preserve the project-scoped `mongo-data` volume. Adding `--volumes` to `down` deletes that volume, including MongoDB documents and replica set metadata.

### Application setup

PHP 8.4, Laravel 13, and Node.js 22 LTS are the approved versions. The app and worker wait for healthy MongoDB and Redis and share the [SLK-15 configuration contract](docs/configuration.md). Use [local key generation](docs/local-setup.md#generate-the-local-application-key) for local values, and supply a distinct `APP_KEY` for each Infisical environment. Run the [migration command](docs/local-setup.md#5-run-migrations) once the local stack is healthy. There are no tracked application migrations. See the [Husky guide](docs/husky.md) for hook setup.

If you run PHP and Artisan directly on the host, `php artisan serve` uses the [host client settings](docs/local-setup.md#local-values-without-infisical).

Use the [local reset and seed workflow](docs/local-setup.md#reset-and-seed) to install the provisional indexes, seed the demo data, or restore the fixtures. Run the [local smoke test](docs/local-setup.md#run-the-smoke-test) to check the Redis worker and Mailpit. See the [isolated fresh-clone procedure](docs/local-setup.md#isolated-fresh-clone-check) and [SLK-21 verification report](docs/clean-machine-check.md).

#### Frontend dev server

- Dev server: `sh scripts/compose.sh exec app npm run dev`
- Host URL: `http://127.0.0.1:5173`
- Production build: `sh scripts/compose.sh exec app npm run build` (also runs in the Docker build)
- Sample page: `http://127.0.0.1:8000/sample`

Compose serves the source copied into the image. Rebuild and recreate the app to pick up host edits.

## Project documentation

- [Project plan](docs/project-plan.md) — scope, architecture, backlog, delivery plan, and risks
- Architecture Decision Records: why key decisions were made (planned; not in this repo yet)
- ADR-008 is pending and will record the booking-lock spike’s decision and evidence.
- Git hooks (Husky): setup, hooks, and troubleshooting — see [docs/husky.md](docs/husky.md)

## How double-booking is prevented

The planned design stores bookings as `[start, end)` UTC intervals and calls for serializing writes per space, checking overlaps including buffers and blocked periods, and inserting the booking inside a database transaction. SLK-28 verified transaction commit, rollback, and UTC date storage. The booking lock and its concurrency tests remain pending. The Sprint 0 spike will verify the design for ADR-008.

## Development workflow

- Tickets live in Jira. Branch names: `<name>/<type-or-ticket>/<short-desc>` (examples: `kryss/SLK-123/add-login`, `kryss/feat/add-login`)
- PR titles include the ticket key
- Full [CI](docs/ci.md) runs on PRs to `dev` and `main` and pushes to those branches. It includes Pint, Larastan, Pest with MongoDB `rs0` and Redis, Docker build, Gitleaks, dependency audits, and shell, configuration, and commit checks.
- Before merging a Dependabot PR, follow the normal review process, confirm required CI checks pass, and review compatibility and changelogs.
- `dev` is the canonical integration branch. Open feature PRs into `dev`, promote `dev` to `staging`, and promote `staging` to `main` after explicit approval. The [PR base check](.github/workflows/pr-base-check.yml) also runs on PRs to `staging`.
- Before promotion, review the included changes and verify the applicable CI workflows and required GitHub checks. Confirm staging readiness and Render deployment approvals with Kristian.
- Definition of Done: acceptance criteria met, tests passing, reviewed, and deployed to and verified on staging when applicable

### Code quality (local)

Larastan runs at level 5 using `phpstan.neon.dist`. Run the local checks in the app container:

```bash
sh scripts/compose.sh exec -T app composer run lint
sh scripts/compose.sh exec -T app composer run lint:fix
sh scripts/compose.sh exec -T app composer run analyse
```

## Configuration and secrets

- Secrets are managed in Infisical (`dev`, `staging`, `prod`) and synced to Render.
- Edit secrets only in Infisical; the sync is one-way (Infisical to Render), so changes made directly in Render are not reflected back and will be lost.
- **New variable rule:** in the same PR, add the name to `.env.example` *and* add the value in Infisical in **all three** environments (`dev`, `staging`, `prod`).
- After an Infisical change, rerun `sh scripts/compose.sh up -d --wait` in the same Infisical session to recreate the app and worker. Running containers retain their startup environment.
- Never commit real secrets. `.env.example` lists the variable names only.
- The [Husky pre-commit hook](docs/husky.md#pre-commit-secret-scan) runs Gitleaks `v8.30.1`. CI scans PRs targeting `dev` and `main` and pushes to those branches. See `.github/workflows/secrets.yml`.
- `.infisical.json` (created by `infisical init`) is per-developer local config and is **not committed**. After `infisical login`, run `infisical init` once to select the SlotLock project locally; see `SETUP.md` / `ONBOARDING.md` for the full flow.

### If a secret is committed by mistake

Do these steps in this order:

1. Revoke the secret at its provider. Do this first. Revoke means the provider rejects the old secret.
2. Issue a new secret at the provider.
3. Update the new secret in Infisical in the correct environment (`dev`, `staging`, or `prod`).
4. Recreate the local containers through the [same configuration source](docs/configuration.md#operational-rule). Coordinate hosted rotation with Kristian through the Infisical-to-Render sync.
5. Review the access logs at the provider and in the app. Look for use of the old secret.
6. Remove the secret from git history if it is still in the repo. Revoke first, because deletion alone does not make the secret safe. People can still copy the old secret from old commits or clones.

## Contributing

1. Pick a ticket and create a branch from `dev`
2. Write tests alongside the change
3. Open a PR with the ticket key in the title
4. Get one review and a green pipeline before merging

## License

MIT. See [LICENSE](LICENSE).
