---
name: create-pr
description: Creates a GitHub pull request for the current branch using the gh CLI. Use when the user asks to create, open, submit, or raise a PR / pull request. Never merges.
compatibility: "Requires git and authenticated gh CLI (repo scope). Default base: staging on dev, main on staging, otherwise dev. Step 2 needs Docker, Compose, PHP, and a Mongo replica set."
---

# Create a pull request

Version: 1.22, updated 2026-12-28. If this file has no version line, you read a stale copy: stop and report it.

## Guardrails

- Never push to or merge into `dev` or `main` directly, and never force-push. Never merge the PR.
- Default base is `staging` on `dev`, `main` on `staging`, otherwise `dev`. Use another base only if the user confirms it in Step 1.
- Stop on `main`, on `master`, or in detached HEAD (empty `git branch --show-current`). Allow `dev` only when the confirmed base is `staging`. Allow `staging` only when the confirmed base is `main`.
- Stage named files only. Never stage `.env`, `.env.*` (except `.env.example`), or `.infisical.json`.
- If a check fails, stop and report the command and error. Do not fix it silently.
- Stop on the first failing command. In bash, run blocks with `set -e` unless a line says otherwise. In PowerShell, check `$LASTEXITCODE` after each native command. The only commands allowed to fail are the `gh pr view` probes (fast path and Step 1), judged by their message, not their exit code; and Step 5a Jira actions, which are reported and skipped (see Step 5a) because the PR already exists by then.
- Always generate a PR body file before creating the PR. Use the PR body template below. Fill Summary (Why/What/Impact) from the change and commits, write the Jira section with a clickable link when a real ticket key (`<PROJECT>-<number>`, e.g. `SLK-123`) exists (otherwise `None`), write Test plan with exact commands/results or the fast-path note, complete the Config/secrets & infra checklist, and write Risk with a Low/Medium/High level.
- Link Jira only from a real ticket key (`<PROJECT>-<number>`, e.g. `SLK-123`) found in the branch name (Step 5a). Never invent a key or a Jira site. Step 5a now does two actions on that ticket: link the branch URL, and send the PR link to the ticket (as a remote link or as a comment).
- This skill never runs `gh pr merge`, never approves a PR, and never changes repository settings.
- Base branch rules: default base is `staging` on `dev`, `main` on `staging`, otherwise `dev`. Only use another base if the user confirms it in Step 1. If the user asks to target `main`, require explicit confirmation and warn that merging to `main` is usually done after staging verification (README/ONBOARDING). This skill still only opens the PR; it does not merge.
- Missing files behavior: if `Dockerfile`, any Compose file (`docker-compose.yml`, `compose.yml`, `compose.yaml`), or `composer.json` is missing, Step 2 cannot run. Do not stop. Name the missing files, skip all of Step 2, go to Step 3, and state in Step 3 and the PR body: “Local checks skipped: <missing files> absent. No code checks run.” (The fast path above already skips Step 2 and has its own wording.)
- Promotion mode: skip Step 2. Write in the body: `Promotion PR: no local code checks run. Tests already passed on the source branch via feature PRs.` Re-run checks only if the base moved or the user asks.

## Repo checks (SlotLock, when files exist)

Run these only when Step 1 did not say “local checks skipped” and the required files exist: a Compose file (`docker-compose.yml`, `compose.yml`, or `compose.yaml`), `composer.json`, and `Dockerfile` (for the final build). If the Compose file is absent, skip Step 2 entirely and carry the skip note into Step 3 and the PR body.

- **Order:** stage the named files first (Step 2 start), then run checks against that staged state.
- **Commands (intent and checks):**
  1. `docker compose config --services` must list `app` and `mongo`. If missing, stop. Do not guess names.
  2. `docker compose up -d --build` (tests must use the image built from staged files, not a stale image).
  3. `docker compose ps`.
  4. Mongo replica set ready: `docker compose exec -T mongo mongosh --quiet --eval 'rs.status().ok'` expected `1`; `docker compose exec -T mongo mongosh --quiet --eval 'rs.status().members[0].stateStr'` expected `PRIMARY`. If `rs.status()` errors, stop. Do not run booking tests on a standalone MongoDB.
  5. `docker compose exec -T app ./vendor/bin/pint --test` (report only; it does not fix files).
  6. `docker compose exec -T app ./vendor/bin/phpstan analyse --memory-limit=1G`.
  7. `docker compose exec -T app php artisan test`.
  8. `docker build -t slotlock:local .`.
- **Booking-related (when applicable):** if changed files or the diff match `Booking|booking|Concurrency` (case-insensitive), or the user says it is booking-related (ask if unsure), repeat concurrency tests 20 times and stop at the first failure. Use `--filter=Concurrency`. Bash: `for i in $(seq 1 20); do docker compose exec -T app php artisan test --filter=Concurrency || { echo "concurrency run $i failed"; exit 1; }; done`. PowerShell: loop `$i` from 1 to 20, run the same command, and if `$LASTEXITCODE -ne 0`, print the failure and `exit 1`.
- **If a check fails:** stop, report the exact command and error. Do not skip tests, do not weaken assertions, do not hide errors.
- **After tests, before Step 3 confirmation:** re-check `git diff --name-only` and `git ls-files --others --exclude-standard`. If a staged file also appears as changed content above, stop, re-stage it by name, and re-run Step 2. Unrelated unstaged or untracked files do not stop this step, but name them in the confirmation and leave them unstaged.

## Secret scanning and hooks (detailed)

- The custom scan (Step 4) looks only at added lines (`+`, except `+++` file headers) and matches secret-like patterns: a value after `:` or `=`, a private key header, or known token prefixes. A normal word such as “token” or “secret” in a sentence does **not** match. “Scan clean” means only that the pattern found nothing; it does not prove no secrets exist.
- If a match is found: stop, show the match, and ask the user. If it is a real secret, stop and do not commit. If the user confirms it is not a real secret, proceed only after that explicit confirmation and note it in your report.
- Also rely on pre-commit Gitleaks (`.pre-commit-config.yaml`, v8.30.1) locally. Run `pre-commit run gitleaks --all-files` when practical, or ensure `pre-commit install` was done. CI may run a secrets workflow. Do not treat the skill scan as a replacement for these.
- Never stage `.env`, `.env.*` (except `.env.example`), or `.infisical.json`. If any appears staged, unstage it and stop/warn per guardrails.

## Pre-push hygiene (recommended)

Before Step 5 (push):

- `git status --short` should show only intended changes for this PR. If unrelated changes exist, ask the user to split them into another PR or commit strategy; do not include them.
- Optional sanity check: run `./scripts/preflight.sh` (fast). It checks tools, tracked secret files, and `.env` ignore. It does not start containers and does not replace Step 2.
- If `origin/<branch>` already exists, check ahead/behind/diverged (already in Step 5). Never force-push.

