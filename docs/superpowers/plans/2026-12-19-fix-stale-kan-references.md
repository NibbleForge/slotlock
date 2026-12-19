# Fix Stale KAN- References in Phase 1 Tickets and Docs

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remove every stale `KAN-` reference from Jira Phase 1 tickets and repo docs, replacing each with its confirmed `SLK-` counterpart, and record unclear ones for the lead.

**Architecture:** Audit Jira and the repo docs for `KAN-` and `KAN project`, confirm each match, then replace only those. No code changes.

**Tech Stack:** Jira (text only), repo Markdown docs.

**Spec:** SLK-4 (key mismatch note); SLK-1, SLK-7, SLK-9, SLK-10.

## Global Constraints

- Numbers appear to match (KAN-1 is SLK-1, etc.), but confirm each one before replacing.
- Change nothing else in the affected descriptions.
- A reference with an unclear target must be listed in a comment on SLK-4 for the lead; do not guess.

## Review Focus

- `KAN-` in "Depends on" lines or steps of SLK-4, SLK-7, SLK-9, SLK-10.
- `KAN project` wording in SLK-1 onboarding instructions.
- `KAN` mentions in README, ONBOARDING.md, and docs/.
- An unclear target left in Jira fails the acceptance criterion.

---

### Task 1: Audit Jira for KAN references

**Files:** None (Jira only).

- [ ] **Step 1: Search Jira for `KAN-` and `KAN project`**

  Run the Jira search (JQL: `text ~ "KAN-" OR text ~ "KAN project"` in project SLK, or manual search) for `KAN-` and `KAN project`; list every hit with its ticket key and the surrounding text.

- [ ] **Step 2: Confirm each hit's target**

  For each hit, decide which `SLK-` ticket it means (using the number match, confirmed). Mark any hit whose target is unclear.

- [ ] **Step 3: Record the audit result**

  Keep the list (ticket, old text, confirmed target, or "unclear") for the SLK-4 comment in Task 4. No edits yet.

### Task 2: Replace confirmed references in Jira

**Files:** None (Jira only).

- [ ] **Step 1: Replace each confirmed `KAN-` reference**

  Edit the ticket description: replace only the `KAN-` token with the confirmed `SLK-` token. Change nothing else.

- [ ] **Step 2: Replace `KAN project` wording in SLK-1**

  Replace "the KAN project" with the confirmed wording (ask the lead if unclear). Change only that phrase.

- [ ] **Step 3: Verify no `KAN-` remains in Jira**

  Re-run the Jira search for `KAN-` and `KAN project`; expected: zero hits (except unclear ones identified in Task 1).

### Task 3: Verify repo docs (no edits expected)

**Files:** None (verification only).

- [ ] **Step 1: Search repo docs for `KAN`**

  Run: `grep -rn "KAN" README.md ONBOARDING.md docs/ 2>/dev/null` (or `rg "KAN"`).

  Expected: no hits (already confirmed). If a hit appears, fix or record it per Task 4.

### Task 4: Comment on SLK-4 and verify

**Files:** None (Jira comment), plus repo docs only if Task 3 found a hit.

- [ ] **Step 1: List unclear references**

  For each unclear target from Task 1, add a comment on SLK-4 listing it for the lead. Do not guess.

- [ ] **Step 2: State the key decision**

  Add a comment on SLK-4 stating the project key is SLK and the guide uses `SLK-XXX`.

- [ ] **Step 3: Re-search Jira and repo docs**

  Run both searches again. Expected: no `KAN-` or `KAN project` reference remains, except unclear ones already listed in the SLK-4 comment.

- [ ] **Step 4: Commit any doc changes**

  ```bash
  git add README.md ONBOARDING.md docs/
  git commit -m "docs: replace stale KAN references with SLK"
  ```

  Skip if no doc files changed.
