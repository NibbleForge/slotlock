# CI

This document describes the GitHub Actions workflow in `.github/workflows/ci.yml`.

## Jobs

| Job id | Display name | Purpose | Required? |
|---|---|---|---|
| `quality` | Quality | Shell syntax check, ShellCheck, preflight tests | No (covered by `ci-status`) |
| `security` | Security | Gitleaks secret scan | No (covered by `ci-status`) |
| `compliance-spec` | Compliance & Spec | Config contract test, Compose validation, commit format, Jira smoke test | No (covered by `ci-status`) |
| `verification` | Verification | Pest against MongoDB replica set rs0 and Redis | No (covered by `ci-status`) |
| `build` | Build | Docker image build (includes Composer install and Vite asset build) | No (covered by `ci-status`) |
| `audit` | Audit | Composer and npm dependency audit; fails on high/critical, reports lower severities | No (covered by `ci-status`) |
| `ci-status` | CI status | Aggregate status job; fails if any needed job is not `success` | Yes (only this job is a required check) |

Only `ci-status` is made a required check in branch protection.

## Job graph

```mermaid
flowchart LR
    Q[Quality] --> CS[CI status]
    S[Security] --> CS
    C[Compliance & Spec] --> CS
    V[Verification] --> CS
    B[Build] --> CS
    A[Audit] --> CS
```

## Static analysis and style

- Pint runs in the `verification` job (`composer run lint`) and locally via `composer run lint`.
- PHPStan (via Larastan) runs in the `verification` job and locally via `composer run analyse`.
- Config: `phpstan.neon.dist` (level 5, paths `app/`, `config/`, `database/`, `routes/`, `tests/`).

## How to add a job

1. Add the job to `.github/workflows/ci.yml` with `timeout-minutes: 10`.
2. Add the new job id to the `ci-status` `needs` list.
3. Add the `result` check to the `ci-status` "Verify all required jobs succeeded" step.
4. Update the job table in this document.
5. Update the "Not run yet" notice in `ci-status` if applicable.

## Rename rule

Renaming a job means updating the required checks in branch protection. The job id is the stable identifier; display names can change but the id must stay consistent with `ci-status` needs and branch protection settings. If you rename a job, update branch protection to require the new name.