## Base branch rules (clearer)

- Default base is `staging` on `dev`, `main` on `staging`, otherwise `dev`. Only use another base if the user confirms it in Step 1.
- If the user asks to target `main`, require explicit confirmation and warn: “Merging to `main` is usually done after staging verification (see README/ONBOARDING).” This skill still only opens the PR; it does not merge.
- If the user asks to create a PR and the chosen base is not `dev`, direct the PR onto `dev` instead, unless the user explicitly confirms a different base in Step 1.
- If the user asks to create a PR against `dev`, that PR is a promotion candidate: direct it onto `staging`, not `dev`, unless the user explicitly confirms a different base in Step 1.
- If the user asks to create a PR against `staging`, that PR is a promotion candidate: direct it onto `main`, not `staging`, unless the user explicitly confirms a different base in Step 1.
- If the base has moved (`git rev-list --left-right --count HEAD...origin/<base>` shows the right side > 0): show counts, ask the user to continue or rebase by hand first. This skill does not rebase.
- If the user chooses to rebase outside this skill, tell them the manual command pattern: `git fetch origin && git rebase origin/<base>` (resolve conflicts, then re-run checks). Do not execute it here.

## PR metadata: assignee and labels (optional but recommended)

- **Assignee:** default to the authenticated user. Resolve the login first with `gh api user --jq .login` and pass `--assignee <login>` (more reliable than `@me`, which some `gh` versions fail to resolve). If the user names another assignee, use that name instead. If resolution fails, skip assignee and report the skip.
- **Reviewers:** default to the reviewers listed in `.github/CODEOWNERS` (e.g. `@NibbleForge/nibbleforge-devs`). Confirm with the user before adding. Use `--reviewer <name>` for each confirmed reviewer; skip if none confirmed and report the skip.
- **Labels:** optional. Infer from the branch line. First strip a leading owner segment and any ticket segment (e.g. `SLK-123`) from `<name>/SLK-<number>/sample-branch-line`. Then match the remaining words/prefix:
  - `feat/` or `feature/` (or `feat-`/`feature-`, or words like `add`) -> `Feature`
  - `fix/` or `bugfix/` (or `fix-`/`bugfix-`) -> `Bug`
  - `hotfix/` (or `hotfix-`) -> `Hotfix`
  - `docs/` or `docs-`) -> `Documentation`
  - `refactor/` (or `refactor-`) -> `Refactor`
  - `chore/` (or `chore-`) -> `Chore`
  - `test/` or `tests/` (or `test-`/`tests-`) -> `Test`
  - `perf/` (or `perf-`) -> `Performance`
  - `security/` (or `security-`) -> `Security`
  - `ci/` or `workflow/` (or `ci-`/`workflow-`) -> `CI`
