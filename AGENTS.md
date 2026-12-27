<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

# Project rules (do not remove)

- Do not change `.env` or `.env.*` files (except `.env.example`). Secrets and personal values live there; modifying them breaks local setup and CI. If a value is missing, ask the user or read from Infisical; never overwrite these files.
- Never reveal, print, or expose secret values (tokens, passwords, API keys, credentials) in chat, logs, commits, or PR content. Read secrets from Infisical or env vars without echoing them. If a secret is exposed, stop and tell the user to rotate it.

# PR body rules (do not remove)

Use these templates when creating or promoting a PR. Fill all sections. Never invent a ticket key; use `None` when there is none. Only use labels that already exist in the repo.

## Feature PR (base = dev)

```markdown
## Summary
**Why:** [Problem, bug, or business requirement]
**What:** [High-level technical approach and core changes]
**Impact:** [User-facing or system behavior change once merged]

- [Key implementation detail 1]
- [Key implementation detail 2]

## Jira
[Clickable link using JIRA_BASE_URL, e.g. [PROJ-123]($JIRA_BASE_URL/browse/PROJ-123), or "None"]

## Files changed
<details>
<summary>View diff stat</summary>

```text
[Paste stdout of git diff --stat "origin/$CONFIRMED_BASE..HEAD"]
```

</details>

## Breaking change
- [ ] No
- [ ] Yes — [describe migration steps or impacted consumers]

## Test plan
- [ ] [Automated test command run, e.g. `npm test` / `pytest`]
- [ ] [Manual verification step]

## Config, secrets & infra
- [ ] No new variables or infra changes
- [ ] Name added to `.env.example`
- [ ] Value added in Infisical (`dev`, `staging`, and `prod`)
- [ ] Database migration / feature flag required *(explain below)*

## Risk if this breaks
**[Low | Medium | High]** — [Blast radius, user impact, and rollback plan]

## Screenshots / Output *(optional)*
[Delete this section if there are no UI changes or relevant terminal/API logs]
```

## Promotion to staging (base = staging)

```markdown
## Summary
**Why:** Promote changes already merged to `dev` into `staging` for QA.
**What:** Commits in `dev` that are not in `staging` yet.
**Impact:** Staging gets the latest dev changes after merge.

## Changes included
- [List key commits or PRs being promoted]

## Verification
- [ ] Feature PR checks passed on `dev`
- [ ] Staging smoke check after merge (list command or manual step)

## Config, secrets & infra
- [ ] No new variables or infra changes
- [ ] Env/secrets already set in `staging` (if needed)
- [ ] Migration/feature flag noted below (if needed)

## Risk if this breaks
**[Low | Medium | High]** — [Blast radius, user impact, rollback plan]
```

## Promotion to production (base = main)

```markdown
## Summary
**Why:** Promote verified staging changes to `main` (production).
**What:** Commits in `staging` that are not in `main` yet.
**Impact:** Production gets the changes after merge and manual approval.

## Changes included
- [List key commits or PRs being promoted]

## Verification
- [ ] Staging verification completed
- [ ] Feature PR checks passed before promotion
- [ ] Rollback plan confirmed

## Config, secrets & infra
- [ ] No new variables or infra changes
- [ ] Env/secrets already set in `prod` (if needed)
- [ ] Migration/feature flag noted below (if needed)

## Risk if this breaks
**[Low | Medium | High]** — [Blast radius, user impact, rollback plan]
```

## PR body notes

- Fill Why/What/Impact; list key implementation details as bullets.
- Jira: clickable link when a ticket key exists, otherwise `None`.
- Files changed: paste `git diff --stat "origin/$CONFIRMED_BASE..HEAD"` inside the details block.
- Breaking change: tick No or Yes; if Yes, describe migration steps or impacted consumers.
- Test plan: list exact commands run and their results. Docs-only: "Docs/ignore-only change. No code checks run." plus the diff stat.
- Config, secrets & infra: tick each box that applies; if a DB migration or feature flag is required, explain below.
- Risk: pick Low, Medium, or High; state blast radius, user impact, and rollback plan.
- Screenshots / Output: optional; delete if no UI changes or relevant logs.
- Promotion PRs (dev->staging, staging->main): use the promotion templates above; assign to the authenticated user; the `Promotion PR metadata` workflow adds `Promotion` plus `Staging`/`Production` labels automatically.
- Kody AI (and other bots or agents) must not overwrite or edit the existing PR body. If there is additional information to add, append it to the end of the PR body. Do not replace existing content.
