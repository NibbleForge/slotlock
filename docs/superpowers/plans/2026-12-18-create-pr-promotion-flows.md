# Create-PR Promotion Flows Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let `create-pr` open promotion PRs (dev→staging, staging→main) and use a different PR body for each target base, while keeping feature PRs (→dev) on the existing body.

**Architecture:** Text-only edits to two identical Markdown skill files (`.agents/skills/create-pr/SKILL.md` and `.claude/skills/create-pr/SKILL.md`). Add promotion mode (`dev`+base `staging`, or `staging`+base `main`). Promotion mode skips Step 2 checks and fast path, uses a promotion body template, and checks that the source is not behind the base. Bump version 1.19 → 1.20; verify byte-identical copies.

**Tech Stack:** Markdown, git, gh.

**Spec:** User request: "add a feature for create-pr skill to merge from dev to staging, and from staging to main, and make the PR body different based on where to merge".

## Global Constraints

- Both copies must stay byte-identical (`cmp` must report no difference).
- Version line must be bumped from `1.19` to `1.20` in both files.
- Do not add a new label; promotion PRs use no label unless the user asks.
- Keep never-merge / never-force-push guardrails.
- Promotion mode means only: `BRANCH=dev` and `CONFIRMED_BASE=staging`, or `BRANCH=staging` and `CONFIRMED_BASE=main`. Any other pair uses the normal feature flow.

## Review Focus

- A reader on `dev` can open a PR to `staging`; a reader on `staging` can open a PR to `main`. `main` stays blocked as a source.
- All three branch guards are updated (Guardrails bullet, fast-path bash, Step 1 bash).
- Promotion mode skips Step 2 and fast path, with an explicit note in the skill.
- Promotion mode checks source-vs-base staleness (`git rev-list --left-right --count HEAD...origin/$CONFIRMED_BASE`).
- Promotion bodies differ by target base and do not reuse the feature Config/secrets checklist.

---

### Task 1: Add promotion mode to `.agents/skills/create-pr/SKILL.md`

**Files:**
- Modify: `.agents/skills/create-pr/SKILL.md`

- [ ] **Step 1: Update branch guards in all three locations.**
  - Guardrails: change "Stop on `dev`, on `main`, on `master`, or in detached HEAD (empty `git branch --show-current`)." to "Stop on `main`, on `master`, or in detached HEAD. Allow `dev` only when the confirmed base is `staging`. Allow `staging` only when the confirmed base is `main`."
  - Fast-path bash and Step 1 bash: replace the hard stop on `dev` with logic that stops only when the branch/base pair is not a valid promotion pair and the branch is `dev`/`main`/`master`/empty. Use: `if [ -z "$BRANCH" ] || [ "$BRANCH" = "main" ] || [ "$BRANCH" = "master" ]; then ...; fi` then after base is known: `if [ "$BRANCH" = "dev" ] && [ "$CONFIRMED_BASE" != "staging" ]; then echo "STOP: dev source is allowed only for a promotion PR to staging"; exit 1; fi; if [ "$BRANCH" = "staging" ] && [ "$CONFIRMED_BASE" != "main" ]; then echo "STOP: staging source is allowed only for a promotion PR to main"; exit 1; fi`

- [ ] **Step 2: Set default base by branch.**
  - In fast path and Step 1: `if [ "$BRANCH" = "dev" ]; then CONFIRMED_BASE=staging; elif [ "$BRANCH" = "staging" ]; then CONFIRMED_BASE=main; else CONFIRMED_BASE=dev; fi`. Keep the existing "confirm with user before using a non-dev base" rule; for promotion defaults also confirm.

- [ ] **Step 3: Disable fast path in promotion mode.**
  - Add rule: "Promotion mode (`dev`→`staging` or `staging`→`main`) always uses the normal path. Skip the fast-path eligibility check. Reason: the diff is usually code already reviewed in feature PRs."

