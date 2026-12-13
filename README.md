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

### Run locally

```bash
git clone <repo-url>
cd slotlock
cp .env.example .env          # or use: infisical run -- <command>
docker compose up -d
```

The local compose setup runs the app, MongoDB as a **single-node replica set** (required for transactions), Redis, and Mailpit.

> The exact setup commands (migrations/index creation, seeding, app key, dev URLs) will be filled in during Sprint 0 once the Docker setup exists. Keep this section updated as part of that work.

### Run tests

```bash
docker compose exec app php artisan test
```

The suite includes **concurrency tests** that fire parallel booking requests at the same space and time and assert exactly one succeeds. These must pass before merging.

## Project documentation

- [Project plan](docs/project-plan.md): scope, architecture, backlog, delivery plan, risks
- [Architecture Decision Records](docs/adr/): why key decisions were made

## How double-booking is prevented

Bookings are stored as `[start, end)` UTC intervals. Creating a booking runs in a database transaction that serializes concurrent requests per space, checks for overlaps (including buffer time and blocked periods), and then inserts the booking. The final design is confirmed in ADR-008 after the Sprint 0 spike.

## Development workflow

- Tickets live in Jira. Branch names: `SLK-123-short-description`
- PR titles include the ticket key
- Every PR runs code style (Pint), static analysis (Larastan), tests against a MongoDB replica set, and a Docker build
- Merge to `develop` deploys to staging; merge to `main` deploys to production after manual approval
- Definition of Done: acceptance criteria met, tests passing, reviewed, deployed to staging

## Configuration and secrets

- Secrets are managed in Infisical (`dev`, `staging`, `prod`) and synced to Render.
- Edit secrets only in Infisical; the sync is one-way, so changes made directly in Render are not reflected back.
- Never commit real secrets. `.env.example` lists the variable names only.
- `.infisical.json` (created by `infisical init`) is per-developer local config and is **not committed**. After `infisical login`, run `infisical init` once to select the SlotLock project locally; see `SETUP.md` / `ONBOARDING.md` for the full flow.

## Contributing

1. Pick a ticket and create a branch from `develop`
2. Write tests alongside the change
3. Open a PR with the ticket key in the title
4. Get one review and a green pipeline before merging

## License

To be decided. Until a license is added, all rights are reserved.
