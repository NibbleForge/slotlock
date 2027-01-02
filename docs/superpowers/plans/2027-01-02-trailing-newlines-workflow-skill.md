# Trailing Newlines for Workflow and Skill Files Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add one missing trailing newline to each target file so each ends with a final `\n`.

**Architecture:** Make a one-byte content fix in each target text file. Do not touch any other bytes, line endings, or files.

**Tech Stack:** Plain text files (YAML, Markdown), Python 3 verification.

**Spec:** User request (2027-01-02, DEBT-01 from find-issues audit on dev 2026-12-31): "Add missing trailing newlines to workflow and skill files. Location: `.github/workflows/pr-promotion-meta.yml`, `.agents/skills/find-issues/SKILL.md`. Why: These files end without a final newline. Git marks them as 'No newline at end of file' and some tools warn or fail. Suggested refactor: Add a single trailing newline to each file."

## Global Constraints

- Add a single trailing newline to each file. (spec, verbatim intent)
- Change only these files: `.github/workflows/pr-promotion-meta.yml`, `.agents/skills/find-issues/SKILL.md`, `.claude/skills/find-issues/SKILL.md`.
- `.claude/skills/find-issues/SKILL.md` is included because it is a byte-identical mirror of the named skill file and has the same defect.
- Do not change any other content, whitespace, or line endings.
- Commit only these files.

## Review Focus

- A file that already ends with `\n` must not gain a second newline (no blank extra line at EOF).
- Only the final missing newline is added; existing lines, indentation, and LF line endings stay unchanged.

---

## File Structure

- Modify: `.github/workflows/pr-promotion-meta.yml` — GitHub Actions workflow; currently ends without a final newline.
- Modify: `.agents/skills/find-issues/SKILL.md` — skill instructions; currently ends without a final newline.
- Modify: `.claude/skills/find-issues/SKILL.md` — identical mirror of the skill instructions; currently ends without a final newline.

No files are created or deleted.

## Task 1: Add the missing trailing newlines

**Files:**
- Modify: `.github/workflows/pr-promotion-meta.yml`
- Modify: `.agents/skills/find-issues/SKILL.md`
- Modify: `.claude/skills/find-issues/SKILL.md`

**Interfaces:**
- Consumes: existing file content as-is.
- Produces: the same files, each ending with exactly one final `\n` byte.

- [ ] **Step 1: Confirm the missing-newline state**

Run:
```bash
python3 - <<'PY'
from pathlib import Path
files = [
    ".github/workflows/pr-promotion-meta.yml",
    ".agents/skills/find-issues/SKILL.md",
    ".claude/skills/find-issues/SKILL.md",
]
for name in files:
    b = Path(name).read_bytes()
    print(name, "endswith_nl=", b.endswith(b"\n"), "last_byte=", hex(b[-1]))
PY
```
Expected: each line shows `endswith_nl= False` and a `last_byte` that is not `0x0a`.

- [ ] **Step 2: Add one trailing newline to each file**

For each file, append exactly one `\n` only when the file does not already end with `\n`. Keep every other byte unchanged.

Run:
```bash
python3 - <<'PY'
from pathlib import Path
for name in [
    ".github/workflows/pr-promotion-meta.yml",
    ".agents/skills/find-issues/SKILL.md",
    ".claude/skills/find-issues/SKILL.md",
]:
    p = Path(name)
    b = p.read_bytes()
    if not b.endswith(b"\n"):
        p.write_bytes(b + b"\n")
PY
```

- [ ] **Step 3: Verify the fix**

Run:
```bash
python3 - <<'PY'
from pathlib import Path
files = [
    ".github/workflows/pr-promotion-meta.yml",
    ".agents/skills/find-issues/SKILL.md",
    ".claude/skills/find-issues/SKILL.md",
]
for name in files:
    b = Path(name).read_bytes()
    assert b.endswith(b"\n"), name + " missing trailing newline"
    assert not b.endswith(b"\n\n"), name + " has extra trailing newline"
    print("OK", name)
PY
git diff --check -- .github/workflows/pr-promotion-meta.yml .agents/skills/find-issues/SKILL.md .claude/skills/find-issues/SKILL.md
```
Expected: three `OK` lines, then `git diff --check` exits with code 0 and no output.

- [ ] **Step 4: Confirm the diff is only the final newlines**

Run:
```bash
git diff --stat -- .github/workflows/pr-promotion-meta.yml .agents/skills/find-issues/SKILL.md .claude/skills/find-issues/SKILL.md
git diff -- .github/workflows/pr-promotion-meta.yml .agents/skills/find-issues/SKILL.md .claude/skills/find-issues/SKILL.md
```
Expected: exactly these three files changed. For each file that was missing a newline, the diff shows the last line added with the final newline (and the `\ No newline at end of file` marker removed). No other content changes.

- [ ] **Step 5: Commit**

```bash
git add .github/workflows/pr-promotion-meta.yml .agents/skills/find-issues/SKILL.md .claude/skills/find-issues/SKILL.md
git commit -m "fix: add missing trailing newlines"
```
