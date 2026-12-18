# Auto-Commit Skill Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a custom local skill `auto-commit` that commits the current working-tree changes with a concise message when a task is finished, plus its mirror copy, and document it in ONBOARDING.

**Architecture:** Text-only: one new `SKILL.md` under `.agents/skills/auto-commit/`, copied byte-identical to `.claude/skills/auto-commit/`, and one row added to the skills table in `ONBOARDING.md`. No code, no changes to `skills-lock.json` (custom local skills are excluded per ONBOARDING).

**Tech Stack:** Markdown, git.

**Spec:** User request "add a feature or custom skill that auto-commits when done prompting".

## Global Constraints

- Both skill copies must stay byte-identical (`cmp` must report no difference).
- Custom local skills are not listed in `skills-lock.json`.
- Do not change unrelated sections of `ONBOARDING.md`.
- Follow the create-pr skill's secret-scan and no-force-push guardrails.

## Review Focus

- The skill must stop on a clean tree instead of creating an empty commit.
- The skill must never stage or commit `.env`, `.env.*`, or `.infisical.json`.
- The skill must not push or merge; it only commits locally.
- The mirror copy must match the source exactly.
- ONBOARDING's skills table must list the new skill with its trigger.

---

### Task 1: Create `.agents/skills/auto-commit/SKILL.md`

**Files:**
- Create: `.agents/skills/auto-commit/SKILL.md`

**Interfaces:**
- Produces: the source skill file.

- [ ] **Step 1: Create the skill file with this content**

```markdown
---
name: auto-commit
description: Commits the current working-tree changes with a concise message when a task is finished. Use when the user says "commit", "done", "wrap up", or "save progress", or at the end of a completed task unless the user said not to commit.
---

# Auto-commit

Version: 1.0, updated 2026-12-18.

## Guardrails

- Never commit secrets, `.env`, `.env.*`, or `.infisical.json`. Never force-push. Never push or merge.
- Stop on `dev`, `main`, or `master` unless the user confirms committing there.
- If the working tree is clean, report "Nothing to commit" and stop. Do not create an empty commit.
- Stage files by name when possible. Never stage secret files.
- If a secret scan matches, stop and ask the user.

## Steps

### 1. Check state

```bash
git status --short
git branch --show-current
```

If `git status --short` prints nothing, stop with "Nothing to commit."

### 2. Stage changes

Stage all changes, then unstage secret files:

```bash
git add -A
git reset -q HEAD -- .env .env.* .infisical.json 2>/dev/null || true
```

Verify no secret file is staged:

```bash
if git diff --cached --name-only | grep -Eq '^\.env(\.|$)|\.infisical\.json$'; then
  echo "secret file staged; stop"; exit 1
fi
```

### 3. Secret scan

Scan the staged diff using the same pattern as the create-pr skill. Stop on any match and ask the user.

### 4. Build the message

```bash
git diff --cached --stat
git log -5 --pretty=%s
```

Use a one-line message: `chore: auto-commit (<N> files)`, where `<N>` is the staged file count. If the branch name contains a ticket key (`<PROJECT>-<number>`), prefix the message with that key. If the diff is small and focused, replace the generic message with a short summary inferred from the stat.

### 5. Commit

```bash
git commit -m "<message>"
git rev-parse --short HEAD
```

### 6. Report

Print the commit hash, staged file count, and `git status --short`.
```

- [ ] **Step 2: Commit**

```bash
git add .agents/skills/auto-commit/SKILL.md
git commit -m "docs: add auto-commit skill"
```

### Task 2: Mirror to `.claude/skills/auto-commit/SKILL.md`

**Files:**
- Create: `.claude/skills/auto-commit/SKILL.md`

**Interfaces:**
- Consumes: the source file from Task 1.
- Produces: byte-identical copy.

- [ ] **Step 1: Copy the source file byte-for-byte**

```bash
mkdir -p .claude/skills/auto-commit
cp .agents/skills/auto-commit/SKILL.md .claude/skills/auto-commit/SKILL.md
```

- [ ] **Step 2: Commit**

```bash
git add .claude/skills/auto-commit/SKILL.md
git commit -m "docs: mirror auto-commit skill"
```

### Task 3: Document the skill in ONBOARDING.md

**Files:**
- Modify: `ONBOARDING.md` (skills table)

**Interfaces:**
- Consumes: existing skills table.
- Produces: one new row.

- [ ] **Step 1: Add a row to the skills table**

Add after the `create-pr` row:

```
| `auto-commit` | `.agents/skills/auto-commit/SKILL.md` | Commits the current working-tree changes with a concise message when a task is finished. | "commit", "done", "wrap up", "save progress" |
```

- [ ] **Step 2: Commit**

```bash
git add ONBOARDING.md
git commit -m "docs: document auto-commit skill"
```

### Task 4: Verify

**Files:** none modified.

- [ ] **Step 1: Confirm both copies are byte-identical**

Run: `cmp .agents/skills/auto-commit/SKILL.md .claude/skills/auto-commit/SKILL.md`
Expected: no output (exit 0).

- [ ] **Step 2: Confirm the skill is not in skills-lock.json**

Run: `grep -c '"auto-commit"' skills-lock.json`
Expected: `0`.

- [ ] **Step 3: Confirm ONBOARDING lists the skill**

Run: `grep -n 'auto-commit' ONBOARDING.md`
Expected: one row.

## Execution Handoff

Plan complete and saved to `docs/superpowers/plans/2026-12-18-auto-commit-skill.md`. Please review the plan. Does it capture what you want? If you want me to implement it, say "implement" and I will run subagent-driven development or native execution.