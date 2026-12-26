# SLK-35 CI Workflow Organization Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reorganize `.github/workflows/ci.yml` so job names are stable, one aggregate `ci-status` job means "CI passed", the commit check lints real commits, action pins and timeouts are consistent, and the workflow is documented.

**Architecture:** Rename the three existing jobs to `shell`, `compose`, `commits`; add an aggregate `ci-status` job with `if: always()` that fails on any non-success result. Add a concurrency group that cancels superseded PR runs only. Add a committed `.env.ci` fixture with non-secret local-safe values for Compose validation. Document jobs and the rename rule in `docs/ci.md`.

**Tech Stack:** GitHub Actions, Docker Compose, commitlint, ShellCheck, Node 22, npm.

**Spec:** User request "[Phase 2] Organize the CI workflow: stable job names, one required status job, real commit check".

## Global Constraints

- Top-level `permissions: contents: read`; no secrets added to the workflow.
- Job ids and display names: `shell` / "Shell scripts", `compose` / "Compose config", `commits` / "Commit format", `ci-status` / "CI status".
- `ci-status` uses `if: always()`, `needs: [shell, compose, commits]`, fails if any needed job is not `success` (failed, cancelled, or skipped all count as failure).
- SLK-19 and SLK-30 add their jobs to the `ci-status` needs list; only `ci-status` is made a required check.
- No new checks added here: no Pint, Larastan, Pest, Docker build, or audits (those belong to SLK-19, SLK-29, SLK-30).
- SLK-17 has merged and `docker-compose.yml` exists, so the "no Compose file" skip branch is dead code; delete it in Task 4 (keep only the comment noting why it was removed).
- Concurrency group per workflow and ref; cancel superseded runs on pull requests only, never on pushes to `dev` or `main`.
- `timeout-minutes: 10` on every job.
- `actions/checkout@v7.0.1` (exact tag, matching `secrets.yml`); `actions/setup-node@v4.4.0` (exact tag, last v4 release).
- `cache: npm` on `setup-node`.
- Commit check lints real commits (merge commits are preserved, so per-commit convention applies): fetch-depth 0, base-to-head range. PR: `--from base.sha --to head.sha`; push: `--from before --to sha` (or `--last 1` for a new branch).
- Compose validation runs `docker compose --env-file .env.ci -f <file> config --quiet` with a committed `.env.ci` holding non-secret local-safe values (`.env.example` stays names-only per `docs/local-setup.md`).
- `HUSKY=0` is not set by `npm ci` on its own; add `env: { HUSKY: '0' }` to the `npm ci` step in the `commits` job so Husky skips hook installation in CI (matches `docs/jira-branch-link.md`).

## Review Focus

- A needed job that is skipped or cancelled must make `ci-status` fail, not pass. Covered by Task 2.
- Two pushes to one PR branch cancel the earlier run; a push to `dev` or `main` is never cancelled. Covered by Task 7.
- A non-conventional commit or PR commit fails the `commits` job; a conventional one passes. Covered by Task 5.
- Missing personal Jira variables or a bad commit message still leaves the workflow honest about which job failed. Covered by Task 2 and Task 5.

---

### Task 1: Rename jobs and ids per the table

**Files:**
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: nothing new.
- Produces: job ids `shell`, `compose`, `commits` with display names "Shell scripts", "Compose config", "Commit format"; top-level `permissions: contents: read` unchanged.

- [ ] **Step 1: Rename `preflight` to `shell` ("Shell scripts")**

Rename the job key and its `name:`. Keep all steps (shell syntax, ShellCheck, preflight tests).

- [ ] **Step 2: Rename `compose-validate` to `compose` ("Compose config")**

Rename the job key and its `name:`. Keep the compose-find and validate steps (the skip branch is deleted in Task 4).

- [ ] **Step 3: Rename `node-hooks` to `commits` ("Commit format")**

Rename the job key and its `name:`. Keep checkout, setup-node, npm ci, commit check, and Jira smoke test (commit check changes in Task 5).

- [ ] **Step 4: Verify the YAML parses and job keys match**

Run: `python3 -c "import yaml,sys; d=yaml.safe_load(open('.github/workflows/ci.yml')); print(sorted(d['jobs'].keys())); print({k:d['jobs'][k].get('name') for k in d['jobs']})"`.
Expected: keys `['commits', 'compose', 'shell']` (plus `ci-status` after Task 2) and matching display names.

