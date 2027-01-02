# Deduplicate Skill Files in `.agents` and `.claude` Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the five identical skill directories under `.claude/skills/` with symlinks to their counterparts under `.agents/skills/`, so there is one source of truth.

**Architecture:** `.agents/skills/<name>` stays the only copy. `.claude/skills/<name>` becomes a symlink to `../../.agents/skills/<name>`. No content changes.

**Tech Stack:** Git, POSIX symlinks (Linux/macOS; Windows checkouts need `core.symlinks`).

**Spec:** None (this plan is the spec).

## Global Constraints

- Do not change skill content.
- Keep `.agents/skills/` as the single source of truth.
- Five skills only: `create-pr`, `ponytail`, `auto-commit`, `create-ticket`, `find-issues`.

## Review Focus

- Symlink target must resolve when the repo is cloned fresh.
- Git must store the symlink (not dereference it) on commit.
- ONBOARDING.md note about "copy the change" must be updated.

---

### Task 1: Replace mirrored skill dirs with symlinks

**Files:**
- Modify: `.claude/skills/create-pr` (dir -> symlink)
- Modify: `.claude/skills/ponytail` (dir -> symlink)
- Modify: `.claude/skills/auto-commit` (dir -> symlink)
- Modify: `.claude/skills/create-ticket` (dir -> symlink)
- Modify: `.claude/skills/find-issues` (dir -> symlink)
- Modify: `ONBOARDING.md`

**Interfaces:**
- None.

- [ ] **Step 1: Verify all five pairs are identical (whole directory)**

Run: `for d in create-pr ponytail auto-commit create-ticket find-issues; do diff -rq ".agents/skills/$d" ".claude/skills/$d" || { echo "DRIFT: $d"; exit 1; }; done`
Expected: no output and exit code 0. If any pair differs, stop and resolve drift before Step 2.

- [ ] **Step 2: Remove the five mirrored directories**

Run only after Step 1 passes:

Run: `rm -rf .claude/skills/create-pr .claude/skills/ponytail .claude/skills/auto-commit .claude/skills/create-ticket .claude/skills/find-issues`

- [ ] **Step 3: Create symlinks**

Run: `(cd .claude/skills && for d in create-pr ponytail auto-commit create-ticket find-issues; do ln -sfn ../../.agents/skills/$d $d; done)`

- [ ] **Step 4: Verify symlinks resolve and point at `.agents/skills`**

Run: `for d in create-pr ponytail auto-commit create-ticket find-issues; do test -L ".claude/skills/$d" && test -f ".claude/skills/$d/SKILL.md" && [ "$(readlink ".claude/skills/$d")" = "../../.agents/skills/$d" ] && echo "OK $d" || { echo "FAIL $d"; exit 1; }; done`
Expected: five `OK` lines.

- [ ] **Step 5: Update ONBOARDING.md**

Replace the note:
> `.agents/skills/` is the source. `.claude/skills/` is a copy for Claude Code. Change the source, then copy the change to `.claude/skills/` in the same PR.

with:
> `.agents/skills/` is the source. `.claude/skills/<name>` is a symlink to `../../.agents/skills/<name>`, so edits to the source are visible in both places. Do not replace the symlink with a real directory.

- [ ] **Step 6: Commit**

```bash
git add .claude/skills/create-pr .claude/skills/ponytail .claude/skills/auto-commit .claude/skills/create-ticket .claude/skills/find-issues ONBOARDING.md
for d in create-pr ponytail auto-commit create-ticket find-issues; do git ls-files -s ".claude/skills/$d" | grep -q '^120000' || { echo "NOT a symlink in index: $d"; exit 1; }; done && echo "git stores symlinks: OK"
git commit -m "refactor(skills): symlink .claude copies to .agents source"
```

---

### Task 2: Guard against future drift (run after Task 1)

**Prerequisite:** Task 1 committed.

**Files:**
- Create: `scripts/check-skill-mirrors.sh`

**Interfaces:**
- None.

- [ ] **Step 1: Write the check script**

```bash
#!/usr/bin/env bash
set -euo pipefail
shopt -s nullglob
cd "$(git rev-parse --show-toplevel)"

required=(create-pr ponytail auto-commit create-ticket find-issues)

for name in "${required[@]}"; do
  link=".claude/skills/$name"
  if [ ! -e "$link" ] && [ ! -L "$link" ]; then
    echo "ERROR: missing required skill: $link"
    exit 1
  fi
done

for d in .claude/skills/*; do
  name=$(basename "$d")
  if [ ! -L "$d" ]; then
    echo "ERROR: $d is not a symlink (expected symlink to ../../.agents/skills/$name)"
    exit 1
  fi

  target=$(readlink "$d")
  expected="../../.agents/skills/$name"
  if [ "$target" != "$expected" ]; then
    echo "ERROR: $d points to '$target', expected '$expected'"
    exit 1
  fi

  if [ ! -d "$d" ]; then
    echo "ERROR: $d does not resolve to a directory"
    exit 1
  fi
done

echo "skill mirrors ok"
```

- [ ] **Step 2: Run it**

Run: `chmod +x scripts/check-skill-mirrors.sh && bash scripts/check-skill-mirrors.sh`
Expected: `skill mirrors ok`

Precondition: the pre-existing 55 symlinks already match `../../.agents/skills/<name>` (verified).

- [ ] **Step 3: Commit**

```bash
git add scripts/check-skill-mirrors.sh
git commit -m "chore(skills): add mirror check script"
```
