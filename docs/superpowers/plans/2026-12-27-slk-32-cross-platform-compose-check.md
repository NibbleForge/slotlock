# SLK-32 Cross-Platform Compose Check Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Verify the Docker Compose dev stack starts and `php artisan test` passes on Linux (Fedora, SELinux enforcing), WSL2, and Apple Silicon, and add a per-platform troubleshooting section to `docs/local-setup.md`.

**Architecture:** The dev stack builds the app image with `COPY . .` and runs as the non-root `app` user (uid 1000); it does not bind-mount application code. Data services use pinned multi-arch images. Verification is manual per platform, with steps and expected output recorded so a maintainer can repeat them. No CI job is added for WSL2 or Apple Silicon (runners are Linux x86_64 only).

**Tech Stack:** Docker Compose, `Dockerfile` (`php:8.4-cli`), `mongo:8.0.40`, `redis:7.4.12-alpine`, `axllent/mailpit:v1.31.0`, `scripts/preflight.sh`, `.gitattributes`.

**Spec:** SLK-32 ticket (pasted requirements). ONBOARDING Phase 1 notes (WSL2, Apple Silicon); SLK-2 (Fedora, SELinux `:z`); SLK-18 (non-root container); SLK-15 (`.gitattributes`).

## Global Constraints

- Do not disable SELinux; add `:z` to bind mounts only if bind mounts exist (they do not in the current compose file).
- Do not change `.env` or `.env.*` (except `.env.example`).
- No new secrets and no infra changes.
- Pinned images stay unchanged: `mongo:8.0.40`, `redis:7.4.12-alpine`, `axllent/mailpit:v1.31.0`.
- App container user stays non-root (uid 1000) per SLK-18.
- On Windows, keep the repo inside the WSL filesystem; do not run from `/mnt/c`.
- Line endings governed by `.gitattributes` (LF for `*.sh`, `Dockerfile`, compose files).

## Review Focus

- SELinux denial if a future change adds a bind mount without `:z`. (Task 1)
- Storage not writable if code is bind-mounted over the image's owned tree. (Task 1, documented)
- CRLF line endings breaking `preflight.sh` on WSL2/Windows. (Task 2)
- Pinned images lacking an arm64 manifest. (Task 3)
- PHP `pecl` extensions (`mongodb`, `redis`) failing to compile on arm64. (Task 3)
- Missing per-platform symptom/fix in the docs. (Task 4)

## Pushback (ponytail ultra)

- No bind-mount dev override added: the current setup copies code at build time, so the SELinux `:z` and host UID/GID items do not apply. They are recorded and closed instead of building an override nobody asked for.
- No CI job for WSL2/Apple Silicon: runners are Linux x86_64 only; verification stays manual and documented.
- No Dockerfile architecture change; only verification and docs.

---

### Task 1: Linux (Fedora, SELinux enforcing) — verify and record the no-bind-mount decision

**Files:**
- Modify: `docs/local-setup.md`

**Interfaces:**
- Produces: a "Linux / Fedora (SELinux)" subsection in `docs/local-setup.md` with symptom and fix.

- [ ] **Step 1: Confirm there are no app bind mounts**

Run: `grep -n 'volumes:' docker-compose.yml`
Expected: only the named `mongo-data` volume under `mongo:`; no `./...:/var/www/html` style mount for `app`.

- [ ] **Step 2: Confirm SELinux is enforcing**

Run: `getenforce`
Expected: `Enforcing`. (Reference machine: Fedora 45, x86_64; see `SETUP.md`.)

- [ ] **Step 3: Start the stack**

Run: `./scripts/preflight.sh && docker compose up -d --wait --build`
Expected: preflight prints `preflight: PASS`; app container starts after mongo/redis are healthy.

- [ ] **Step 4: Run the tests**

Run: `docker compose exec app php artisan test`
Expected: PASS.

- [ ] **Step 5: Confirm storage is writable by the container user**

Run: `docker compose exec app sh -c 'touch storage/logs/.probe && rm storage/logs/.probe'`
Expected: exit code 0.

- [ ] **Step 6: Confirm the app user is non-root**

Run: `docker compose exec app id`
Expected: uid not 0 (uid 1000).

- [ ] **Step 7: Record the no-bind-mount decision in docs**

In `docs/local-setup.md`, add under the new platform section:

> The dev stack does not bind-mount application code; the image copies it at build time (`COPY . .`). Because of this, SELinux `:z` labels and host UID/GID build args are not needed, and `storage/` and `bootstrap/cache` are owned by the `app` user (uid 1000) inside the image.
>
> If you later add a bind mount for live reload, add `:z` to that mount on SELinux systems and pass `USER_UID`/`USER_GID` as build args so the container user matches the host user. Symptom of a missing label: `Permission denied` on `storage/` and an AVC denial in `ausearch -m avc`. Symptom of a UID mismatch: `Permission denied` writing `storage/` or `bootstrap/cache/` with no AVC denial.

- [ ] **Step 8: Commit**

```bash
git add docs/local-setup.md
git commit -m "SLK-32: record Linux/Fedora compose verification and no-bind-mount decision"
```

---

### Task 2: WSL2 — verify and document

**Files:**
- Modify: `docs/local-setup.md`

**Interfaces:**
- Produces: a "Windows / WSL2" subsection in `docs/local-setup.md` with symptom and fix.

- [ ] **Step 1: Keep the repo inside the WSL filesystem**

Run (in WSL): `pwd` after `cd ~/slotlock` (or the clone path under the Linux home directory).
Expected: path does not start with `/mnt/`. Running from `/mnt/c/...` is slow and breaks file watching.

- [ ] **Step 2: Confirm line endings are LF**