---

### Task 2: Add the `ci-status` aggregate job

**Files:**
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: results of `shell`, `compose`, `commits`.
- Produces: job id `ci-status`, display name "CI status", `if: always()`, `needs: [shell, compose, commits]`.

- [ ] **Step 1: Add the `ci-status` job**

```yaml
ci-status:
  name: CI status
  if: always()
  needs: [shell, compose, commits]
  runs-on: ubuntu-latest
  timeout-minutes: 10
  steps:
    - name: Report checks not added yet
      run: |
        {
          echo "### Not run yet"
          echo "- Pint, Larastan, tests, Docker build: no Laravel app yet."
        } >> "$GITHUB_STEP_SUMMARY"
    - name: Verify all required jobs succeeded
      run: |
        for result in "${{ needs.shell.result }}" "${{ needs.compose.result }}" "${{ needs.commits.result }}"; do
          if [ "$result" != "success" ]; then
            echo "::error::A required job did not succeed (result: $result)"
            exit 1
          fi
        done
        echo "All required jobs succeeded."
```

- [ ] **Step 2: Verify the aggregate fails on non-success**

Run: `python3 -c "import yaml; d=yaml.safe_load(open('.github/workflows/ci.yml')); j=d['jobs']['ci-status']; print(j['if'], j['needs'])"`.
Expected: `always()` and `['shell', 'compose', 'commits']`.

---

### Task 3: Move the "not added yet" notice into `ci-status`

**Files:**
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: the notice text from the old Compose job.
- Produces: the notice lives only in `ci-status` (Task 2 already places it there); the Compose job no longer prints it.

- [ ] **Step 1: Remove the "Report checks not added yet" step from the `compose` job**

Delete that step and its `run:` block from `compose`. Confirm it appears only in `ci-status`.

- [ ] **Step 2: Verify single occurrence**

Run: `grep -n "Not run yet" .github/workflows/ci.yml`.
Expected: one match, inside `ci-status`.

---

### Task 4: Compose validation with `--env-file`

**Files:**
- Create: `.env.ci`
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: non-secret local-safe values from `docs/local-setup.md`.
- Produces: `.env.ci` (committed, non-secret) and a compose validate step using `--env-file .env.ci`.

- [ ] **Step 1: Create `.env.ci` with non-secret local-safe values**

