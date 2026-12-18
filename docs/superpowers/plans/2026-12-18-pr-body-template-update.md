# PR Body Template Update Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the PR body template in the create-pr skill with the new structured template (Summary with Why/What/Impact, Jira, Files changed in details, Breaking change checkboxes, Test plan checkboxes, Config/secrets & infra, Risk Low/Medium/High, Screenshots/Output optional), in both skill copies, and keep them identical.

**Architecture:** Text-only edits to two identical Markdown skill files (`.agents/skills/create-pr/SKILL.md` and `.claude/skills/create-pr/SKILL.md`). No code. Update the template block, the PR body notes, and the fast-path Test plan wording; bump version 1.18 → 1.19; verify byte-identical copies.

**Tech Stack:** Markdown, git, gh.

**Spec:** User-provided PR body template (in the request that invoked this plan).

## Global Constraints

- Both copies must stay byte-identical (`cmp` must report no difference).
- Version line must be bumped from `1.18` to `1.19` in both files.
- Do not change unrelated sections (guardrails, steps, secret scan, Jira Step 5a).
- Keep the Jira base URL preference note (`JIRA_BASE_URL` from `.env`).

## Review Focus

- A skill reader must still know to omit the Jira section when there is no ticket key, or write `None`.
- The fast path note must still mention "Docs/ignore-only change. No code checks run." plus the diff stat.
- Config/secrets checkboxes must still be ticked truthfully (now with the migration/feature-flag box).
- Risk must now carry a Low/Medium/High level.
- Screenshots/Output is optional and deletable.

---

### Task 1: Update `.agents/skills/create-pr/SKILL.md`

**Files:**
- Modify: `.agents/skills/create-pr/SKILL.md` (PR body template block, PR body notes, fast-path note, guardrail line)

**Interfaces:**
- Consumes: existing template and notes sections.
- Produces: updated template matching the new structure.

- [ ] **Step 1: Replace the PR body template block**

Old text:
```
## PR body template

Delete the Jira line if there is no ticket key. Do not copy this note into the body. When there is a real ticket key, build the Jira ticket URL from a Jira base URL and the ticket key, and write the line as `**Jira:** <ticket-key> — <Jira ticket URL>`. Use one of these sources for the base URL, in order: first a Jira tool that can return the Jira site URL for the ticket; second the `JIRA_BASE_URL` value without any path; third stop and ask the user for the Jira base URL. If no base URL is available, keep the line as `**Jira:** <ticket-key>` and note in the body that the ticket link is missing. Prefer `JIRA_BASE_URL` from `.env` (required for a clickable link); if it is unset, ask the user to set it rather than emitting a key-only line.

```markdown
**Summary** — what changed and why

**Jira:** <ticket-key> — <Jira ticket URL>

**Files changed** — `git diff --stat "origin/$CONFIRMED_BASE..HEAD"` (normal path) or the staged file list

**Breaking change:** yes / no

**Test plan** — exact commands run and results (booking-related: concurrency repeat count; fast path: “Docs/ignore-only change. No code checks run.”)

**Config/secrets changes** — tick each box that applies; leave unticked if not done
- [ ] No new variables, or:
- [ ] Name added to `.env.example`
- [ ] Value added in Infisical `dev`, `staging`, and `prod`

**Risk if this breaks** — one line: what breaks, and how we notice it
```
```

New text:
```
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
[Paste stdout of `git diff --stat origin/dev..HEAD` here]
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
```

- [ ] **Step 2: Update the PR body notes section**

Old text:
```
## PR body notes (SlotLock-specific)

- **Test plan:** list the exact commands run and their results. Examples:
  - `docker compose exec -T app ./vendor/bin/pint --test` (pass)
  - `docker compose exec -T app ./vendor/bin/phpstan analyse --memory-limit=1G` (pass)
  - `docker compose exec -T app php artisan test` (N passed)
  - `docker build -t slotlock:local .` (pass)
  - If booking-related: `php artisan test --filter=Concurrency` repeated 20/20 (pass).
  - Fast path/docs-only: “Docs/ignore-only change. No code checks run.” plus `git diff --stat "origin/$CONFIRMED_BASE..HEAD"`.
- **Config/secrets changes:** if you add or rename any env var, add the name to `.env.example` in the same PR and set values in Infisical `dev`, `staging`, and `prod` (per README). Tick the checkboxes truthfully.
- **Risk if this breaks:** one line: what breaks and how you notice it (logs, alerts, or user-facing symptom).
```