Run: `file scripts/preflight.sh` and `git ls-files --eol | grep -v 'i/lf' | head`
Expected: `scripts/preflight.sh` is ASCII text with no CRLF; no tracked text file shows CRLF.

- [ ] **Step 3: Run preflight inside WSL**

Run: `./scripts/preflight.sh`
Expected: `preflight: PASS` (warnings are acceptable before Phase 2).

- [ ] **Step 4: Start the stack and run tests inside WSL**

Run: `docker compose up -d --wait --build && docker compose exec app php artisan test`
Expected: stack starts; tests PASS. Docker commands work from WSL because they talk to the same engine (Docker Desktop WSL 2 backend).

- [ ] **Step 5: Record symptoms and fixes in docs**

In `docs/local-setup.md`, add:

> **WSL2**
> - Symptom: `preflight.sh` fails with `$'\r': command not found` or `bad interpreter`. Cause: CRLF line endings. Fix: `git config --global core.autocrlf true` (Windows) or `sed -i 's/\r$//' scripts/preflight.sh`, then re-checkout; `.gitattributes` already forces LF for `*.sh`, `Dockerfile`, and compose files.
> - Symptom: very slow builds or file-watching errors. Cause: repo lives under `/mnt/c`. Fix: clone into the WSL filesystem (`~/slotlock`) and run all commands there.
> - Symptom: `docker: command not found` inside WSL. Fix: enable WSL integration for the distro in Docker Desktop (Settings -> Resources -> WSL Integration).

- [ ] **Step 6: Commit**

```bash
git add docs/local-setup.md
git commit -m "SLK-32: add WSL2 compose verification and troubleshooting"
```

---

### Task 3: Apple Silicon — verify and document

**Files:**
- Modify: `docs/local-setup.md`

**Interfaces:**
- Produces: an "Apple Silicon (arm64)" subsection in `docs/local-setup.md` with symptom and fix.

- [ ] **Step 1: Confirm the pinned images publish arm64 manifests**

Run (on any machine with Docker): `docker manifest inspect mongo:8.0.40 | grep -i arm64` and the same for `redis:7.4.12-alpine` and `axllent/mailpit:v1.31.0`.
Expected: each image lists an `arm64` (or `linux/arm64`) entry. If an image lacks arm64, do not change the pin without a ticket; record the gap and ask the team lead.

- [ ] **Step 2: Build the app image on arm64**

Run (on Apple Silicon): `docker compose build app`
Expected: `pecl install mongodb redis` compiles and `npm ci && npm run build` succeeds. Base image `php:8.4-cli` is multi-arch.

- [ ] **Step 3: Start the stack and run tests on arm64**

Run: `docker compose up -d --wait && docker compose exec app php artisan test`
Expected: stack starts; tests PASS.

- [ ] **Step 4: Record symptoms and fixes in docs**

In `docs/local-setup.md`, add:

> **Apple Silicon (arm64)**
> - Symptom: `image ... no matching manifest for linux/arm64`. Cause: a pinned image without an arm64 variant. Fix: confirm the pin with `docker manifest inspect <image>`; do not change the pin without a ticket — raise it with the team lead.
> - Symptom: `pecl install mongodb` or `redis` fails to compile. Cause: missing build tooling in the image. Fix: the `Dockerfile` installs `build-essential` and `libssl-dev` before `pecl install`; keep those lines and rebuild with `--no-cache`.
> - Symptom: `npm ci` fails on a native module. Fix: rebuild with `--no-cache` and confirm Node 22 is used (`node:22-bookworm-slim` base for the copied binaries).

- [ ] **Step 5: Commit**

```bash
git add docs/local-setup.md
git commit -m "SLK-32: add Apple Silicon compose verification and troubleshooting"
```

---

### Task 4: Add the per-platform troubleshooting section to `docs/local-setup.md`

**Files:**
- Modify: `docs/local-setup.md`

**Interfaces:**
- Consumes: subsections from Tasks 1-3.
- Produces: one "## Platform notes" section with "### Linux / Fedora (SELinux)", "### Windows / WSL2", and "### Apple Silicon (arm64)" subsections, each listing Symptom and Fix.

- [ ] **Step 1: Add the section**

Insert a `## Platform notes` section (before "## See also") consolidating the three subsections from Tasks 1-3, each with a short table or bullet list of Symptom -> Fix. Include the no-bind-mount note from Task 1 Step 7.

- [ ] **Step 2: Verify the doc renders and links resolve**

Run: `grep -n '## Platform notes\|### ' docs/local-setup.md`
Expected: section and three subsections present; no broken relative links.

- [ ] **Step 3: Commit**

```bash
git add docs/local-setup.md
git commit -m "SLK-32: add per-platform troubleshooting section to local-setup.md"
```

---

## Self-review notes

- Spec coverage: Linux/Fedora SELinux start+tests (Task 1), storage writable (Task 1 Step 5), SELinux `:z` rather than disabling (Task 1 Step 7), WSL2 repo-in-WSL + line endings + preflight (Task 2), Apple Silicon image + extension verification (Task 3), per-platform troubleshooting section (Task 4). Items that do not apply because there is no bind mount (UID/GID build args, `:z` on app code) are recorded and closed in Task 1.
- Step scan: each step names one command or one doc edit; no "handle edge cases" or "add appropriate validation" lines.
- Type consistency: image tags, paths, and command names match the repo (`docker compose`, `scripts/preflight.sh`, `docs/local-setup.md`).
- Review Focus: each of the six items maps to a task step above.
- Proportion: the plan is shorter than the SLK-32 ticket text it implements; no code bodies beyond the doc snippets the spec fixes.