# Document linux-libc-dev removal in Dockerfile

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Document the reason `linux-libc-dev` is removed from the runtime image so the CVE workaround is not mistaken for a mistake.

**Architecture:** One comment block above the removal line in the Dockerfile runtime stage. No code or config changes. The base image is already pinned by digest (`sha256:d651...`), so the pinning half of the suggested refactor is already in place.

**Tech Stack:** Dockerfile.

**Spec:** DEBT-06 finding from the find-issues audit on dev (2026-12-31).

## Global Constraints

- Do not change `.env` or `.env.*` files.
- Keep the existing pinned base image digest (`sha256:d651ca5519da2540f5c7c90488f6e6296a8a768abe6d379a6f53b73d5c413b89`).
- Keep the removal line itself; only add documentation above it.

## Review Focus

- The comment must name the CVE workaround reason and the pinned digest it applies to.
- The comment must state the upgrade trigger: when the base image digest changes, re-check whether `linux-libc-dev` still ships a vulnerable kernel header.
- The comment must note the removal is safe because `apt-get remove` exits 0 when the package is absent (verified against the pinned digest).
- No Trivy exception file is added; the repo has no Trivy config, so adding one would add a new system with no consumer.

---

### Task 1: Document the removal in the Dockerfile runtime stage

**Files:**
- Modify: `Dockerfile`

**Interfaces:**
- Consumes: the existing runtime `RUN` block that removes `linux-libc-dev`.
- Produces: a comment block immediately above that `RUN` block.

- [ ] **Step 1: Add the comment block**

Replace the current runtime block:

```
# hadolint ignore=DL3008
RUN apt-get update && apt-get install -y --no-install-recommends libssl3t64 \
 && apt-get remove --purge -y linux-libc-dev \
 && apt-get autoremove --purge -y \
 && rm -rf /var/lib/apt/lists/* \
 && useradd -m -u 1000 app
```

with:

```
# linux-libc-dev is removed to clear Trivy CVEs reported against the
# kernel headers shipped in the pinned runtime base image digest below.
# Base image (keep in sync with the runtime FROM line): php:8.4-cli@sha256:d651ca5519da2540f5c7c90488f6e6296a8a768abe6d379a6f53b73d5c413b89
# When the base image digest changes, re-check whether linux-libc-dev still
# ships a vulnerable header and remove this line if it no longer does.
# Safe to keep unconditionally: apt-get remove exits 0 when the package is
# absent, so a base image that never shipped it is unaffected.
# hadolint ignore=DL3008
RUN apt-get update && apt-get install -y --no-install-recommends libssl3t64 \
 && apt-get remove --purge -y linux-libc-dev \
 && apt-get autoremove --purge -y \
 && rm -rf /var/lib/apt/lists/* \
 && useradd -m -u 1000 app
```

- [ ] **Step 2: Verify the Dockerfile still builds**

Run: `docker build -t slotlock-test .`
Expected: build succeeds. The diff still shows the `linux-libc-dev` removal line.

- [ ] **Step 3: Commit**

```bash
git add Dockerfile
git commit -m "docs: document linux-libc-dev removal in Dockerfile runtime stage"
```

---

Plan complete and saved to `docs/superpowers/plans/2027-01-02-document-linux-libc-dev-removal.md`. Please review the plan. Does it capture what you want?