- If no prefix matches, guess from branch words: docs/readme -> `Documentation`; fix/bug -> `Bug`; feat/add -> `Feature`; refactor -> `Refactor`; test -> `Test`; perf -> `Performance`; security -> `Security`; ci/workflow -> `CI`; config/setup/lint/tooling/build/chore -> `Chore`. Pick only labels that clearly fit. If still unclear, ask the user.
- **Commit messages (feature PRs into `dev` only):** also read commit subjects with `git log origin/$CONFIRMED_BASE..HEAD --format=%s`. For each subject, match the same mapping (conventional prefix like `feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `perf:`, `ci:`, `chore:`, `build:`, `security:`, `hotfix:`, or clear words in the subject). Add every label that clearly matches any commit. Keep branch-derived labels too. Deduplicate. Do not add labels for promotion PRs unless the user asks.
- **Label safety:** only use labels that already exist in the GitHub repo. Before adding `--label`, check with `gh label list` (or rely on `gh pr create` error). If a label is missing, skip it and report the skip. Do not create labels from this skill.
- **Breaking change:** if the user says the PR is a breaking change, add the `Breaking change` label only if it exists; otherwise report the skip.
- **Multiple labels:** pass each with its own `--label` flag. If none apply, create the PR with no labels.

## Common failures (quick reference)

- `gh` missing or not logged in: run `gh auth login` (needs `repo` scope).
- `origin/dev` missing: ask the user to choose a base; do not guess.
- Mongo replica set not PRIMARY or `rs.status()` fails: re-init per ONBOARDING Phase 2; ensure `MONGODB_URI` includes `replicaSet=rs0` when used.
- PHPStan memory: use `--memory-limit=1G` (already in commands).
- Port conflicts (27017, 6379, 8025): stop the local service or change Compose ports. Note only; do not auto-edit files.
- Flaky concurrency test: treat as a bug; do not merge. Re-run with the 20x loop and investigate.

## Fast path: docs-only files, no flagged file (direct)

Run these quick checks first (bash; in PowerShell run the same git/gh commands one by one, checking `$LASTEXITCODE` after each). Do not use `set -e` in this block: the `gh pr view` probe may fail with “no pull requests found”, and that is success. Judge it by its message. Any other error: stop and report it.

First set `CONFIRMED_BASE`. Default is `staging` on `dev`, `main` on `staging`, otherwise `dev`. If the default base does not exist, stop and ask the user to choose a base, then set `CONFIRMED_BASE` to that choice. Do not run the diff with an invalid base.

```bash
git fetch origin --prune
BRANCH=$(git branch --show-current)
# Default base by branch (promotion mode: dev->staging, staging->main).
if [ "$BRANCH" = "dev" ]; then CONFIRMED_BASE=staging; elif [ "$BRANCH" = "staging" ]; then CONFIRMED_BASE=main; else CONFIRMED_BASE=dev; fi
if ! git rev-parse --verify "origin/$CONFIRMED_BASE" >/dev/null 2>&1; then
  echo "MISSING_BASE: origin/$CONFIRMED_BASE not found. Ask the user to choose a base."
  echo "After the user chooses, run: CONFIRMED_BASE=<chosen-base>; git rev-parse --verify \"origin/$CONFIRMED_BASE\" >/dev/null && echo \"$CONFIRMED_BASE\" > /tmp/pr-confirmed-base"
  exit 1
fi
echo "$CONFIRMED_BASE" > /tmp/pr-confirmed-base
if [ -z "$BRANCH" ] || [ "$BRANCH" = "main" ] || [ "$BRANCH" = "master" ]; then echo "STOP: bad branch '$BRANCH'"; exit 1; fi
if [ "$BRANCH" = "dev" ] && [ "$CONFIRMED_BASE" != "staging" ]; then echo "STOP: dev source is allowed only for a promotion PR to staging"; exit 1; fi
if [ "$BRANCH" = "staging" ] && [ "$CONFIRMED_BASE" != "main" ]; then echo "STOP: staging source is allowed only for a promotion PR to main"; exit 1; fi
gh auth status                     # stop if not logged in
pr_out=$(gh pr view "$BRANCH" --json number,title,url,state 2>&1) || true   # keep stderr; judge by message
echo "$pr_out"   # JSON output = a PR exists: stop and report its URL. Text with "no pull requests found" = continue. Any other text = stop and report it.
git diff --name-only "origin/$CONFIRMED_BASE..HEAD" # committed files ahead of the confirmed base
git status --porcelain -z          # uncommitted files, NUL-separated (safe for names with spaces)
```

PowerShell: write the confirmed base to `$env:TEMP\pr-confirmed-base` (`Set-Content "$env:TEMP\pr-confirmed-base" $CONFIRMED_BASE`) instead of `/tmp/pr-confirmed-base`.

Files match in two groups:

- **Safe:** path ends in `.md`, or is under `docs/` and is not a script or code file. Check both: the file has no executable bit (`test -x <file>` is false) and its extension is not in this list: `.sh`, `.bash`, `.py`, `.js`, `.ts`, `.php`, `.yml`, `.yaml`, `.json`, `.toml`. A file under `docs/` with one of those extensions, or with the executable bit set, is not safe; use the normal path.
- **Flagged:** `.gitattributes`, `.dockerignore`, `.gitignore`, or `.ignore` (any folder) can change what Git tracks or what Docker builds. They are **not** direct. Show their diff, wait for the user to confirm, and if `.dockerignore` changed and a `Dockerfile` exists, run `docker build -t slotlock:local .` first. Note the confirm and build result in the body.

Eligibility:

- Every **committed** file ahead of the base must be safe, or flagged-and-confirmed above. If any committed file does not match, use the normal path.
- **Uncommitted** safe files join the fast path and are committed. Uncommitted files that do not match stay unstaged, are named in your report, and do not block the fast path. If there is nothing to put in the PR (no committed and no matching uncommitted files), stop.
- A secret file (`.env*` except `.env.example`, `.infisical.json`) never matches.
- `.gitignore` is flagged, never safe: a bad rule can hide files from Git. The same rule applies to `.ignore`.
- Promotion mode (`dev`→`staging` or `staging`→`main`) always uses the normal path. Skip the fast-path eligibility check. Reason: the diff is usually code already reviewed in feature PRs.

If eligible, not in promotion mode, and no flagged file is unconfirmed, create the PR directly:

- Skip the reviewer question, the ticket-key question, both confirmations in Steps 1 and 3, the missing-file stop, and all Step 2 code checks.
- Title and commit subject: use `<ticket-key>: <short>` only if the branch or user request has a real ticket key. If there is no key, use a short subject with no prefix. Never invent a key. Write the Jira section with `None` if there is no key.
- Stage only the matching files by name (Step 4, including both secret scans: staged diff and committed range ahead of the base), commit if there are matching uncommitted files, push (Step 5), and create the PR with the confirmed base.
- In the body, write in Test plan: `- [ ] Docs/ignore-only change. No code checks run.` plus the `git diff --stat "origin/$CONFIRMED_BASE..HEAD"` result. For a flagged file, add its confirmation/build result.
- Then do Step 5a (Jira branch and PR links, if the branch name has a ticket key — `<PROJECT>-<number>`, e.g. `SLK-123`), then Step 6 (CI poll and mergeable check). Direct does not mean merge; one review still applies.

If any committed file does not match, do not use this path. Use Steps 1–6 for the whole change. Never stage non-matching files on the fast path.

## Steps

### 1. Check state, then first confirmation (draft, no test results yet)

```bash
git fetch origin --prune
BRANCH=$(git branch --show-current)
if [ -z "$BRANCH" ] || [ "$BRANCH" = "main" ] || [ "$BRANCH" = "master" ]; then echo "STOP: bad branch '$BRANCH'"; exit 1; fi
gh auth status
git status --short
git branch -r --list 'origin/dev' 'origin/staging' 'origin/main' 'origin/master'
pr_out=$(gh pr view "$BRANCH" --json number,title,url,state 2>&1) || true   # keep stderr; judge by message
echo "$pr_out"   # JSON = a PR exists: stop and report its URL. "no pull requests found" = continue. Any other text = stop and report it.
git diff --cached --name-only      # files already staged; list them in the confirmation
for f in Dockerfile docker-compose.yml compose.yml compose.yaml composer.json phpstan.neon phpstan.neon.dist .env.example; do test -e "$f" && echo "found: $f" || echo "missing: $f"; done   # missing is a report, not a stop by itself; the rules below decide
```

Set `CONFIRMED_BASE` only after you know the base exists:

```bash
# Default base by branch (promotion mode: dev->staging, staging->main).
if [ "$BRANCH" = "dev" ]; then CONFIRMED_BASE=staging; elif [ "$BRANCH" = "staging" ]; then CONFIRMED_BASE=main; else CONFIRMED_BASE=dev; fi
if ! git rev-parse --verify "origin/$CONFIRMED_BASE" >/dev/null 2>&1; then
  echo "MISSING_BASE: origin/$CONFIRMED_BASE not found. Ask the user to choose a base, set CONFIRMED_BASE to that choice, verify it exists, then re-run this block before the two git lines below."
  exit 1
fi
if [ "$BRANCH" = "dev" ] && [ "$CONFIRMED_BASE" != "staging" ]; then echo "STOP: dev source is allowed only for a promotion PR to staging"; exit 1; fi
if [ "$BRANCH" = "staging" ] && [ "$CONFIRMED_BASE" != "main" ]; then echo "STOP: staging source is allowed only for a promotion PR to main"; exit 1; fi
echo "$CONFIRMED_BASE" > /tmp/pr-confirmed-base   # save the choice so later steps survive a restart
# In Step 5, before use, reload it with no fallback (missing file = stop and re-run Step 1): CONFIRMED_BASE=$(cat /tmp/pr-confirmed-base 2>/dev/null); test -n "$CONFIRMED_BASE" || { echo "STOP: no confirmed base saved. Re-run Step 1."; exit 1; }
# PowerShell: Set-Content "$env:TEMP\pr-confirmed-base" $CONFIRMED_BASE ; reload with $CONFIRMED_BASE = (Get-Content "$env:TEMP\pr-confirmed-base" -ErrorAction Stop).Trim()
git log "origin/$CONFIRMED_BASE..HEAD" --oneline
git rev-list --left-right --count "HEAD...origin/$CONFIRMED_BASE"
```

Rules:

- If a PR already exists, report its URL and state. Do not create a second PR.
- If `origin/dev` is missing, ask the user to choose the base. Do not guess. Set `CONFIRMED_BASE` to the chosen base for all later commands.
- If the right number in the `rev-list` output is not 0, the base has new commits after the branch point. The left number counts commits only in `HEAD`. The right number counts commits only in `origin/$CONFIRMED_BASE`. A non-zero right number means the branch started from an older base. Show it in the confirmation and ask: continue, or rebase by hand first? This skill does not rebase.
- Promotion mode requires a clean working tree. If promotion mode and `git status --short` is not empty, stop and ask the user to commit or stash the changes before opening the promotion PR.
- If files are already staged (`git diff --cached --name-only` is not empty), list them in the confirmation. Ask: include them in this PR, or unstage them first? Do not mix them in silently.
- If the branch has no ticket key (e.g. `kryss/feat/add-repo-hygiene-rules`), ask for it. Never invent one. A ticket key in the branch means a `<PROJECT>-<number>` key anywhere in the name — `SLK-123` is one, and so is `APP-45` or `PROJ-9`: `printf '%s\n' "$BRANCH" | grep -Eoi '[A-Z]{2,}-[0-9]+' | sort -u`. One key: that is the ticket key for the title, body, and Step 5a link. More than one distinct key: ask the user which ticket this PR is for; do not link all of them silently. No key: ask the user, as above, and show the branch-word draft title with the question. Draft title from branch words: drop the leading owner segment, drop one leading feat/fix/chore/docs/refactor/test/hotfix prefix word, turn `-` and `_` into spaces, keep the remaining words as-is.
- If `Dockerfile`, a Compose file (`docker-compose.yml`, `compose.yml`, or `compose.yaml`), or `composer.json` is missing, Step 2 local checks cannot run. Do not stop. Name the missing files, skip all of Step 2, go to Step 3, and in Step 3 and the PR body write “Local checks skipped: <missing files> absent. No code checks run.” (Skip this only on the fast path above, which already skips Step 2.)
- Ask: “Who reviews this PR?” Read `.github/CODEOWNERS` (if present) and propose its reviewers (e.g. `@NibbleForge/nibbleforge-devs`) as the default; confirm with the user before adding. Use `--reviewer <name>` in Step 5 for each confirmed reviewer.
- Booking-related means: changed files or the diff match `Booking|booking|Concurrency` (case-insensitive), or the user says it is booking-related. If unsure, ask the user.

Show branch, base, ticket key, draft title and body, uncommitted files, the base-moved count, assignee, reviewers, labels, and the `git log origin/$CONFIRMED_BASE..HEAD` list. Wait for confirmation.

### 2. Stage first, then run checks before commit

If Step 1 said local checks are skipped (missing `Dockerfile`, Compose file, or `composer.json`): do not run this step. Go to Step 3 and carry the skip note into the PR body.

If promotion mode (`dev`→`staging` or `staging`→`main`): do not run this step. Write in the body: `Promotion PR: no local code checks run. Tests already passed on the source branch via feature PRs.`

Stage the named files first, so the checks test exactly what will be committed. Pint runs with `--test` only. It reports errors; it does not fix files. If the user approves a Pint fix, re-stage the fixed files and run Step 2 again before commit.

```bash
set -e
git add <file1> <file2>      # name each file, never -A
git diff --cached --stat
git diff --name-only         # unstaged changes to tracked files
git status --short           # all leftovers, staged and unstaged
git ls-files --others --exclude-standard   # untracked files; `git diff` alone misses these
# If a file is staged and also listed as unstaged or untracked above, stop and report it.
```

```bash
set -e
docker compose config --services   # must list app and mongo. If missing, stop. Do not guess names.
docker compose up -d --build   # --build: tests must run the image built from the staged files, not a stale image
docker compose ps
docker compose exec -T mongo mongosh --quiet --eval 'rs.status().ok'                  # expected: 1
docker compose exec -T mongo mongosh --quiet --eval 'rs.status().members[0].stateStr' # expected: PRIMARY
```

An error from `rs.status()` means the replica set is not ready or not started. Stop and report the exact error. Do not run booking tests on a standalone MongoDB.

```bash
set -e
docker compose exec -T app ./vendor/bin/pint --test
docker compose exec -T app ./vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec -T app php artisan test
docker build -t slotlock:local .
```

If booking-related, also repeat concurrency tests 20 times; stop at first failure and make the step fail. Bash (the `exit 1` is important: `|| break` alone exits the loop with success and hides the failure):

```bash
for i in $(seq 1 20); do
  docker compose exec -T app php artisan test --filter=Concurrency || { echo "concurrency run $i failed"; exit 1; }
done
```

PowerShell:

```powershell
for ($i = 1; $i -le 20; $i++) {
  docker compose exec -T app php artisan test --filter=Concurrency
  if ($LASTEXITCODE -ne 0) { Write-Host "concurrency run $i failed"; exit 1 }
}
```

### 3. Second confirmation, with real test results

Before this step, re-check that no file changed during the test run:

```bash
git diff --name-only                 # unstaged changes to tracked files
git ls-files --others --exclude-standard   # new untracked files
```

Stop only if a file that is staged also appears above: its staged copy is stale. Re-stage it by name and run Step 2 again. Do not confirm with a stale staged copy. Unrelated unstaged or untracked files do not stop this step; name them in the confirmation and leave them unstaged.

Show the final title, final body with actual Step 2 commands and results, staged file list (`git diff --cached --stat`), base, assignee, reviewers, and labels. Wait for confirmation before commit, push, or create.

### 4. Secret scan, then commit the staged files

Scan the staged diff first. A docs file can contain a secret. The pattern is narrow on purpose: it looks for a secret value after `:` or `=`, a private key header, or a known token prefix. A normal word such as “token” or “secret” in a sentence does **not** match. If the scan finds a match, stop, show the match, and ask the user. Proceed only if the user confirms it is not a real secret. If it is a real secret, stop and do not commit. “Scan clean” means only that the pattern found nothing. The pipe keeps only added lines (lines starting with `+`, except the `+++` file header), so deleting a secret does not trigger a false stop.  The pattern allows spaces and quotes after `:` or `=`, so `password: value` and `"token": "value"` are caught. It still does not match a bare word like token in a sentence. The Bash pattern writes the single quote as `'"'"'` inside the single-quoted string. Do not simplify it to `["']`: the shell ends the string at the inner quote and the pattern changes. **PowerShell must not copy the Bash pattern** — `Select-String` takes a .NET regex, and Bash quote-escaping breaks it. Use the PowerShell pattern below, which writes the quote plainly as `["']`. Always also scan committed files ahead of the base (second command below), on both the fast and normal paths. Bash:

```bash
set -o pipefail
diff_out=$(git diff --cached) || { echo "scan failed (git diff): stop and report it"; exit 1; }
scan_rc=0
printf '%s\n' "$diff_out" | grep '^+' | grep -Ev '^\+\+\+' | grep -Ein '(api[_-]?key|password|passwd|token)["'"'"']?\s*[:=]\s*["'"'"']?[^ \t"'"'"',}]+|BEGIN [A-Z ]*PRIVATE KEY|ghp_[A-Za-z0-9]|github_pat_|sk-[A-Za-z0-9]{10,}' || scan_rc=$?
if [ $scan_rc -eq 0 ]; then echo "SCAN MATCH: stop, show the match, ask the user"; exit 1; fi
if [ $scan_rc -eq 1 ]; then echo "scan clean (staged)"; else echo "scan failed (rc=$scan_rc): stop and report it"; exit 1; fi
# scan_rc 0 = match found: stop. scan_rc 1 = no match: clean. A failed `git diff` stops above. Never use `|| echo "scan clean"` alone.

