# Remove Magic `null` Redis Password Handling Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remove the magic `"null"` Redis password sentinel from `docker-compose.yml` so empty means no auth and any real value (including `null`) is treated as a password.

**Architecture:** Delete only the `!= "null"` comparison in the two Redis shell checks (startup command and healthcheck). Keep the existing `-n "${REDIS_PASSWORD:-}"` / empty-default contract; no new normalization code is needed because `.env.example`, docs, and Compose already default `REDIS_PASSWORD` to empty.

**Tech Stack:** Docker Compose YAML, POSIX shell, existing shell test scripts.

**Spec:** User request (2027-01-02, DEBT-03 from find-issues audit on dev 2026-12-31): “Remove magic 'null' Redis password handling in compose … Normalize unset/empty values upstream so empty means no auth, then remove the string comparison.” Upstream normalization is already present (`${REDIS_PASSWORD:-}` in Compose, `REDIS_PASSWORD=` in `.env.example`, docs say “Empty”); this plan covers only the sentinel removal.

## Global Constraints

- Do not treat the literal password value `null` as “no auth”.
- Empty/unset `REDIS_PASSWORD` means no Redis auth (current local contract).
- Do not add a dependency or a new config layer.
- Do not touch `.env` / `.env.*` except `.env.example` is unchanged (it already uses empty).
- Keep the change limited to the reported location (`docker-compose.yml`) plus one regression check in an existing CI-run test.

## Review Focus

- A real password value of `null`: Redis must start with `--requirepass null` / healthcheck must use `redis-cli -a "null"` (the checks must key off non-empty, not a banned string).
- Unset/empty password: Redis must start without `--requirepass` and healthcheck must use plain `redis-cli ping`.
- No other `null` sentinel behavior is changed (for example `QUEUE_FAILED_DRIVER:-null` remains intentional).

---

### Task 1: Remove the Redis password sentinel

**Files:**
- Modify: `docker-compose.yml` (redis `command` and `healthcheck`)
- Test: `tests/config-contract.test.sh`

**Interfaces:**
- Consumes: existing Compose contract `${REDIS_PASSWORD:-}` defaults to empty (`docker-compose.yml`, `.env.example`, `docs/configuration.md`).
- Produces: Redis auth enabled only when `REDIS_PASSWORD` is non-empty; no `"null"` string comparison remains in `docker-compose.yml`.

- [ ] **Step 1: Write the failing test**

Add this block near the end of `tests/config-contract.test.sh`, before the script exits, using the existing `$repo` variable:

```sh
# REDIS_PASSWORD: empty means no auth; no magic "null" sentinel (DEBT-03).
# Scan every REDIS_PASSWORD comparison, including the escaped healthcheck form.
if grep -n 'REDIS_PASSWORD' "$repo/docker-compose.yml" | grep -q '!=.*null'; then
  echo 'FAIL: docker-compose.yml still uses magic "null" REDIS_PASSWORD sentinel' >&2
  exit 1
fi
echo 'PASS: docker-compose.yml has no REDIS_PASSWORD null sentinel'
```

- [ ] **Step 2: Run test to verify it fails**

Run: `sh tests/config-contract.test.sh`
Expected: FAIL with `FAIL: docker-compose.yml still uses magic "null" REDIS_PASSWORD sentinel`

- [ ] **Step 3: Remove the sentinel in `docker-compose.yml`**

In the `redis` service:

- Change the command condition from:
  ```sh
  if [ -n "$${REDIS_PASSWORD:-}" ] && [ "$${REDIS_PASSWORD}" != "null" ]; then
  ```
  to:
  ```sh
  if [ -n "$${REDIS_PASSWORD:-}" ]; then
  ```
- Change the healthcheck condition by removing only ` && [ \"$${REDIS_PASSWORD}\" != \\\"null\\\" ]` from:
  ```sh
  if [ -n \"$${REDIS_PASSWORD:-}\" ] && [ \"$${REDIS_PASSWORD}\" != \\\"null\\\" ]; then redis-cli -a \"$$REDIS_PASSWORD\" --no-auth-warning ping; else redis-cli ping; fi | grep -q PONG
  ```
  so it becomes:
  ```sh
  if [ -n \"$${REDIS_PASSWORD:-}\" ]; then redis-cli -a \"$$REDIS_PASSWORD\" --no-auth-warning ping; else redis-cli ping; fi | grep -q PONG
  ```

Keep the rest of both lines unchanged.

- [ ] **Step 4: Run test to verify it passes**

Run: `sh tests/config-contract.test.sh`
Expected: PASS, including `PASS: docker-compose.yml has no REDIS_PASSWORD null sentinel`

- [ ] **Step 5: Commit**

```bash
git add tests/config-contract.test.sh docker-compose.yml
git commit -m "fix(compose): remove magic null redis password sentinel"
```
