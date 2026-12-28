# SLK-19 CI Gates and Required Checks Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make Pint, Larastan, Pest, Docker build, and dependency audits real CI gates, then make `CI status` the only required check.

**Architecture:** Reuse the existing `ci.yml` jobs. Add a Pint step to `verification` (PHP/Composer already installed). Add `build` (Docker build) and `audit` (Composer/npm, fail on high/critical only) jobs, then wire both into `ci-status` and `docs/ci.md`. Branch-protection changes and PR proof are manual after CI passes.

**Tech Stack:** GitHub Actions, Docker, PHP 8.4, Composer, Node 22, Pint, Larastan, Pest.

**Spec:** SLK-19 ticket (user request). SLK-27 (branch name). SLK-29 (Pint/Larastan config). SLK-30 (Pest + MongoDB rs0 + Redis CI values).

## Global Constraints

- Real gates only: no skip because the app is missing. Pest and Larastan already run in `verification` (SLK-30/SLK-29); do not redo them.
- Triggers stay `pull_request` and `push` on `[dev, main]` (SLK-27 settled `dev` as canonical).
- `ci-status` stays the only required check. Add new jobs to `ci-status` `needs` and result loop.
- `permissions: contents: read`. `timeout-minutes: 10` on every job. Pin actions to exact tags already used in this repo.
- `composer audit` and `npm audit`: fail on high or critical advisories; report lower advisories without failing the build.
- Docker build must include the asset build (the `Dockerfile` already runs `npm ci && npm run build`).
- No new secrets. No `.env` / `.env.*` edits (except no file changes needed). Do not add required checks until SLK-27 is done and the jobs pass for real.

## Review Focus

- Pint step missing from CI leaves style regressions unblocked. (Task 1)
- A new job not listed in `ci-status` `needs` can fail without blocking merge. (Task 2, Task 3)
- Audit step that exits non-zero on low/moderate breaks the "report lower ones" rule; audit step that always exits 0 hides high/critical. (Task 3)
- Docker build that skips the image build does not prove assets build in the image. (Task 2)
- Required checks added before jobs are green block normal PRs. (Task 4)

---

### Task 1: Add Pint to CI

**Files:**
- Modify: `.github/workflows/ci.yml`
- Modify: `docs/ci.md`

**Interfaces:**
- Consumes: `composer run lint` (`vendor/bin/pint --test`), `quality`/`verification` jobs already in `ci.yml`.
- Produces: `verification` runs Pint for real; "Not run yet" no longer lists Pint.

- [ ] **Step 1: Add a Pint step to `verification`**

In `.github/workflows/ci.yml`, inside job `verification`, add after `Install dependencies` and before `Run PHPStan`:

```yaml
      - name: Run Pint
        run: composer run lint
```

- [ ] **Step 2: Update the "Not run yet" notice**

In the `ci-status` job, replace the notice body with:

```yaml
      - name: Report checks not added yet
        run: |
          {
            echo "### Not run yet"
            echo "- Docker build and dependency audits: added by follow-up steps in this ticket."
          } >> "$GITHUB_STEP_SUMMARY"
```

(If Task 2/3 are done in the same change, set this to the real remaining items or remove stale items.)

- [ ] **Step 3: Update `docs/ci.md`**

Change the static analysis section to say Pint runs in `verification` and locally:

```markdown
## Static analysis and style

- Pint runs in the `verification` job (`composer run lint`) and locally via `composer run lint`.
- PHPStan (via Larastan) runs in the `verification` job and locally via `composer run analyse`.
- Config: `phpstan.neon.dist` (level 5, paths `app/`, `config/`, `database/`, `routes/`, `tests/`).
```

- [ ] **Step 4: Verify the YAML still parses**

Run: `python3 -c "import yaml; d=yaml.safe_load(open('.github/workflows/ci.yml')); steps=[s['name'] for s in d['jobs']['verification']['steps']]; print('Run Pint' in steps, 'Run PHPStan' in steps)"`
Expected: `True True`