- [ ] **Step 4: Skip Step 2 in promotion mode.**
  - In Step 2 intro and in "Missing files behavior": add "If promotion mode: skip Step 2. Write in the body: `Promotion PR: no local code checks run. Tests already passed on the source branch via feature PRs.` Re-run checks only if the base moved or the user asks."

- [ ] **Step 5: Add source-vs-base staleness check.**
  - In Step 1 and Step 5, after loading `CONFIRMED_BASE`, run `git rev-list --left-right --count "HEAD...origin/$CONFIRMED_BASE"`. If right side > 0, show counts and ask: continue or update source branch first. Do not rebase automatically.

- [ ] **Step 6: Add two promotion PR body templates (after the existing template).**

Use this exact staging template:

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

Use this exact production template:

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

- [ ] **Step 7: Select template by base.**
  - In Step 5 body generation: "Use the feature PR body template when base is `dev`. Use Promotion to staging template when base is `staging`. Use Promotion to production template when base is `main`."
  - Title: feature flow keeps existing rule. Promotion: `Promote dev to staging` or `Promote staging to main` (no ticket prefix).

- [ ] **Step 8: Update every "default base is dev" prose line.**
  - Search for `Default base is \`dev\`` in the skill. Replace each occurrence with the branch-based rule: default base is `staging` on `dev`, `main` on `staging`, otherwise `dev`.
  - Locations: Guardrails bullet, "Base branch rules (clearer)" section, fast-path text, Step 1 base selection, and Notes.

- [ ] **Step 9: Add dirty-worktree rule for promotion mode.**
  - In Step 1 rules: "Promotion mode requires a clean working tree. If `git status --short` is not empty, stop and ask the user to commit or stash the changes before opening the promotion PR."

- [ ] **Step 10: Make risk level flexible in both templates.**
  - Staging template: change `**Low/Medium** —` to `**[Low | Medium | High]** —`.
  - Production template: change `**High** —` to `**[Low | Medium | High]** —`.

- [ ] **Step 11: Commit**

```bash
git add .agents/skills/create-pr/SKILL.md
git commit -m "docs: add create-pr promotion flows"
```

### Task 2: Mirror to `.claude/skills/create-pr/SKILL.md`

**Files:**
- Modify: `.claude/skills/create-pr/SKILL.md`

- [ ] **Step 1: Apply the same edits from Task 1.**
- [ ] **Step 2: Commit**

```bash
git add .claude/skills/create-pr/SKILL.md
git commit -m "docs: mirror create-pr promotion flows"
```

### Task 3: Bump version in both files

**Files:**
- Modify: `.agents/skills/create-pr/SKILL.md`
- Modify: `.claude/skills/create-pr/SKILL.md`

- [ ] **Step 1: Replace `Version: 1.19, updated 2026-12-18.` with `Version: 1.20, updated 2026-12-18.` in both files.**
- [ ] **Step 2: Commit**

```bash
git add .agents/skills/create-pr/SKILL.md .claude/skills/create-pr/SKILL.md
git commit -m "docs: bump create-pr skill to 1.20"
```

### Task 4: Verify

- [ ] **Step 1:** `cmp .agents/skills/create-pr/SKILL.md .claude/skills/create-pr/SKILL.md` (expect exit 0, no output).
- [ ] **Step 2:** `grep -n "Version:" .agents/skills/create-pr/SKILL.md .claude/skills/create-pr/SKILL.md` (expect `1.20` in both).
- [ ] **Step 3:** `grep -ni "Promote dev to staging\|Promote staging to main\|Promotion mode" .agents/skills/create-pr/SKILL.md` (expect matches, case-insensitive).

## Execution Handoff

Plan complete and saved to `docs/superpowers/plans/2026-12-18-create-pr-promotion-flows.md`. Please review the plan. Does it capture what you want? If you want me to implement it, say "implement" and I will run subagent-driven development or native execution.
