# SLK-36 Husky Jira Branch Link Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a Husky pre-push hook that links a SLK ticket branch to its Jira issue when pushed.

**Architecture:** A small Node script keeps the Jira call logic out of the shell hook. The pre-push hook calls it with the current branch name. The hook always exits 0; it prints one short notice on any failure and never prints the token or Authorization header. The same script is reusable from CI tests.

**Tech Stack:** Node 22, npm, Husky v9, Jira Cloud REST API (POST /rest/api/3/issue/<KEY>/remotelink), basic auth with email + Atlassian API token.

**Spec:** User request "[Phase 2] Add a Husky pre-push hook that links the branch to its SLK ticket in Jira".

## Global Constraints

- Branch pattern: `<name>/SLK-<number>/...`. Key = `SLK-<number>`. Skip `dev`, `main`, `dependabot/*` and branches without a key. Final skipped names come from SLK-27; for this plan use `dev`, `main`, `dependabot/*` until SLK-27 settles them.
- Personal env vars (names): `JIRA_BASE_URL`, `JIRA_EMAIL`, `JIRA_API_TOKEN`. Placeholders go in `.env.example` with a note that they are personal. Do not add them to the shared Infisical environments. This is the documented exception to the epic rule that every new variable goes into all three.
- Jira call: POST `/rest/api/3/issue/<KEY>/remotelink`, basic auth with email and API token. Body: `globalId` (for example `github-branch:<owner>/<repo>:<branch>`), `object.url` = `https://github.com/<owner>/<repo>/tree/<branch>`, `object.title` = `Branch: <branch>`. Same `globalId` each run makes the call update the link, not duplicate it. Owner and repo come from `git remote get-url origin` (both SSH and HTTPS forms).
- Timeout: 5 seconds.
- Hook always exits 0 on Jira or network problems. Never print the token, the Authorization header, or a URL containing credentials.
- `HUSKY=0` skips the hook in CI (`npm ci` in `.github/workflows/ci.yml` already sets that convention) and for skipped branch names.
- Keep Husky's `core.hooksPath`. Do not run `pre-commit install` from the pre-push hook. SLK-6 (Gitleaks) continues to run from `.husky/pre-commit`.

## Review Focus

- Missing personal variables: push succeeds, one notice printed, no token in output. Covered by Task 2 and Task 3.
- Jira unreachable or 401/404/5xx: push succeeds, one notice printed, no token in output. 404 for a nonexistent key (e.g. SLK-9999) handled the same way. Covered by Task 2.
- Skipped branches (`dev`, `main`, `dependabot/*`, no-key branch): no Jira call made. Covered by Task 2 + Task 3.
- Idempotency: pushing the same branch twice leaves exactly one remote link. Covered by Task 2 (same `globalId`).
- Fresh clone: `npm ci` and `pre-commit install` both succeed, and a planted fake credential is still blocked by the pre-commit Gitleaks hook. Covered by Task 5.

---

### Task 1: Confirm existing hooks

**Files:**
- Read: `.husky/`, `package.json`, `.env.example`, `.github/workflows/ci.yml`, `docs/husky.md`

**Interfaces:**
- Consumes: nothing coded yet.
- Produces: confirmation that `.husky/` exists with `pre-commit`, `commit-msg`, `pre-push` and Husky is installed.

- [ ] **Step 1: Confirm `.husky/` exists and how Husky is installed**

Run: `ls -la .husky/` and `grep -A2 '"prepare"' package.json` and `grep '"husky"' package.json`.
Expected: `.husky/` exists with `pre-commit`, `commit-msg`, `pre-push`; `package.json` has `"prepare": "husky"` and `"husky": "^9.0.0"` (already true in this repo).

- [ ] **Step 2: Confirm Gitleaks pre-commit hook is present**

Run: `cat .husky/pre-commit`.
Expected: contains `pre-commit run gitleaks`.

---

### Task 2: Add the Node script that links the branch to Jira

**Files:**
- Create: `scripts/jira-branch-link.js`
- Create: `tests/jira-branch-link.test.js`
- Modify: none