- [ ] **Step 5: Commit**

```bash
git add .github/workflows/ci.yml docs/ci.md
git commit -m "ci(SLK-19): run Pint in verification"
```

### Task 2: Add Docker build gate

**Files:**
- Modify: `.github/workflows/ci.yml`
- Modify: `docs/ci.md`

**Interfaces:**
- Consumes: `Dockerfile` (runs `composer install` and `npm ci && npm run build`).
- Produces: job id `build`, display name `Build`, wired into `ci-status`.

- [ ] **Step 1: Add the `build` job**

Add after `verification` in `.github/workflows/ci.yml`:

```yaml
  # +----------------------------------------------------------+
  # | BUILD                                                    |
  # | Docker image build (includes asset build)                |
  # +----------------------------------------------------------+
  build:
    name: Build
    runs-on: ubuntu-latest
    timeout-minutes: 10
    steps:
      - name: Check out repository
        uses: actions/checkout@v7.0.1

      - name: Build Docker image
        run: docker build -t slotlock:ci .
```

- [ ] **Step 2: Wire `build` into `ci-status`**

In `ci-status`:
- change `needs: [quality, security, compliance-spec, verification]` to `needs: [quality, security, compliance-spec, verification, build]`
- add `"${{ needs.build.result }}"` to the result loop.

- [ ] **Step 3: Update docs and notice**

In `docs/ci.md`, add row:

| `build` | Build | Docker image build (includes Composer install and Vite asset build) | No (covered by `ci-status`) |

Update the job graph to include `Build -> CI status`. Update the "Not run yet" notice to remove Docker build (leave only dependency audits if Task 3 is not done yet).

- [ ] **Step 4: Verify YAML and wiring**

Run: `python3 -c "import yaml; d=yaml.safe_load(open('.github/workflows/ci.yml')); print(d['jobs']['ci-status']['needs'])"`
Expected: list includes `build`.

- [ ] **Step 5: Commit**

```bash
git add .github/workflows/ci.yml docs/ci.md
git commit -m "ci(SLK-19): add Docker build gate"
```

### Task 3: Add dependency audit gate

**Files:**
- Modify: `.github/workflows/ci.yml`
- Modify: `docs/ci.md`

**Interfaces:**
- Consumes: `composer.lock`, `package-lock.json`.
- Produces: job id `audit`, display name `Audit`, wired into `ci-status`; fails on high/critical only.

- [ ] **Step 1: Add the `audit` job**

Add after `build` in `.github/workflows/ci.yml`:

```yaml
  # +----------------------------------------------------------+
  # | AUDIT                                                    |
  # | Dependency audit (fail on high/critical only)            |
  # +----------------------------------------------------------+
  audit:
    name: Audit
    runs-on: ubuntu-latest
    timeout-minutes: 10
    steps:
      - name: Check out repository
        uses: actions/checkout@v7.0.1

      - name: Set up PHP
        uses: shivammathur/setup-php@2.41.0
        with:
          php-version: '8.4'
          coverage: none

      - name: Set up Node
        uses: actions/setup-node@v4.4.0
        with:
          node-version: 22
          cache: npm

      - name: Audit Composer dependencies
        run: |
          set +e
          composer audit --locked --format=json > /tmp/composer-audit.json
          rc=$?
          set -e
          if [ ! -s /tmp/composer-audit.json ]; then
            echo "::error::composer audit did not produce JSON (exit $rc)"
            exit 1
          fi
          php -r '
          $d = json_decode(file_get_contents("/tmp/composer-audit.json"), true);
          if (!is_array($d)) { fwrite(STDERR, "Invalid composer audit JSON\n"); exit(1); }
          $advisories = $d["advisories"] ?? [];
          $bad = 0;
          foreach ($advisories as $package => $items) {
              foreach ((array) $items as $adv) {
                  $severity = strtolower((string) ($adv["severity"] ?? "unknown"));
                  $title = (string) ($adv["title"] ?? "advisory");
                  $cve = (string) ($adv["cve"] ?? "");
                  $id = $cve !== "" ? $cve : (string) ($adv["advisoryId"] ?? "");
                  $label = $id !== "" ? " (" . $id . ")" : "";
                  echo $package . ": " . $title . $label . " [severity=" . $severity . "]" . PHP_EOL;
                  if (in_array($severity, ["high", "critical"], true)) { $bad = 1; }
              }
          }
          if ($advisories === []) { echo "No Composer advisories." . PHP_EOL; }
          if ($bad === 1) { fwrite(STDERR, "High or critical Composer advisories found." . PHP_EOL); exit(1); }
          echo "No high or critical Composer advisories." . PHP_EOL;
          '

      - name: Audit npm dependencies
        run: npm audit --audit-level=high
```

