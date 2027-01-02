# Simplify PECL bootstrap fallback in Dockerfile

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remove the interactive go-pear.phar fallback from the Dockerfile build stage because the pinned php:8.4-cli image ships pecl.

**Architecture:** Delete the `if ! command -v pecl` conditional, keep the direct `pecl install` line, and add one explanatory comment.

**Tech Stack:** Dockerfile.

**Spec:** DEBT-07 finding from the find-issues audit on dev (2026-12-31).

## Global Constraints

- Do not change `.env` or `.env.*` files.
- Keep the pinned base image digest (`sha256:d651ca5519da2540f5c7c90488f6e6296a8a768abe6d379a6f53b73d5c413b89`).
- Do not add a dependency or a new system.

## Review Focus

- pecl must be present in the pinned base image (verified: `/usr/local/bin/pecl`).
- If the base image digest changes, re-check that pecl still ships before relying on it.
- The `pecl install mongodb-2.6.0 redis-6.4.0` line must remain unchanged.

---

### Task 1: Remove the conditional fallback

**Files:**
- Modify: `Dockerfile`

**Interfaces:**
- Consumes: the existing build-stage `RUN` block.
- Produces: the same block without the `if ! command -v pecl` fallback, plus one explanatory comment.

- [ ] **Step 1: Edit the build-stage RUN block**

Replace:

```
RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential=12.12 git=1:2.47.3-0+deb13u1 unzip=6.0-29+deb13u1 libssl-dev=3.5.10-1~deb13u1 \
 && if ! command -v pecl >/dev/null 2>&1; then php -r "copy('https://pear.php.net/install-pear.phar','/tmp/go-pear.phar');" && php /tmp/go-pear.phar && rm -f /tmp/go-pear.phar; fi \
 && pecl install mongodb-2.6.0 redis-6.4.0 \
```

with:

```
# pecl ships in php:8.4-cli; fallback removed (DEBT-07)
RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential=12.12 git=1:2.47.3-0+deb13u1 unzip=6.0-29+deb13u1 libssl-dev=3.5.10-1~deb13u1 \
 && pecl install mongodb-2.6.0 redis-6.4.0 \
```

- [ ] **Step 2: Verify the Dockerfile still builds**

Run: `docker build --target build -t slotlock-test .`
Expected: build succeeds and `pecl install` runs without the fallback.

- [ ] **Step 3: Commit**

```bash
git add Dockerfile
git commit -m "refactor: remove pecl bootstrap fallback from Dockerfile build stage [SLK-40]"
```

---

Plan complete and saved to `docs/superpowers/plans/2027-01-02-simplify-pecl-bootstrap-fallback-dockerfile.md`. Please review the plan. Does it capture what you want?"