**Interfaces:**
- Consumes: current branch name passed as the first argument; env vars `JIRA_BASE_URL`, `JIRA_EMAIL`, `JIRA_API_TOKEN`; git remote `origin` URL from `git remote get-url origin`.
- Produces: a module exporting `ownerRepoFromRemote(remoteUrl) -> { owner, repo }`, `hasKey(branch) -> boolean`, and `linkBranch(branch, options) -> Promise<string | null>`. `linkBranch` accepts optional `options.fetch` (defaults to global fetch) and `options.remoteUrl` (defaults to `git remote get-url origin`) for dependency injection. It returns a notice string on failure or null on success. It never prints the token or Authorization header. The script's CLI entry point prints the notice to stderr and exits 0.

- [ ] **Step 1: Write the failing test**

Create `tests/jira-branch-link.test.js`:

```js
const assert = require('node:assert/strict');
const { test } = require('node:test');
const { ownerRepoFromRemote, hasKey, linkBranch } = require('../scripts/jira-branch-link');

function makeFetch(status, body) {
  return async () => ({
    ok: status >= 200 && status < 300,
    status,
    text: async () => body || '',
  });
}

test('ownerRepoFromRemote parses SSH and HTTPS remote URLs', () => {
  assert.deepEqual(ownerRepoFromRemote('git@github.com:slotlock/slotlock.git'),
    { owner: 'slotlock', repo: 'slotlock' });
  assert.deepEqual(ownerRepoFromRemote('https://github.com/slotlock/slotlock.git'),
    { owner: 'slotlock', repo: 'slotlock' });
  assert.deepEqual(ownerRepoFromRemote('git@github.com:slotlock/slotlock'),
    { owner: 'slotlock', repo: 'slotlock' });
  assert.deepEqual(ownerRepoFromRemote('https://github.com/slotlock/slotlock'),
    { owner: 'slotlock', repo: 'slotlock' });
});

test('hasKey returns true only for branches with an SLK key', () => {
  assert.equal(hasKey('dev'), false);
  assert.equal(hasKey('main'), false);
  assert.equal(hasKey('staging'), false);
  assert.equal(hasKey('dependabot/npm/react-18.3.0'), false);
  assert.equal(hasKey('kryss/SLK-36/husky-jira-branch-link'), true);
  assert.equal(hasKey('kryss/docs/update-readme'), false);
});

test('linkBranch returns null and makes no Jira call for skipped branches', async () => {
  let called = false;
  const fetch = async () => { called = true; return { ok: true, status: 200, text: async () => '' }; };
  for (const branch of ['dev', 'main', 'dependabot/npm/react-18.3.0', 'kryss/docs/update-readme']) {
    const notice = await linkBranch(branch, { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
    assert.equal(notice, null, branch);
  }
  assert.equal(called, false);
});

test('linkBranch posts the correct remote link body', async () => {
  let capturedBody;
  const fetch = async (url, opts) => {
    capturedBody = JSON.parse(opts.body);
    return { ok: true, status: 200, text: async () => '' };
  };
  const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.equal(notice, null);
  assert.equal(capturedBody.globalId, 'github-branch:slotlock/slotlock:kryss/SLK-36/husky-jira-branch-link');
  assert.equal(capturedBody.object.url, 'https://github.com/slotlock/slotlock/tree/kryss/SLK-36/husky-jira-branch-link');
  assert.equal(capturedBody.object.title, 'Branch: kryss/SLK-36/husky-jira-branch-link');
});

test('linkBranch prints one notice and exits 0 when Jira returns 401', async () => {
  const fetch = makeFetch(401, 'unauthorized');
  const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.match(notice, /notice/i);
  assert.doesNotMatch(notice, /test-token/);
  assert.doesNotMatch(notice, /Authorization/);
});

test('linkBranch prints one notice and exits 0 when Jira returns 404', async () => {
  const fetch = makeFetch(404, 'not found');
  const notice = await linkBranch('kryss/SLK-9999/test', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.match(notice, /notice/i);
});

test('linkBranch prints one notice and exits 0 when the network is down', async () => {
  const fetch = async () => { throw new Error('ECONNREFUSED'); };
  const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.match(notice, /notice/i);
});

test('linkBranch never prints the token or Authorization header in any notice', async () => {
  for (const status of [401, 404, 500]) {
    const fetch = makeFetch(status, 'error');
    const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
    assert.doesNotMatch(notice, /JIRA_API_TOKEN/);
    assert.doesNotMatch(notice, /Authorization/);
  }
  const fetch = async () => { throw new Error('ECONNREFUSED'); };
  const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.doesNotMatch(notice, /JIRA_API_TOKEN/);
  assert.doesNotMatch(notice, /Authorization/);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `node --test tests/jira-branch-link.test.js`
Expected: FAIL because `scripts/jira-branch-link.js` does not exist yet.

- [ ] **Step 3: Implement the module in `scripts/jira-branch-link.js`**

Signature:

```js
function ownerRepoFromRemote(remoteUrl) -> { owner: string, repo: string }
function hasKey(branch) -> boolean
function linkBranch(branch, options) -> Promise<string | null>  // returns notice or null
```

Implementation notes (one line each, the tests and signature leave the rest open):
- Parse `owner/repo` from the remote URL for both `git@github.com:OWNER/REPO.git` and `https://github.com/OWNER/REPO.git` forms, with or without a trailing `.git`. If neither regex matches, throw or return null.
- Derive the key with `/SLK-([0-9]+)/` against the branch name.
- Skip `dev`, `main`, `dependabot/*` and any branch without a key. The skipped names are the final list from SLK-27; for this plan use `dev`, `main`, `dependabot/*` until SLK-27 settles them.
- POST to `JIRA_BASE_URL/rest/api/3/issue/<KEY>/remotelink` with `Authorization: Basic <base64(email:token)>` and `Content-Type: application/json`.
- Body: `{ globalId: 'github-branch:<owner>/<repo>:<branch>', object: { url: 'https://github.com/<owner>/<repo>/tree/<branch>', title: 'Branch: <branch>' } }`.
- If the branch is skipped (dev, main, dependabot/*, or no key), return null without calling fetch.
- If any of `JIRA_BASE_URL`, `JIRA_EMAIL`, or `JIRA_API_TOKEN` is missing, return a notice.
- Timeout 5 seconds using AbortController. On timeout, network error, or any 401/404/5xx, return a short generic notice (e.g. `notice: Jira link failed (401)`). Do not include the response body.
- Never print `JIRA_API_TOKEN`, the `Authorization` header value, or any URL that contains credentials.
- Add a CLI entry point: `if (require.main === module) { ... }` that reads `process.argv[2]`, calls `git remote get-url origin`, passes the result as `options.remoteUrl` to `linkBranch`, prints the notice to stderr if non-null, and exits 0.

For testing, `linkBranch` accepts an optional `options.fetch` that replaces the default fetch. No test-only helper is exposed on the module.

- [ ] **Step 4: Run test to verify it passes**

Run: `node --test tests/jira-branch-link.test.js`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add scripts/jira-branch-link.js tests/jira-branch-link.test.js
git commit -m "add Jira branch-link Node script (SLK-36)"
```

---

### Task 3: Add the pre-push hook behavior

**Files:**
- Modify: `.husky/pre-push`

**Interfaces:**
- Consumes: `scripts/jira-branch-link.js` from Task 2 (`linkBranch(branch, options)`).
- Produces: pre-push hook that calls the script for matching branches and always exits 0.

- [ ] **Step 1: Update `.husky/pre-push`**

Keep the existing branch-name validation. Update the skip case to include `dependabot/*`:

```sh
case "$branch" in
  main|master|dev|staging|dependabot/*|'') exit 0 ;;
esac
```

Append this block before the hook exits:

```sh
# Link the branch to its Jira ticket, if the branch has one.
node "$(git rev-parse --show-toplevel)/scripts/jira-branch-link.js" "$branch" || true
```

Notes:
- `node` is on PATH after `npm install` (Husky's `prepare` script installs it in `node_modules/.bin`, and Husky adds that to PATH when running hooks).
- `|| true` is belt-and-suspenders on top of the script's own exit-0 behavior.
- The hook still exits 0 for skipped branches because the existing `case` returns early for them.
- Do not add a `pre-commit install` call here. SLK-6's Gitleaks hook keeps working from `.husky/pre-commit`.

- [ ] **Step 2: Run the hook-level integration check**

In a temporary git checkout with `core.hooksPath` pointing at `.husky/`, run the hook for a SLK branch and for a skipped branch, with the three Jira env vars set to dummy values. Confirm:
- for the SLK branch, the hook runs the script (the script prints a notice because Jira is fake, but does not error),
- for `dev`, `main`, `dependabot/*`, and a no-key branch, the hook makes no Jira call and exits 0,
- no token appears in the output.

Expected: PASS.

- [ ] **Step 3: Commit**

```bash
git add .husky/pre-push
git commit -m "add pre-push Jira branch link hook (SLK-36)"
```

---

### Task 4: Add `.env.example` personal-note and developer docs

**Files:**
- Modify: `.env.example`
- Create: `docs/jira-branch-link.md`

**Interfaces:**
- Consumes: the variable names from Task 2 (`JIRA_BASE_URL`, `JIRA_EMAIL`, `JIRA_API_TOKEN`).
- Produces: a personal-variables note in `.env.example`; a short doc on how each developer creates their own Atlassian API token and sets the three variables locally.

- [ ] **Step 1: Update `.env.example`**

The file already has `JIRA_BASE_URL=`, `JIRA_EMAIL=`, and `JIRA_API_TOKEN=`. Add a short comment above them marking them as personal. Keep the existing entries including `JIRA_ORG_ID` and `JIRA_ADMIN_API_KEY` as-is.

Add above the existing Jira lines:

```env
# Personal Jira credentials (developer-specific).
# Create your own Atlassian API token at https://id.atlassian.com/manage-profile/security/api-tokens
# Do not commit real values. These are NOT added to the shared Infisical environments.
```

- [ ] **Step 2: Add developer docs**

Create `docs/jira-branch-link.md` covering:
- Why the hook exists (jump from a Jira ticket to the pushed branch).
- The three personal variables and that they are not in shared Infisical.
- How to create an Atlassian API token (link to `https://id.atlassian.com/manage-profile/security/api-tokens`).
- How to set them locally (`export` in shell, or in a local `.env` that is gitignored).
- That the hook is skipped in CI via `HUSKY=0`.

Keep it short. One screen.

- [ ] **Step 3: Run the read-back check**

Run:

```sh
grep -q 'JIRA_BASE_URL=' .env.example && \
grep -q 'JIRA_EMAIL=' .env.example && \
grep -q 'JIRA_API_TOKEN=' .env.example && \
grep -q 'personal' .env.example && \
grep -q 'id.atlassian.com' docs/jira-branch-link.md
```

Expected: PASS.

- [ ] **Step 4: Commit**

```bash
git add .env.example docs/jira-branch-link.md
git commit -m "add Jira branch-link env note and developer docs (SLK-36)"
```

---

### Task 5: Add CI smoke test and verify Gitleaks still works

**Files:**
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: `scripts/jira-branch-link.js` and `tests/jira-branch-link.test.js` from Task 2.
- Produces: CI that runs the script unit tests with dummy env vars; confirmation that Gitleaks pre-commit still works.

- [ ] **Step 1: Add a smoke test step to `node-hooks` in `.github/workflows/ci.yml`**

Add this step after the existing commitlint step:

```yaml
- name: Smoke-test Jira branch-link script
  run: node --test tests/jira-branch-link.test.js
  env:
    JIRA_BASE_URL: https://jira.example.com
    JIRA_EMAIL: test@example.com
    JIRA_API_TOKEN: test-token
```

Keep the existing `npm ci` and commitlint steps.

- [ ] **Step 2: Run the test locally**

Run: `node --test tests/jira-branch-link.test.js` with the three env vars set to dummy values.
Expected: PASS.

- [ ] **Step 3: Confirm Gitleaks pre-commit still blocks a fake secret**

In a temporary clone or the current repo:

```sh
echo 'aws_secret_access_key = wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY' > /tmp/fake-secret.txt
cp /tmp/fake-secret.txt ./fake-secret.txt
git add fake-secret.txt
git commit -m "test: plant fake credential (SLK-36)" 2>&1 | tail -5
```

Expected: commit blocked by Gitleaks. Remove the test file afterward (`git reset HEAD fake-secret.txt && rm fake-secret.txt`).

- [ ] **Step 4: Commit**

```bash
git add .github/workflows/ci.yml
git commit -m "add Jira branch-link smoke test to node-hooks (SLK-36)"
```