diff_out=$(git diff "origin/$CONFIRMED_BASE..HEAD") || { echo "scan failed (git diff): stop and report it"; exit 1; }
scan_rc=0
printf '%s\n' "$diff_out" | grep '^+' | grep -Ev '^\+\+\+' | grep -Ein '(api[_-]?key|password|passwd|token)["'"'"']?\s*[:=]\s*["'"'"']?[^ \t"'"'"',}]+|BEGIN [A-Z ]*PRIVATE KEY|ghp_[A-Za-z0-9]|github_pat_|sk-[A-Za-z0-9]{10,}' || scan_rc=$?
if [ $scan_rc -eq 0 ]; then echo "SCAN MATCH: stop, show the match, ask the user"; exit 1; fi
if [ $scan_rc -eq 1 ]; then echo "scan clean (committed range)"; else echo "scan failed (rc=$scan_rc): stop and report it"; exit 1; fi

git commit -m "<ticket-key>: short description"   # use the confirmed key. If there is no ticket key, use a short subject with no prefix (see Step 5). Never invent a key.
```

PowerShell (use this pattern, not the Bash one):

```powershell
$pattern = '(api[_-]?key|password|passwd|token)["'']?\s*[:=]\s*["'']?[^\s"'',}]+|BEGIN [A-Z ]*PRIVATE KEY|ghp_[A-Za-z0-9]|github_pat_|sk-[A-Za-z0-9]{10,}'
$lines = git diff --cached | Where-Object { $_ -match '^\+' -and $_ -notmatch '^\+\+\+' }
$match = $lines | Select-String -Pattern $pattern
if ($match) { $match; Write-Host "SCAN MATCH: stop, show the match, ask the user"; exit 1 }
Write-Host "scan clean (staged)"
# committed range (both paths):
$lines = git diff "origin/$CONFIRMED_BASE..HEAD" | Where-Object { $_ -match '^\+' -and $_ -notmatch '^\+\+\+' }
$match = $lines | Select-String -Pattern $pattern
if ($match) { $match; Write-Host "SCAN MATCH: stop, show the match, ask the user"; exit 1 }
Write-Host "scan clean (committed range)"
```

Leave files that do not belong to this ticket unstaged, and name them in your report.

### 5. Push, then create the PR

Before push, if `origin/<branch>` exists, check behind/ahead. If behind or diverged, stop and report. Never force-push.

```bash
set -e
BRANCH=$(git branch --show-current)
if [ -z "$BRANCH" ] || [ "$BRANCH" = "main" ] || [ "$BRANCH" = "master" ]; then echo "STOP: bad branch '$BRANCH'"; exit 1; fi
CONFIRMED_BASE=$(cat /tmp/pr-confirmed-base 2>/dev/null)   # reload the Step 1 choice; shell variables do not survive a restart. No fallback: a missing file means confirm the base again in Step 1.
if [ -z "$CONFIRMED_BASE" ]; then echo "STOP: no confirmed base saved (/tmp/pr-confirmed-base missing). Re-run Step 1."; exit 1; fi
# PowerShell: $CONFIRMED_BASE = (Get-Content "$env:TEMP\pr-confirmed-base" -ErrorAction Stop).Trim() ; if (-not $CONFIRMED_BASE) { Write-Host "STOP: no confirmed base saved. Re-run Step 1."; exit 1 }
git rev-parse --verify "origin/$CONFIRMED_BASE" >/dev/null || { echo "MISSING_BASE: origin/$CONFIRMED_BASE not found. Stop and re-run Step 1."; exit 1; }
if [ "$BRANCH" = "dev" ] && [ "$CONFIRMED_BASE" != "staging" ]; then echo "STOP: dev source is allowed only for a promotion PR to staging"; exit 1; fi
if [ "$BRANCH" = "staging" ] && [ "$CONFIRMED_BASE" != "main" ]; then echo "STOP: staging source is allowed only for a promotion PR to main"; exit 1; fi
commits=$(git log "origin/$CONFIRMED_BASE..HEAD" --oneline)
if [ -z "$commits" ]; then echo "STOP: no commits ahead of origin/$CONFIRMED_BASE"; exit 1; fi
echo "$commits"
base_counts=$(git rev-list --left-right --count "HEAD...origin/$CONFIRMED_BASE")
base_left=$(echo "$base_counts" | awk '{print $1}'); base_right=$(echo "$base_counts" | awk '{print $2}')
if [ "$base_right" -ne 0 ]; then echo "STOP: source is behind origin/$CONFIRMED_BASE (ahead $base_left, behind $base_right). Update the source branch first."; exit 1; fi
if git rev-parse --verify "origin/$BRANCH" >/dev/null 2>&1; then
  counts=$(git rev-list --left-right --count "HEAD...origin/$BRANCH")
  left=$(echo "$counts" | awk '{print $1}'); right=$(echo "$counts" | awk '{print $2}')
  if [ "$right" -ne 0 ]; then echo "STOP: remote branch is behind or diverged (ahead $left, behind $right). Never force-push."; exit 1; fi
