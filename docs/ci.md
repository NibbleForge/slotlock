# CI

This document describes the GitHub Actions workflow in `.github/workflows/ci.yml`.

## Jobs

| Job id | Display name | Purpose | Required? |
|---|---|---|---|
| `shell` | Shell scripts | Shell syntax check, ShellCheck, preflight tests | No (covered by `ci-status`) |
| `compose` | Compose config | Compose configuration validation | No (covered by `ci-status`) |
| `commits` | Commit format | Commit message format and Jira branch-link smoke test | No (covered by `ci-status`) |
| `tests` | Tests | Pest against MongoDB replica set rs0 and Redis | No (covered by `ci-status`) |
| `ci-status` | CI status | Aggregate status job; fails if any needed job is not `success` | Yes (only this job is a required check) |

Only `ci-status` is made a required check in branch protection. SLK-19 and SLK-30 add their jobs to the `ci-status` needs list; they are not required checks on their own.

## How to add a job

1. Add the job to `.github/workflows/ci.yml` with `timeout-minutes: 10`.
2. Add the new job id to the `ci-status` `needs` list.
3. Add the `result` check to the `ci-status` "Verify all required jobs succeeded" step.
4. Update the job table in this document.
5. Update the "Not run yet" notice in `ci-status` if applicable.

## Rename rule

Renaming a job means updating the required checks in branch protection. The job id is the stable identifier; display names can change but the id must stay consistent with `ci-status` needs and branch protection settings. If you rename a job, update branch protection to require the new name.