- [ ] **Step 2: Wire `audit` into `ci-status`**

In `ci-status`:
- change `needs` to include `audit` (after `build`).
- add `"${{ needs.audit.result }}"` to the result loop.

- [ ] **Step 3: Update docs and notice**

In `docs/ci.md`, add row:

| `audit` | Audit | Composer and npm dependency audit; fails on high/critical, reports lower severities | No (covered by `ci-status`) |

Update the job graph to include `Audit -> CI status`. Update the "Not run yet" notice to:

```yaml
      - name: Report checks not added yet
        run: |
          {
            echo "### Not run yet"
            echo "- No pending CI gates from SLK-19."
          } >> "$GITHUB_STEP_SUMMARY"
```

Or remove the step if the team prefers no placeholder. Keep it only if it stays truthful.

- [ ] **Step 4: Verify YAML and wiring**

Run: `python3 -c "import yaml; d=yaml.safe_load(open('.github/workflows/ci.yml')); n=d['jobs']['ci-status']['needs']; print(n); print('audit' in n and 'build' in n)"`
Expected: needs include `quality, security, compliance-spec, verification, build, audit` and `True`.

- [ ] **Step 5: Commit**

```bash
git add .github/workflows/ci.yml docs/ci.md
git commit -m "ci(SLK-19): add dependency audit gate"
```

### Task 4: Manual checks (after CI is green)

**Files:**
- None (GitHub UI / ticket evidence)

- [ ] **Step 1: Confirm branch rules target `dev` and `main`**

In GitHub Settings -> Rules -> Rulesets, confirm the ruleset targets `dev` and `main` (SLK-27 settled `dev`). Do not add or change required checks until the new jobs pass for real.

- [ ] **Step 2: Make `CI status` the only required check**

After a PR shows `quality`, `security`, `compliance-spec`, `verification`, `build`, `audit`, and `ci-status` passing, set branch protection to require only `CI status` (not each job). Record the setting in the ticket.

- [ ] **Step 3: Prove a failing change is blocked**

Push a throwaway branch/PR with a deliberate failure (for example a Pint violation or a failing test). Capture a screenshot or PR link showing `CI status` failed and the merge blocked. Close the throwaway PR without merging. Add the evidence to SLK-19.

- [ ] **Step 4: Update SLK-19 ticket**

Attach the evidence link/screenshot and note that required checks were enabled only after the jobs passed.

## Notes

- Larastan and Pest are already real in `verification` (`composer run analyse`, `php artisan test --fail-on-empty-test-suite` with MongoDB rs0 + Redis). This plan does not change them.
- The `Dockerfile` already runs `npm ci && npm run build`, so the `build` job proves the asset build.
- `npm audit --audit-level=high` reports all advisories but exits non-zero only for high/critical. The Composer step reports every advisory and exits non-zero only for high/critical.
- If the team later splits workflows again, keep the aggregate `ci-status` gate and the rename rule from `docs/ci.md`.