else
  echo "no remote branch yet: first push creates it"
fi
git push -u origin HEAD
```

Generate the PR body now. Use the feature PR body template when the base is `dev`. Use the Promotion to staging template when the base is `staging`. Use the Promotion to production template when the base is `main`. Fill Summary, Jira only if key (promotion PRs usually have no key), Test plan, Config/secrets, and Risk. Write the body to a temp file outside the repo. Linux/macOS: `BODY=$(mktemp)`. Windows PowerShell: `$BODY = Join-Path $env:TEMP ("pr-body-" + [guid]::NewGuid() + ".md")`. Delete the temp body after use.

Title: feature flow keeps the existing rule. Promotion: `Promote dev to staging` or `Promote staging to main` (no ticket prefix). Promotion PRs assign to the authenticated user; the `Promotion PR metadata` workflow adds `Promotion` plus `Staging`/`Production` labels automatically. Do not add extra labels unless the user asks.

Title rules (all paths): if there is a real ticket key, use `--title "<ticket-key>: short description"`. If there is no ticket key, use `--title "short description"` with no prefix. Never invent a key. The same rule applies to the commit subject in Step 4.

```bash
ASSIGNEE=$(gh api user --jq .login 2>/dev/null || true)
gh pr create \
  --base "$CONFIRMED_BASE" \
  --title "<ticket-key>: short description" \
  --body-file "$BODY" \
  ${ASSIGNEE:+--assignee "$ASSIGNEE"}
