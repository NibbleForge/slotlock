# Husky npm Git Hook Tool Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add Husky (npm) git hooks for commits, complementing the custom `auto-commit` skill, while keeping the existing Gitleaks pre-commit scan.

**Architecture:** Introduce a minimal `package.json` with Husky devDependency and a `prepare` script; add `.husky/pre-commit` running Gitleaks and `.husky/commit-msg` validating conventional-commit format (so `auto-commit`'s messages pass). `.pre-commit-config.yaml` stays as the scan source Husky calls. Document setup in ONBOARDING.

**Tech Stack:** Node 22, npm, Husky, commitlint (conventional commits), Gitleaks, git.

**Spec:** User request "Add husky npm git hook tool for commits to comtemplate with custom auto-commit skill". ("comtemplate" read as "commit template"; plan adds both a `.gitmessage` template and commitlint enforcement.)

## Global Constraints

- Do not remove the existing `.pre-commit-config.yaml` / Gitleaks scan; Husky must run the same scan via `pre-commit run gitleaks`.
- `node_modules/` must be gitignored; only `package.json` and `package-lock.json` committed.
- Hook scripts must be executable and work on Linux/macOS; Windows uses Husky's sh shim.
- `auto-commit` skill keeps its own secret scan; Husky is defense in depth, not a replacement.
- Both skill copies (`.agents` and `.claude`) stay byte-identical if touched.
- `HUSKY=0` or `--no-verify` skips hooks for one commit (documented rollback).

## Review Focus

- Hooks must not block the `auto-commit` flow's own `chore: auto-commit (N files)` messages.
- Gitleaks must still run on every commit after Husky is installed.
- A fresh clone must get hooks via `npm install` (prepare script).
- Hook failure must not leave a half-committed state.
- `node_modules` must never be committed.

---

### Task 1: Add `package.json` with Husky

**Files:**
- Create: `package.json`
- Modify: `.gitignore` (add `node_modules/`)

**Interfaces:**
- Produces: npm manifest with `prepare` script installing Husky.

- [ ] **Step 1: Create `package.json`**

```json
{
  "name": "slotlock-hooks",
  "private": true,
  "version": "1.0.0",
  "scripts": {
    "prepare": "husky"
  },
  "devDependencies": {
    "@commitlint/cli": "^19.0.0",
    "@commitlint/config-conventional": "^19.0.0",
    "husky": "^9.0.0"
  }
}
```

- [ ] **Step 2: Add `node_modules/` to `.gitignore`**

Append `node_modules/` (and `package-lock.json` stays tracked).

- [ ] **Step 2b: Add a Node/npm check to `scripts/preflight.sh`**

Add after the `pre-commit` check:
```sh
if command -v node >/dev/null 2>&1; then ok "node $(node --version)"; else warn "node not found; Husky hooks will not install"; fi
if command -v npm >/dev/null 2>&1; then ok "npm $(npm --version)"; else warn "npm not found; Husky hooks will not install"; fi
```
Warn (not fail) if `node` or `npm` is missing.

- [ ] **Step 3: Install dependencies**

Run: `npm install`
Expected: `node_modules/` and `package-lock.json` created; `.husky/_/` created by the `prepare` script (Husky internals, gitignored).

- [ ] **Step 4: Commit**

```bash
git add package.json package-lock.json .gitignore scripts/preflight.sh
git commit -m "chore: add husky npm git hook tooling"
```

### Task 2: Add Husky hooks

**Files:**
- Create: `.husky/pre-commit`
- Create: `.husky/commit-msg`
- Create: `commitlint.config.js`

**Interfaces:**
- Consumes: `pre-commit` (already required by preflight) running the existing Gitleaks config.
- Produces: hook scripts (plain shell lines, Husky v9 format).

- [ ] **Step 1: Init Husky (once)**

Run: `npx husky init`
Expected: `.husky/` directory with a sample `pre-commit` (runs `npm test`) and `.husky/.gitignore` containing `_` (generated; commit it). Husky v9 format: hooks are plain shell lines, no shebang or `_/husky.sh` source. Do not run this twice.

- [ ] **Step 2: Replace `.husky/pre-commit`**

Replace the generated sample with the Gitleaks scan:

```sh
pre-commit run gitleaks
```

- [ ] **Step 3: Write `commitlint.config.js`**

```js
module.exports = { extends: ['@commitlint/config-conventional'] };
```

- [ ] **Step 4: Write `.husky/commit-msg`**

```sh
npx --no -- commitlint --edit "$1"
```

- [ ] **Step 5: Make hooks executable (if not already)**

Run: `chmod +x .husky/pre-commit .husky/commit-msg`
(Husky v9 `init` sets these bits; run only if `ls -l` shows they are missing.)

- [ ] **Step 6: Commit**

```bash
git add .husky commitlint.config.js
git commit -m "chore: add gitleaks and commitlint husky hooks"
```

### Task 3: Add a commit message template

**Files:**
- Create: `.gitmessage`
- Modify: git config (local) `commit.template`

**Interfaces:**
- Produces: a template shown in the editor for `git commit` (without `-m`), complementing the commitlint hook.

- [ ] **Step 1: Create `.gitmessage`**

```
# <type>: <short summary> (max 72 chars)
#
# Types: feat, fix, docs, chore, refactor, test, ci, style
# Body (optional): explain why, not what.
#
# Reference: ticket key, e.g. SLK-123
```

- [ ] **Step 2: Set the template locally**

Run: `git config commit.template .gitmessage`

- [ ] **Step 3: Stage (commit with Task 4)**

Stage `.gitmessage`; it is committed together with the ONBOARDING and skill doc changes in Task 5.

```bash
git add .gitmessage
```

### Task 4: Verify hooks work with auto-commit flow

**Files:** none modified.

- [ ] **Step 1: Test pre-commit scan blocks a secret**

```bash
echo 'API_KEY=sk-abcdefghijklmnopqrstuvwxyz012345' > /tmp/secret-test.txt
cp /tmp/secret-test.txt secret-test.txt
git add secret-test.txt
if git commit -m "test: secret scan"; then echo "FAIL: commit succeeded"; else echo "PASS: commit blocked"; fi
git reset -q HEAD -- secret-test.txt
rm -f secret-test.txt /tmp/secret-test.txt
```

- [ ] **Step 2: Test commit-msg accepts auto-commit message**

Run: `echo "chore: auto-commit (1 files)" | npx commitlint --config commitlint.config.js`
Expected: no errors. (Conventional commits allow this subject; `subject-case` and `header-max-length` pass.)

- [ ] **Step 3: Test commit-msg rejects bad message**

Run: `echo "bad message" | npx commitlint`
Expected: error.

- [ ] **Step 4: Confirm fresh clone installs hooks**

Run (in a fresh clone, not the working tree):
```bash
git clone . /tmp/slotlock-clone && cd /tmp/slotlock-clone && npm install && ls .husky && rm -rf /tmp/slotlock-clone
```
Expected: `.husky/` present with `pre-commit` and `commit-msg` (tracked files) plus `.husky/_/` (generated).

### Task 5: Document in ONBOARDING and auto-commit skill

**Files:**
- Modify: `ONBOARDING.md`
- Modify: `.agents/skills/auto-commit/SKILL.md`
- Modify: `.claude/skills/auto-commit/SKILL.md`

- [ ] **Step 1: Add Husky setup note to ONBOARDING** (after pre-commit install line): `npm install` installs Husky hooks; run once per clone. Add the commit template command: `git config commit.template .gitmessage`. Add rollback note: skip hooks for one commit with `git commit --no-verify` or `HUSKY=0 git commit ...`. Add decision note: keep `.pre-commit-config.yaml` (Husky's pre-commit calls it); do not require `pre-commit install` once Husky is active.

- [ ] **Step 2: Add one line to auto-commit skill Guardrails:** "Husky runs Gitleaks and commitlint on the resulting commit. If a hook fails, the commit does not happen; fix the problem and run the commit step again."

- [ ] **Step 3: Mirror the skill copy byte-identically**

Run: `cp .agents/skills/auto-commit/SKILL.md .claude/skills/auto-commit/SKILL.md`

- [ ] **Step 4: Commit**

```bash
git add ONBOARDING.md .agents/skills/auto-commit/SKILL.md .claude/skills/auto-commit/SKILL.md .gitmessage
git commit -m "docs: document husky git hooks"
```

### Task 6: Add CI check for hooks

**Files:**
- Modify: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: `package.json`, `commitlint.config.js`.
- Produces: a CI step that installs Node deps and runs commitlint on a sample message.

- [ ] **Step 1: Add a `node-hooks` job**

```yaml
  node-hooks:
    name: Node hooks
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v7.0.1
      - uses: actions/setup-node@v4
        with:
          node-version: 22
      - run: npm ci
      - run: echo "chore: test (1 files)" | npx commitlint --config commitlint.config.js
```

- [ ] **Step 2: Commit**

```bash
git add .github/workflows/ci.yml
git commit -m "ci: check husky commit hooks"
```

### Task 7: Verify

- [ ] **Step 1: Byte-identical skill copies**

Run: `cmp .agents/skills/auto-commit/SKILL.md .claude/skills/auto-commit/SKILL.md`
Expected: no output.

- [ ] **Step 2: Hooks executable**

Run: `test -x .husky/pre-commit && test -x .husky/commit-msg && echo ok`

- [ ] **Step 3: Preflight still green**

Run: `./scripts/preflight.sh`

## Execution Handoff

Plan complete and saved to `docs/superpowers/plans/2026-12-19-husky-npm-git-hook-tool.md`. Please review the plan. Does it capture what you want? If you want me to implement it, say "implement" and I will run subagent-driven development or native execution.