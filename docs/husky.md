# Husky Git Hooks

SlotLock uses [Husky](https://typicode.github.io/husky/) (v9) to run git hooks from `package.json`. The hooks enforce secret scanning, commit-message format, and branch naming. They complement the Gitleaks pre-commit scan; they do not replace it.

## What runs where

| Hook | File | What it does |
| --- | --- | --- |
| `pre-commit` | `.husky/pre-commit` | Runs `pre-commit run gitleaks` (Gitleaks v8.30.1) using `.pre-commit-config.yaml`. Blocks commits that contain secrets. |
| `commit-msg` | `.husky/commit-msg` | Extracts a Jira ticket (`SLK-NNN`) from the branch name and requires it in the commit message. Exempts `chore: auto-commit (...)` messages. Limits the subject to 74 characters. Then runs `commitlint` (conventional commits). |
| `pre-push` | `.husky/pre-push` | Validates the branch name matches `<name>/<type-or-ticket>/<short-desc>` and is at most 175 characters (for example `kryss/SLK-123/add-login`). Skips protected branches: `main`, `master`, `dev`, `staging`, and detached HEAD. |

`commitlint` config: `commitlint.config.js` extends `@commitlint/config-conventional`.

A `post-commit` hook that ran `npm test` was removed: it ran the full Docker/Artisan suite after every commit, which cannot protect the commit and fails when the app container is not running.

## Prerequisites

- Node 22 and npm (checked by `scripts/preflight.sh`).
- `pre-commit` CLI for the Gitleaks scan (checked by `scripts/preflight.sh`).

## Setup (once per clone)

```bash
npm install          # installs Husky hooks via the "prepare" script
git config commit.template .gitmessage   # optional: load the commit message template
```

`npm install` creates `.husky/_/` (Husky internals, gitignored) and activates the tracked hooks. No `pre-commit install` is needed once Husky is active; `.pre-commit-config.yaml` stays as the scan source Husky calls.

## How each hook behaves

### pre-commit (secret scan)

Runs on every commit. If Gitleaks finds a secret, the commit is blocked. Fix the leak (remove the secret, revoke it at the provider) and commit again. See the README section "If a secret is committed by mistake".

### commit-msg (ticket + conventional format)

1. Reads the current branch name.
2. If a ticket like `SLK-123` is present, the commit message must contain it.
3. `chore: auto-commit (...)` messages are exempt from the ticket check.
4. `commitlint` then enforces conventional-commit format (`feat:`, `fix:`, `docs:`, etc.).
5. The commit subject must be at most 74 characters long.

Example accepted message on branch `kryss/SLK-123/add-login`:

```text
feat: add login form (SLK-123)
```

### pre-push (branch name)

Runs on `git push`. Protected branches pass. Other branches must match `<name>/<type-or-ticket>/<short-desc>` using lowercase letters, digits, dots, underscores, and hyphens, and must be at most 175 characters long.

Accepted: `kryss/SLK-123/add-login`, `kryss/feat/add-login`.
Rejected: `SLK-123-short-description`, `myBranch`, or any name longer than 175 characters.

## Skip hooks for one commit

```bash
git commit --no-verify
# or
HUSKY=0 git commit ...
```

Use this only for emergencies. The hooks exist to catch secrets and format errors before they reach CI.

## CI

`.github/workflows/compliance-spec.yml` runs `npm ci` and checks commit messages with `commitlint`. It does not exercise the ticket or branch-naming rules, which depend on the branch context.

## Files

- `.husky/pre-commit`
- `.husky/commit-msg`
- `.husky/pre-push`
- `commitlint.config.js`
- `package.json` (`prepare`, `test` scripts)
- `.pre-commit-config.yaml`
- `.gitmessage`
- `scripts/preflight.sh` (node/npm/pre-commit checks)

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| `husky: command not found` | Node/npm missing or `npm install` not run | Install Node 22, run `npm install` |
| Commit blocked: "commit message must include SLK-..." | Branch has a ticket but message lacks it | Add the ticket key to the message |
| Commit blocked by commitlint | Message not conventional | Use a type prefix: `feat:`, `fix:`, `docs:`, `chore:`, etc. |
| Commit blocked: "commit message is too long..." | Commit subject has more than 74 characters | Shorten the subject (max 74 characters) |
| Push blocked: "branch name must match..." | Branch name format wrong | Rename the branch to `<name>/<type-or-ticket>/<short-desc>` |
| Push blocked: "branch name is too long..." | Branch name has more than 175 characters | Rename the branch to a shorter name (max 175 characters) |
| Gitleaks blocks commit | Secret detected in staged files | Remove the secret; revoke at provider if already pushed |
| Hooks not running after clone | `npm install` not run, or `.husky/_/` missing | Run `npm install` |

## Related

- `README.md` — Development workflow and branch naming.
- `ONBOARDING.md` Phase 1.2 and 5.2 — clone setup and branch workflow.
- `.github/workflows/quality.yml`, `security.yml`, `compliance-spec.yml`, `verification.yml` — CI checks.
- `.github/workflows/secrets.yml` — Gitleaks scan in CI.