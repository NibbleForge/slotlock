---
name: auto-commit
description: Commits the current working-tree changes with a concise message when a task is finished. Use when the user says "commit", "done", "wrap up", or "save progress", or at the end of a completed task unless the user said not to commit.
---

# Auto-commit

Version: 1.1, updated 2026-12-18.

## Guardrails

- Never commit secrets, `.env`, `.env.*`, or `.infisical.json`. Never force-push. Never push or merge.
- Stop on `dev`, `main`, or `master`, or in detached HEAD (empty branch name), unless the user confirms committing there.
- If the working tree is clean, report "Nothing to commit" and stop. Do not create an empty commit.
- Stage all changes with `git add -A`, then unstage secret files. Never stage secret files.
- If a secret scan matches, stop and ask the user.
- Husky runs Gitleaks and commitlint on the resulting commit. If a hook fails, the commit does not happen; fix the problem and run the commit step again.

## Steps

### 1. Check state

```bash
git status --short
branch=$(git branch --show-current)
echo "branch: $branch"
case "$branch" in dev|main|master) echo "protected branch; confirm before commit"; exit 1;; esac
```

If `git status --short` prints nothing, stop with "Nothing to commit."
If `git branch --show-current` prints nothing, stop: detached HEAD.

### 2. Stage changes

Stage all changes, then unstage secret files:

```bash
git add -A
git reset -q HEAD -- .env .env.* .infisical.json 2>/dev/null || git rm --cached -q --ignore-unmatch .env .env.* .infisical.json 2>/dev/null || true
```

Verify no secret file is staged:

```bash
if git diff --cached --name-only | grep -Eq '^\.env(\.|$)|\.infisical\.json$'; then
  echo "secret file staged; stop"; exit 1
fi
```

### 3. Secret scan

Scan the staged diff using the same pattern as the create-pr skill. Stop on any match and ask the user.

```bash
set -o pipefail
git diff --cached | grep '^+' | grep -v '^+++' | grep -Ein 'api[_-]?key|password|passwd|token|BEGIN [A-Z ]*PRIVATE KEY|ghp_|github_pat_|sk-[A-Za-z0-9]{10,}' && { echo "SCAN MATCH: stop, show the match, ask the user"; exit 1; } || echo "scan clean (staged)"
```

### 4. Build the message

```bash
git diff --cached --stat
git log -5 --pretty=%s
```

Use a one-line message: `chore: auto-commit (<N> files)`, where `<N>` is the staged file count. If the branch name contains a ticket key (`<PROJECT>-<number>`), prefix the message with that key followed by a colon and a space, e.g. `SLK-123: chore: auto-commit (3 files)`. If the diff is small and focused, replace the generic message with a short summary inferred from the stat.

### 5. Commit

If nothing is staged, stop with "Nothing to commit."

```bash
git diff --cached --quiet && { echo "Nothing to commit"; exit 0; }
git commit -m "<message>"
git rev-parse --short HEAD
```

### 6. Report

Print the commit hash, staged file count, and `git status --short`.
```