New text:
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
```

- [ ] **Step 3: Update the fast-path Test plan wording**

Old text:
```
- In the body, write in Test plan: “Docs/ignore-only change. No code checks run.” plus the `git diff --stat "origin/$CONFIRMED_BASE..HEAD"` result. For a flagged file, add its confirmation/build result.
```

New text:
```
- In the body, write in Test plan: `- [ ] Docs/ignore-only change. No code checks run.` plus the `git diff --stat "origin/$CONFIRMED_BASE..HEAD"` result. For a flagged file, add its confirmation/build result.
```

- [ ] **Step 4: Update the guardrail line about Jira**

Old text:
```
- Always generate a PR body file before creating the PR. Use the PR body template below. Fill Summary from the change and commits, add Jira line only if a real ticket key (`<PROJECT>-<number>`, e.g. `SLK-123`) exists (omit otherwise), write Test plan with exact commands/results or the fast-path note, complete the Config/secrets checklist, and write a one-line Risk.
```

New text:
```
- Always generate a PR body file before creating the PR. Use the PR body template below. Fill Summary (Why/What/Impact) from the change and commits, write the Jira section with a clickable link when a real ticket key (`<PROJECT>-<number>`, e.g. `SLK-123`) exists (otherwise `None`), write Test plan with exact commands/results or the fast-path note, complete the Config/secrets & infra checklist, and write Risk with a Low/Medium/High level.
```

- [ ] **Step 5: Commit**

```bash
git add .agents/skills/create-pr/SKILL.md
git commit -m "docs: update create-pr PR body template"
```

### Task 2: Mirror edits to `.claude/skills/create-pr/SKILL.md`

**Files:**
- Modify: `.claude/skills/create-pr/SKILL.md`

**Interfaces:**
- Consumes: the exact edits from Task 1.
- Produces: byte-identical copy of `.agents/skills/create-pr/SKILL.md` (before version bump).

- [ ] **Step 1: Apply the same four edits (template block, notes, fast-path note, guardrail line) to this file.**

Use the same old/new text pairs from Task 1.

- [ ] **Step 2: Commit**

```bash
git add .claude/skills/create-pr/SKILL.md
git commit -m "docs: mirror create-pr PR body template update"
```

### Task 3: Bump version in both files

**Files:**
- Modify: `.agents/skills/create-pr/SKILL.md`
- Modify: `.claude/skills/create-pr/SKILL.md`

- [ ] **Step 1: Replace `Version: 1.18, updated 2026-12-18.` with `Version: 1.19, updated 2026-12-18.` in both files.**

- [ ] **Step 2: Commit**

```bash
git add .agents/skills/create-pr/SKILL.md .claude/skills/create-pr/SKILL.md
git commit -m "docs: bump create-pr skill to 1.19"
```

### Task 4: Verify

**Files:** none modified.

- [ ] **Step 1: Confirm both files are byte-identical**

Run: `cmp .agents/skills/create-pr/SKILL.md .claude/skills/create-pr/SKILL.md`
Expected: no output (exit 0).

- [ ] **Step 2: Confirm version bumped**

Run: `grep -n "Version:" .agents/skills/create-pr/SKILL.md .claude/skills/create-pr/SKILL.md`
Expected: `Version: 1.19, updated 2026-12-18.` in both.

- [ ] **Step 3: Confirm new template sections present**

Run: `grep -n "Screenshots / Output\|Config, secrets & infra\|## Summary" .agents/skills/create-pr/SKILL.md`
Expected: matches for all three.

## Execution Handoff

Plan complete and saved to `docs/superpowers/plans/2026-12-18-pr-body-template-update.md`. Please review the plan. Does it capture what you want? If you want me to implement it, say "implement" and I will run subagent-driven development or native execution.