Use the local-safe values from `docs/local-setup.md` (DB_CONNECTION=mongodb, MONGODB_URI=mongodb://mongo:27017/slotlock?replicaSet=rs0, MONGODB_DATABASE=slotlock, REDIS_HOST=redis, CACHE_STORE=redis, QUEUE_CONNECTION=redis, SESSION_DRIVER=redis, plus the optional defaults). Keep `APP_KEY` and `REDIS_PASSWORD` empty.

- [ ] **Step 2: Update the validate step to use `--env-file`**

Change the run to `docker compose --env-file .env.ci -f "$COMPOSE_FILE_PATH" config --quiet`.

- [ ] **Step 3: Delete the now-dead skip branch**

SLK-17 has merged and `docker-compose.yml` exists, so remove the `exists == 'false'` skip step and its "Report skipped checks" step. Add a one-line comment: `# Skip branch removed: SLK-17 merged and docker-compose.yml now exists.`

- [ ] **Step 4: Verify the env file resolves required vars**

Run: `docker compose --env-file .env.ci -f docker-compose.yml config --quiet && echo OK`.
Expected: exit 0 (no required `${VAR:?}` vars in the current file, so it passes; the flag is in place for SLK-12).

---

### Task 5: Real commit check (base-to-head range)

**Files:**
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: `github.event.pull_request.base.sha`, `github.event.pull_request.head.sha`, `github.event.before`, `github.sha`, `github.event_name`.
- Produces: a `commits` job step that runs commitlint over the real commit range.

- [ ] **Step 1: Set `fetch-depth: 0` on checkout in the `commits` job**

Add `with: fetch-depth: 0` to the checkout step so the base commit is available.

- [ ] **Step 2: Replace the hard-coded echo with a range-based check**

```yaml
- name: Check commit message format
  env:
    EVENT_NAME: ${{ github.event_name }}
    BASE_SHA: ${{ github.event.pull_request.base.sha }}
    PR_HEAD_SHA: ${{ github.event.pull_request.head.sha }}
    PUSH_SHA: ${{ github.sha }}
    BEFORE_SHA: ${{ github.event.before }}
  run: |
    set -euo pipefail
    if [ "$EVENT_NAME" = "pull_request" ]; then
      npx commitlint --config commitlint.config.js --from "$BASE_SHA" --to "$PR_HEAD_SHA"
    elif [ "$BEFORE_SHA" = "0000000000000000000000000000000000000000" ]; then
      npx commitlint --config commitlint.config.js --last 1
    else
      npx commitlint --config commitlint.config.js --from "$BEFORE_SHA" --to "$PUSH_SHA"
    fi
```

- [ ] **Step 3: Keep the Jira branch-link smoke test**

Retain `node --test tests/jira-branch-link.test.js` with its env vars.

- [ ] **Step 4: Verify commitlint accepts the range locally**

Run: `git log --oneline -3 && npx commitlint --config commitlint.config.js --from HEAD~2 --to HEAD`.
Expected: exit 0 (recent commits are conventional).

---

### Task 6: Pin `actions/setup-node` and confirm pins match `secrets.yml`

**Files:**
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: `secrets.yml` pins (`actions/checkout@v7.0.1`).
- Produces: `actions/setup-node@v4.4.0` in the `commits` job; checkout stays `@v7.0.1` everywhere.

- [ ] **Step 1: Pin setup-node to `v4.4.0`**

Change `uses: actions/setup-node@v4` to `uses: actions/setup-node@v4.4.0` in the `commits` job.

- [ ] **Step 2: Confirm checkout pin matches `secrets.yml`**

Run: `grep -R "actions/checkout" .github/workflows/`.
Expected: every occurrence is `actions/checkout@v7.0.1`, including `secrets.yml`.

- [ ] **Step 3: Add `cache: npm` to setup-node**

Add `cache: npm` under `with:`.

---

### Task 7: Concurrency group, timeouts, and npm cache

**Files:**
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: `github.workflow`, `github.ref`, `github.event_name`.
- Produces: top-level `concurrency` block; `timeout-minutes: 10` on every job.

- [ ] **Step 1: Add the concurrency block**

```yaml
concurrency:
  group: ${{ github.workflow }}-${{ github.ref }}
  cancel-in-progress: ${{ github.event_name == 'pull_request' }}
```

- [ ] **Step 2: Add `timeout-minutes: 10` to every job**

Add `timeout-minutes: 10` to `shell`, `compose`, `commits`, and `ci-status`.

- [ ] **Step 3: Verify concurrency cancels only on PRs**

Run: `python3 -c "import yaml; d=yaml.safe_load(open('.github/workflows/ci.yml')); print(d.get('concurrency'))"`.
Expected: group present and `cancel-in-progress` is the PR-only expression.

---

### Task 8: Add `docs/ci.md`

**Files:**
- Create: `docs/ci.md`

**Interfaces:**
- Consumes: job table from the spec.
- Produces: `docs/ci.md` with a job table (id, display name, purpose, required or not), how to add a job, and the rename rule.

- [ ] **Step 1: Write `docs/ci.md`**

Include: a job table listing `shell`/Shell scripts, `compose`/Compose config, `commits`/Commit format, `ci-status`/CI status with purpose and "required?" (only `ci-status` is required); a "How to add a job" section (add to workflow, add to `ci-status` needs list, update docs); and the rule that renaming a job means updating the required checks in branch protection.

- [ ] **Step 2: Verify the file exists and renders**

Run: `test -f docs/ci.md && echo OK`.

---

### Task 9: Note on SLK-19

**Files:**
- None (external ticket comment)

**Interfaces:**
- Consumes: nothing.
- Produces: a comment on SLK-19.

- [ ] **Step 1: Leave a comment on SLK-19**

Post a comment on SLK-19: "Require `ci-status` instead of each job. Wait for SLK-35 and SLK-27 before marking required." (Manual action; no code change.)

---

## Self-review notes

- Spec coverage: job renames (Task 1), notice move (Task 3), aggregate job (Task 2), compose --env-file + skip (Task 4), commit check (Task 5), pin (Task 6), concurrency/timeouts/cache (Task 7), docs (Task 8), SLK-19 note (Task 9). All implementation tasks covered.
- Type consistency: job ids and display names match the table in every task.
- Review Focus items each map to a task and its tests.
- Proportion: tasks are small; no full workflow body is transcribed beyond the changed steps.