# Add --reviewer <name> for each confirmed reviewer (user-named or from .github/CODEOWNERS). Skip if none confirmed.
# Add --label "<label>" for each confirmed label (see “PR metadata: assignee and labels”). Skip missing labels and report the skip.
# With no ticket key: --title "short description" (no prefix)
# If assignee cannot be resolved, omit --assignee and report the skip.
```

`$CONFIRMED_BASE` is the base from Step 1. Never copy `dev` from an example.

### 5a. Link the branch to the Jira ticket, then send the PR link to that ticket (only when the branch has a ticket key)

Run this after Step 5 (the PR exists and the branch is pushed). Do not run it on a branch with no ticket key.

Before any Jira action in this step, run this command first to load Jira creds from Infisical (do not print or reveal any secret value):

```bash
infisical run --env=dev -- docker compose up -d --force-recreate
```

Then use Jira creds from Infisical for the ticket link. If Jira creds are not in Infisical, read them from `.env` (`JIRA_BASE_URL`, `JIRA_EMAIL`, `JIRA_API_TOKEN`) without printing or exposing them.

```bash
set -e
BRANCH=$(git branch --show-current)
TICKET_KEYS=$(printf '%s\n' "$BRANCH" | grep -Eoi '[A-Z]{2,}-[0-9]+' | sort -u || true)
KEY_COUNT=$(printf '%s\n' "$TICKET_KEYS" | sed '/^$/d' | wc -l | tr -d ' ')
if [ "$KEY_COUNT" -eq 0 ]; then
  echo "No ticket key in branch name: skip Jira link and PR-link posting."
  exit 0
fi
if [ "$KEY_COUNT" -gt 1 ]; then
  echo "STOP: more than one ticket key in branch name ($TICKET_KEYS). Ask the user which ticket to link."
  exit 1
fi
TICKET_KEY="$TICKET_KEYS"
REMOTE_URL=$(git remote get-url origin)
# Convert SSH or HTTPS remote to a browser URL.
REPO_WEB_URL=$(printf '%s\n' "$REMOTE_URL" | sed -E 's#^git@github.com:#https://github.com/#; s#\.git$##')
BRANCH_URL="$REPO_WEB_URL/tree/$BRANCH"
PR_NUMBER=$(gh pr view "$BRANCH" --json number -q .number 2>/dev/null) || true
if [ -z "$PR_NUMBER" ]; then
  echo "STOP: could not read PR number for $BRANCH. Re-run Step 5, then re-run this step."
  exit 1
fi
PR_URL="$REPO_WEB_URL/pull/$PR_NUMBER"
echo "Ticket: $TICKET_KEY"
echo "Branch URL: $BRANCH_URL"
echo "PR URL: $PR_URL"
```

Then do both of these on the same ticket:

1. **Link the branch URL** as a remote link on `$TICKET_KEY` (title `Branch: $BRANCH`).
2. **Send the PR link and a one-line description to the ticket.** Post the PR URL plus a short description below it on `$TICKET_KEY`. Preferred format: a comment with the PR URL on its own line and the short description on the next line. If the comment path is not available, add it as a remote link with title `PR: #$PR_NUMBER`, and put the short description in that remote link's title after a dash (for example `PR: #$PR_NUMBER — short description`). When you post as a comment, do not overwrite or repeat an existing PR comment for the same PR number on that ticket. The short description comes from the PR title subject (the part after the ticket key and colon), lowercased and trimmed; if there is no ticket key in the title, use the full PR title subject. Keep the description to one line.

Use one of these paths for each of the two actions above (first one that applies). For each action, try the Jira tool path first, then the REST API fallback, then the no-credentials path.

#### Path 1: Jira tool call via the `atlassian` MCP server in `.mcp.json` (preferred)

Use the `atlassian` server for both actions.

- **Branch link:** call `createJiraIssueRemoteIssueLink` through the primary `discover` tool (search: "create Jira issue remote link"), then through `executeWrite` with `issueIdOrKey=$TICKET_KEY`, `url=$BRANCH_URL`, `title="Branch: $BRANCH"` (plus `summary`/`relationship` only if the schema asks; get `cloudId` from `getAccessibleAtlassianResources` only if the schema requires it).
- **PR link:** find the same server's "add comment" tool first (search: "add comment to Jira issue"). If that tool exists, call it through `executeWrite` with `issueIdOrKey=$TICKET_KEY` and a body that contains the PR URL and the PR number, for example: `PR: $PR_URL (#$PR_NUMBER)`. If the server has no comment tool but has another remote-link tool, use that other tool to add `$PR_URL` as a remote link with title `PR: #$PR_NUMBER`. If neither exists on that server, fall through to Path 2 or Path 3.
   - If the `atlassian` server is not connected, or a call fails because you are not signed in (401, invalid token, auth required): tell the user "Sign in to Atlassian now, then tell me when you are done." Wait for the user. After the user confirms, try the tool call again. If it still fails, fall through to Path 2 or 3.
   - Never print tokens or secrets.

#### Path 2: Jira REST API fallback (via Infisical or env vars)

If no Jira tool is available, the Infisical command above has already run. Fetch the Jira credentials from Infisical first (preferred). If they are not in Infisical, read them from `.env` (`JIRA_BASE_URL`, `JIRA_EMAIL`, `JIRA_API_TOKEN`). Never print or expose secret values (set `BRANCH`, `TICKET_KEY`, `BRANCH_URL`, `PR_URL`, and `PR_NUMBER` first if this is a new shell):

