# Locate or Restore the Project Plan and ADRs (SLK-25)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Settle where the project plan and ADRs live, put them in the repo or link them from ONBOARDING.md, or record who writes ADR-008 by when.

**Architecture:** One human-gated step (ask the owner) then a small doc edit. No code, no tests.

**Tech Stack:** Markdown docs, Jira comments.

**Spec:** SLK-25 (this ticket); blocked by none; blocks SLK-21, SLK-26.

## Global Constraints

- Do not invent ADR or plan content. Only import or link what the owner confirms exists.
- ADR-008 must not be created as a placeholder. If it does not exist, record the gap and name an owner and date.
- SLK-21 owns the "Status at a glance" table fix; SLK-25 only feeds the outcome.

## Review Focus

- Whether "Status at a glance" still claims plan/ADRs "Exists" after this work (SLK-21 checks).
- ADR-008 listed as open prerequisite on the spike ticket if docs cannot be found.
- ONBOARDING.md "Project documentation" section points to the real location.

---

### Task 1: Ask the owner where the plan and ADRs live (human-gated)

**Files:** None (Jira comment / notes).

- [ ] **Step 1: Ask the project owner** whether the project plan and ADRs exist (another repo, a drive, notes, or never written). Record the answer verbatim.
- [ ] **Step 2: Record the outcome** as a comment on SLK-25: location or "do not exist", plus who writes ADR-008 and by when if absent.

### Task 2: Apply the outcome to the repo docs

**Files:**
- Modify: `ONBOARDING.md` (Project documentation section)
- Modify: `README.md` (Project documentation section)
- Create (only if owner confirms): `docs/adr/` files or `docs/project-plan.md` (or link instead)

- [ ] **Step 1: If the docs exist, import or link them** under `docs/` or from ONBOARDING.md and README.md "Project documentation". Do not rewrite content.
- [ ] **Step 2: If they do not exist, add a short note** in ONBOARDING.md and README.md "Project documentation" stating they are not in the repo and naming the ADR-008 owner and date.
- [ ] **Step 3: Commit**

```bash
git add ONBOARDING.md README.md docs/
git commit -m "docs: record location of project plan and ADRs (SLK-25)"
```

Skip the commit if no files changed.

### Task 3: Tell the SLK-21 owner the outcome

**Files:** None (Jira comment).

- [ ] **Step 1: Comment on SLK-21** with the SLK-25 outcome so its "Status at a glance" table is corrected accurately.
- [ ] **Step 2: If docs were not found, confirm ADR-008** is still listed as an open prerequisite on the spike ticket (SLK-26).

---

## Ponytail pushback

- This ticket is mostly human coordination; the only repo change is a doc pointer or note. No plan/ADR content is fabricated.
- No tests apply; verification is reading the edited doc and the Jira comments.
- SLK-21 keeps ownership of the table edit to avoid duplicate edits.