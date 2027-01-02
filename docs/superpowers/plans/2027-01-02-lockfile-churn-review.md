# Lockfile Churn Review Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make large `package-lock.json` changes easy to review and keep CI install checks in place.

**Architecture:** No code change. Confirm `npm ci` already runs in CI and in the Docker build, then handle dependency/lockfile updates in a focused PR so the lock diff can be reviewed on its own.

**Tech Stack:** GitHub Actions (`.github/workflows/ci.yml`), Docker (`Dockerfile`), npm (`package-lock.json`).

**Spec:** find-issues audit on dev (2026-12-31), DEBT-05 (reported range: `origin/main...origin/dev`, `package-lock.json` 1922 insertions / 1514 deletions).

## Global Constraints

- Do not mix dependency/lockfile updates with unrelated feature work.
- Keep `npm ci` (not `npm install`) as the install command in CI and image builds.
- Do not treat the lockfile line count as a bug by itself; review the actual dependency changes.

## Review Focus

- `npm ci` removed from a CI job or the Docker build → install is no longer lockfile-strict; a drifted lockfile can pass unnoticed.
- Dependency bump PR also contains feature code → lock diff is hard to review and risky changes can hide.
- Lock diff includes unexpected package adds/removals or registry/URL changes → possible unwanted transitive change; confirm before merge.

---

### Task 1: Confirm lockfile-strict install checks

**Files:**
- Modify: none
- Test: `.github/workflows/ci.yml`, `Dockerfile`

**Interfaces:**
- Consumes: existing CI jobs and Docker build.
- Produces: evidence that lockfile-strict install is already enforced; no code change.

- [ ] **Step 1: Confirm `npm ci` is used in CI and Docker**

Run: `rg -n "npm ci" .github/workflows/ci.yml Dockerfile`
Expected: matches in `ci.yml` (Compliance & Spec install step and Verification frontend install step) and in `Dockerfile`.

- [ ] **Step 2: Confirm no `npm install` is used for CI/build installs**

Run: `rg -n "npm install" .github/workflows/ci.yml Dockerfile`
Expected: no output.

- [ ] **Step 3: Record the result**

If both checks match: no CI/build change. The "keep npm ci verification in CI" part of DEBT-05 is already satisfied.
If a check fails: restore `npm ci` in the missing file/job (or remove `npm install`), then run Step 1 and Step 2 again.

### Task 2: Review lockfile churn in a focused PR

**Files:**
- Modify: `package-lock.json` (only when a dependency update is intended)
- Test: CI `Compliance & Spec`, `Verification`, and `Build` jobs

**Interfaces:**
- Consumes: Task 1 evidence that CI enforces `npm ci`.
- Produces: a dependency-update PR whose lock diff is reviewable.

- [ ] **Step 1: Isolate the change**

Put dependency/version changes and the resulting `package-lock.json` update in their own PR. Do not include unrelated code changes.

- [ ] **Step 2: Review the lock diff**

For the reported DEBT-05 range (`origin/main...origin/dev`):
`git diff --stat origin/main...origin/dev -- package.json package-lock.json`
`git diff origin/main...origin/dev -- package.json package-lock.json`

For a dependency-update PR, use the same two commands with `origin/dev...HEAD`.

Expected: only intended dependency files changed.
Check: package names, versions, registry URLs, and added/removed transitive packages match the intended update.

- [ ] **Step 3: Verify with CI**

Push the branch and confirm these checks pass: `Compliance & Spec` (runs `npm ci`), `Verification` (runs `npm ci` and `npm run build`), and `Build` (Docker build runs `npm ci && npm run build`).

- [ ] **Step 4: Commit (only if a dependency update was made)**

```bash
git add package.json package-lock.json
git commit -m "chore(deps): update npm dependencies"
```