```bash
set -e
# Fetch from Infisical if not already in the environment (preferred secret source).
if [ -z "${JIRA_BASE_URL:-}" ]; then
  JIRA_BASE_URL=$(infisical secrets get JIRA_BASE_URL --plain --silent --env="${INFISICAL_ENV:-dev}" 2>/dev/null) || true
fi
if [ -z "${JIRA_EMAIL:-}" ]; then
  JIRA_EMAIL=$(infisical secrets get JIRA_EMAIL --plain --silent --env="${INFISICAL_ENV:-dev}" 2>/dev/null) || true
fi
if [ -z "${JIRA_API_TOKEN:-}" ]; then
  JIRA_API_TOKEN=$(infisical secrets get JIRA_API_TOKEN --plain --silent --env="${INFISICAL_ENV:-dev}" 2>/dev/null) || true
fi
# If Infisical has no Jira creds, fall back to .env (do not print secrets).
if [ -z "${JIRA_BASE_URL:-}" ] || [ -z "${JIRA_EMAIL:-}" ] || [ -z "${JIRA_API_TOKEN:-}" ]; then
  if [ -f .env ]; then
    [ -z "${JIRA_BASE_URL:-}" ] && JIRA_BASE_URL=$(grep -E '^JIRA_BASE_URL=' .env | head -n1 | cut -d= -f2-)
    [ -z "${JIRA_EMAIL:-}" ] && JIRA_EMAIL=$(grep -E '^JIRA_EMAIL=' .env | head -n1 | cut -d= -f2-)
    [ -z "${JIRA_API_TOKEN:-}" ] && JIRA_API_TOKEN=$(grep -E '^JIRA_API_TOKEN=' .env | head -n1 | cut -d= -f2-)
  fi
fi
: "${JIRA_BASE_URL:?missing JIRA_BASE_URL (not in env, not in Infisical, not in .env)}"
: "${JIRA_EMAIL:?missing JIRA_EMAIL (not in env, not in Infisical, not in .env)}"
: "${JIRA_API_TOKEN:?missing JIRA_API_TOKEN (not in env, not in Infisical, not in .env)}"
# 2a. Link the branch URL.
curl -sS -f -X POST \
  -H "Content-Type: application/json" \
  -u "$JIRA_EMAIL:$JIRA_API_TOKEN" \
  --data "{\"object\":{\"url\":\"$BRANCH_URL\",\"title\":\"Branch: $BRANCH\"}}" \
  "$JIRA_BASE_URL/rest/api/3/issue/$TICKET_KEY/remotelink"
# 2b. Send the PR link and a one-line description to the ticket. Prefer a comment if the /issue/{issueIdOrKey}/comment endpoint exists.
# Get the short description from the PR title: strip ticket-key prefix, trim, lowercase.
PR_TITLE=$(gh pr view "$BRANCH" --json title -q .title 2>/dev/null) || true
if [ -n "$PR_TITLE" ]; then
  PR_DESC=$(printf '%s\n' "$PR_TITLE" | sed -E 's#^[A-Z]{2,}-[0-9]+:\s*##; s#^[A-Z]{2,}-[0-9]+##' | awk '{$1=$1;print}' | tr '[:upper:]' '[:lower:]' | sed -E 's#^[[:space:]]+##; s#[[:space:]]+$##')
  if [ -z "$PR_DESC" ]; then
    PR_DESC=$(printf '%s\n' "$PR_TITLE" | awk '{$1=$1;print}' | tr '[:upper:]' '[:lower:]' | sed -E 's#^[[:space:]]+##; s#[[:space:]]+$##')
  fi
else
  PR_DESC=""
fi
COMMENT_LINE1="PR: $PR_URL (#$PR_NUMBER)"
COMMENT_TEXT="${COMMENT_LINE1}${PR_DESC:+\n}${PR_DESC}"
# Jira Cloud REST API v3 requires the comment body to be an Atlassian Document Format (ADF) object; a plain string is rejected.
# Try to avoid duplicate PR comments: fetch recent comments first.
EXISTING=$(curl -sS -f -u "$JIRA_EMAIL:$JIRA_API_TOKEN" "$JIRA_BASE_URL/rest/api/3/issue/$TICKET_KEY/comment?maxResults=50" 2>/dev/null) || true
if echo "$EXISTING" | grep -qF "$PR_NUMBER"; then
  echo "PR comment already present for #$PR_NUMBER on $TICKET_KEY: skip comment, remote link already added above if available."
else
  curl -sS -f -X POST \
    -H "Content-Type: application/json" \
    -u "$JIRA_EMAIL:$JIRA_API_TOKEN" \
    --data "{\"body\":{\"type\":\"doc\",\"version\":1,\"content\":[{\"type\":\"paragraph\",\"content\":[{\"type\":\"text\",\"text\":\"$COMMENT_TEXT\"}]}]}}" \
    "$JIRA_BASE_URL/rest/api/3/issue/$TICKET_KEY/comment" || {
    echo "PR comment failed; try adding the PR URL as a remote link instead."
    curl -sS -f -X POST \
      -H "Content-Type: application/json" \
      -u "$JIRA_EMAIL:$JIRA_API_TOKEN" \
      --data "{\"object\":{\"url\":\"$PR_URL\",\"title\":\"PR: #$PR_NUMBER${PR_DESC:+ — }${PR_DESC}\"}}" \
      "$JIRA_BASE_URL/rest/api/3/issue/$TICKET_KEY/remotelink" || true
  }
fi
```

#### Path 3: No Jira tool and no API credentials

Do not fail the PR. Ask the user to sign in to Atlassian (OAuth) in their client and reload it, or to set `JIRA_BASE_URL`, `JIRA_EMAIL`, and `JIRA_API_TOKEN` in Infisical (or in the environment) for the REST API fallback. Wait for the user once. If they give credentials or confirm sign-in, retry Path 1 or 2. If they cannot, report both skips:

- "PR created. Jira branch link skipped for $TICKET_KEY (Atlassian not connected and no Jira REST API credentials). Add this branch link manually: $BRANCH_URL"
- "PR link not sent to $TICKET_KEY. Add the PR link manually: $PR_URL"

Rules:
- Only link and post when the branch name contains a ticket key (`<PROJECT>-<number>`, e.g. `SLK-123`). Do not guess a key from the title or body.
- Link the branch URL (`/tree/<branch>`) as one remote link, and send the PR link (`/pull/<number>`) as a second remote link or as a comment. Do not replace the branch link with the PR link.
- When posting a comment, include the full PR URL and the PR number. Avoid duplicate PR comments for the same PR number on that ticket.
- If a Jira tool call or REST API call fails, report the error and the relevant URL. Do not roll back the PR.
- Do not post secrets to logs. Do not print `JIRA_API_TOKEN`.

### 6. Report PR URL and CI, with a real time limit

`gh pr checks --watch` has no timeout flag. Poll instead, for at most 600 seconds total. Bash:

```bash
deadline=$((SECONDS + 600)); retries=0
empty_reads=0
while [ $SECONDS -lt $deadline ]; do
  out=$(gh pr checks 2>&1); echo "$out"
  if [ -z "$out" ]; then empty_reads=$((empty_reads + 1)); [ $empty_reads -le 6 ] && { sleep 10; continue; }; fi  # 60s grace for CI to register its checks
  empty_reads=0
  if echo "$out" | grep -Eq 'pending|running'; then sleep 10; continue; fi
  # A named check with "fail" is a real failure: break at once. A gh/network error (dial, timeout, HTTP, connection) gets up to 3 retries.
  if echo "$out" | grep -Eqi 'dial|timeout|connection|HTTP [0-9]' && ! echo "$out" | grep -Eqi 'fail'; then
    retries=$((retries + 1)); [ $retries -le 3 ] && { sleep 10; continue; }
  fi
  break
done
gh pr view --json mergeable,mergeStateStatus,url
```

