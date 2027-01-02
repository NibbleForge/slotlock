# Commitlint Body Max Line Length Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Re-enable commitlint `body-max-line-length` with a finite limit so commit bodies keep a consistent line length.

**Architecture:** One config change in `commitlint.config.cjs`. No new files, no new dependencies.

**Tech Stack:** commitlint (`@commitlint/cli`, `@commitlint/config-conventional`), Node.js.

**Spec:** Chat request (2027-01-02): "Revisit disabled commitlint body-max-line-length rule" (DEBT-02, find-issues audit 2026-12-31). Suggested fix: remove the override or set a finite limit (for example 100).

## Global Constraints

- Do not add dependencies.
- Do not touch `.env` or `.env.*` (not needed).
- Keep the change to `commitlint.config.cjs` only.

## Review Focus

- Commit body line with exactly 100 chars -> should pass (boundary).
- Commit body line with 101 chars -> should fail with `body-max-line-length`.
- Commit body containing a long URL on its own line (>100 chars) -> will fail; this is the intended trade-off of the fixed limit (user can wrap or reword).
- Body line with a trailer or link over 100 chars (for example `Co-authored-by:`) -> will fail; wrap or shorten it.

---

### Task 1: Enable `body-max-line-length`

**Files:**
- Modify: `commitlint.config.cjs`
- Test: manual commitlint check (no test file; config-only change)

**Interfaces:**
- Consumes: existing commitlint config shape (`rules` object with `[level, applicable, value]` tuples).
- Produces: `body-max-line-length` enforced as error at 100 chars: `'body-max-line-length': [2, 'always', 100]`.

- [ ] **Step 1: Confirm the current rule is disabled**

Run: `grep -n "body-max-line-length" commitlint.config.cjs`
Expected: line shows `'body-max-line-length': [0],`.

- [ ] **Step 2: Edit the rule**

In `commitlint.config.cjs`, replace:

```js
    'body-max-line-length': [0],
```

with:

```js
    'body-max-line-length': [2, 'always', 100],
```

- [ ] **Step 3: Verify the config loads**

Run:

```bash
printf 'chore: test\n\nok\n' | npx --no-install commitlint --config commitlint.config.cjs
```

Expected: exit code 0.

- [ ] **Step 4: Verify a long body line fails**

Run:

```bash
printf 'chore: test\n\n%s\n' "$(printf 'a%.0s' {1..101})" | npx --no-install commitlint --config commitlint.config.cjs
```

Expected: exit code non-zero; output mentions `body-max-line-length`.

- [ ] **Step 5: Verify a valid body line passes**

Run:

```bash
printf 'chore: test\n\n%s\n' "$(printf 'a%.0s' {1..100})" | npx --no-install commitlint --config commitlint.config.cjs
```

Expected: exit code 0.

- [ ] **Step 6: Commit**

```bash
git add commitlint.config.cjs
git commit -m "chore: enforce commit body max line length"
```
