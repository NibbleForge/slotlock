# Confirm Integration Branch Name (dev vs develop)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Confirm `dev` is the canonical integration branch and remove every stale `develop` reference from rulesets, CI triggers, docs and ticket text.

**Architecture:** `git branch -r` shows `origin/dev` and no `origin/develop`, so canonical = `dev`. No rename. Verify workflows/docs use `dev`, record the decision in README. Ruleset and push test are manual on GitHub.

**Tech Stack:** Git, GitHub Actions, Markdown.

**Spec:** SLK-7; SLK-16; SLK-19; SLK-27. README Development workflow.

## Global Constraints

- Canonical branch name is `dev` (`git branch -r`: `origin/dev` exists, `origin/develop` does not).
- `main` is the production branch; promotion flow is `dev` -> `staging` -> `main`.
- Do not rename branches or edit unrelated files.
- Record the decision in README once.

## Review Focus

- `develop` as a standalone token in `.github/workflows/` and docs (must be zero).
- Ruleset must target `dev` and `main` (GitHub UI, manual).
- Empty-commit direct push to `dev` must be rejected (manual test).

---

### Task 1: Audit repo for stale `develop` references

**Files:** `.github/workflows/*`, `README.md`, `ONBOARDING.md`, `docs/` (excluding this plan).

- [ ] **Step 1: Confirm remote branches**

  Run: `git branch -r`
  Expected: `origin/dev` present, `origin/develop` absent.

- [ ] **Step 2: Search for `develop` (word-boundary) in repo**

  Run: `grep -rn "\bdevelop\b" README.md ONBOARDING.md docs/ .github/ .husky/ --exclude="2026-12-20-branch-name-reconcile.md" 2>/dev/null`
  Expected: no hits.

- [ ] **Step 3: Verify workflow triggers use `dev`**

  Run: `grep -n "branches:" .github/workflows/*.yml`
  Expected: all list `dev` (not `develop`).

- [ ] **Step 4: Fix any stale hit found**

  If a hit is a branch reference, change `develop` to `dev`. If none, skip.

### Task 2: Record the decision in README

**Files:** Modify `README.md`.

- [ ] **Step 1: Add one line to Development workflow section**

  In `## Development workflow`, after the promotion line, add:
  `- Integration branch: \`dev\` (canonical).`

- [ ] **Step 2: Verify**

  Run: `grep -n "Integration branch" README.md`
  Expected: the new line present.

- [ ] **Step 3: Commit doc changes**

  ```bash
  git add README.md  # plus any files changed in Task 1 Step 4
  git diff --cached --name-only
  git commit -m "docs: record dev as canonical integration branch"
  ```

  Skip commit if `git diff --cached --name-only` shows no files.

### Task 3: Manual GitHub checks (SLK-27 / lead)

**Files:** None (GitHub UI).

- [ ] **Step 1: Rulesets** — In Settings -> Rules -> Rulesets, confirm the SLK-7 ruleset targets `dev` and `main`.

- [ ] **Step 2: Empty-commit push test** — On a clone, run `git commit --allow-empty -m "test: direct push"` then `git push origin dev`. Expected: rejected by ruleset. Remove the local commit afterwards (`git reset --hard HEAD~1`).

- [ ] **Step 3: Jira ticket text** — Update SLK-14, SLK-16, SLK-19, SLK-21 text to use `dev`; SLK-19 drops its first acceptance bullet (branch-name check) since SLK-27 owns it.