PowerShell:

```powershell
$deadline = (Get-Date).AddSeconds(600); $retries = 0; $emptyReads = 0
do {
  $out = gh pr checks 2>&1
  $out
  if ([string]::IsNullOrWhiteSpace(($out -join ""))) { $emptyReads++; if ($emptyReads -le 6) { Start-Sleep 10; continue } }  # 60s grace for CI to register its checks
  $emptyReads = 0
  $text = $out -join "`n"   # join first: -match/-notmatch on the raw array matches per line, not the whole output
  if ($text -match 'pending|running') { Start-Sleep 10; continue }
  # A named check with "fail" is a real failure: break at once. A gh/network error gets up to 3 retries.
  if (($text -match 'dial|timeout|connection|HTTP \d') -and ($text -notmatch 'fail')) {
    $retries++
    if ($retries -le 3) { Start-Sleep 10; continue }
  }
  break
} while ((Get-Date) -lt $deadline)
gh pr view --json mergeable,mergeStateStatus,url
```

- If `mergeable` is `CONFLICTING`, report it and stop. This skill never resolves conflicts or merges.
- On check failure, report the failed check name and output (`gh pr checks`, `gh run view --log-failed`).
- If `gh pr checks` reports no checks (empty output or “no checks reported”), say so in the report: “No CI checks reported.” Do not present it as all checks passed.
- Report any check still running when time ends. Do not retry until green. In the same final report, include the Step 5a result: the ticket key, branch URL, PR URL, and whether the branch link and the PR-link send succeeded or were skipped.
- Report the Step 5a result with the PR URL: ticket key (`<PROJECT>-<number>`, e.g. `SLK-123`), branch URL, PR URL, and linked or skipped (and why). If Step 5a was skipped because the branch has no ticket key, say that. If the PR-link part was skipped on a ticket that had a key, say that separately.

## PR body template

If there is a real ticket key, write the Jira section with a clickable link. If there is no ticket key, write `## Jira` with `None`. Do not copy this note into the body. When there is a real ticket key, build the Jira ticket URL from a Jira base URL and the ticket key, and write the section as `## Jira` with `[<ticket-key>](<Jira ticket URL>)`. Use one of these sources for the base URL, in order: first a Jira tool that can return the Jira site URL for the ticket; second the `JIRA_BASE_URL` value without any path; third stop and ask the user for the Jira base URL. If no base URL is available, keep the section as `## Jira` with the ticket key only and note in the body that the ticket link is missing. Prefer `JIRA_BASE_URL` from `.env` (required for a clickable link); if it is unset, ask the user to set it rather than emitting a key-only line.

```markdown
## Summary
**Why:** [Problem, bug, or business requirement that prompted this PR]
**What:** [High-level technical approach and core changes made]
**Impact:** [User-facing or system behavior change once merged]

- [Key implementation detail 1]
- [Key implementation detail 2]

## Jira
[Auto-populated clickable link using JIRA_BASE_URL, e.g., [PROJ-123]($JIRA_BASE_URL/browse/PROJ-123) or "None"]

## Files changed
<details>
<summary>View diff stat</summary>

```text
[Paste stdout of `git diff --stat "origin/$CONFIRMED_BASE..HEAD"` here]
```

</details>

## Breaking change
- [ ] No
- [ ] Yes — [describe migration steps or impacted consumers]

## Test plan
- [ ] [Automated test command run, e.g., `npm test` / `pytest`]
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

## Promotion PR body templates (SlotLock-specific)

Use these when the base is `staging` or `main`. They replace the feature template above.

### Promotion to staging (base = `staging`)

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

### Promotion to production (base = `main`)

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

## PR body notes (SlotLock-specific)

- **Summary:** fill Why/What/Impact; list key implementation details as bullets.
- **Jira:** clickable link when a ticket key exists, otherwise `None`.
- **Files changed:** paste `git diff --stat "origin/$CONFIRMED_BASE..HEAD"` (normal path) or the staged file list inside the details block.
- **Breaking change:** tick No or Yes; if Yes, describe migration steps or impacted consumers.
- **Test plan:** list the exact commands run and their results. Examples:
  - `docker compose exec -T app ./vendor/bin/pint --test` (pass)
  - `docker compose exec -T app ./vendor/bin/phpstan analyse --memory-limit=1G` (pass)
  - `docker compose exec -T app php artisan test` (N passed)
  - `docker build -t slotlock:local .` (pass)
  - If booking-related: `php artisan test --filter=Concurrency` repeated 20/20 (pass).
  - Fast path/docs-only: “Docs/ignore-only change. No code checks run.” plus `git diff --stat "origin/$CONFIRMED_BASE..HEAD"`.
- **Config, secrets & infra:** tick each box that applies; if a DB migration or feature flag is required, explain below.
- **Risk if this breaks:** pick Low, Medium, or High; state blast radius, user impact, and rollback plan.
- **Screenshots / Output:** optional; delete the section if there are no UI changes or relevant logs.

## Notes

- One review and a green pipeline are required before merging (README / ONBOARDING Phase 5).
- If `gh` is missing or not logged in, run `gh auth login` first (needs `repo` scope).
- Jira work (Step 5a): only when the branch name has a ticket key (`<PROJECT>-<number>`, e.g. `SLK-123`). Step 5a now does two actions on that ticket: link the branch URL, and send the PR link to the ticket. Preferred path is a Jira tool call (`createJiraIssueRemoteIssueLink` on the `atlassian` server in `.mcp.json`, via `discover`/`executeWrite`) that adds the branch URL as a remote link, plus the same server's add-comment tool, or another remote-link tool on that server, to send the PR link to the ticket. If Atlassian is not connected or not signed in, ask the user to sign in and reload, then retry. The fallback is the Jira REST API: credentials are fetched from Infisical first (preferred), then from `JIRA_BASE_URL`, `JIRA_EMAIL`, and `JIRA_API_TOKEN` in the environment. First add the branch URL as a remote link, then add the PR link as a comment (with a duplicate check) or as a second remote link. If both fail, report the skip and the manual branch URL and PR URL; the PR still stands.
- This skill only opens a PR. If the user says “ship this”, clarify: this skill opens a PR; it does not merge or deploy.
- The new Step 5a feature sends the PR link to the Jira ticket after the PR exists. It does not change when the PR is created, and it does not merge, approve, or close the ticket.
