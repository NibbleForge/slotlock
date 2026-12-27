# CI

This project uses separate GitHub Actions workflows for each check. Each workflow runs independently and appears as its own box in the Actions UI.

## Workflows

| Workflow file | Display name | Purpose |
|---|---|---|
| `quality.yml` | Quality | Shell syntax check, ShellCheck, preflight tests |
| `security.yml` | Security | Gitleaks secret scan |
| `compliance-spec.yml` | Compliance & Spec | Config contract test, Compose validation, commit format, Jira smoke test |
| `verification.yml` | Verification | Pest against MongoDB replica set rs0 and Redis, plus PHPStan |

## Job graph

```mermaid
flowchart LR
    Q[Quality]
    S[Security]
    C[Compliance & Spec]
    V[Verification]
```

Each workflow is independent. There is no aggregator job; require each workflow individually in branch protection.

## How to add a workflow

1. Create a new file in `.github/workflows/`.
2. Use the same triggers and concurrency pattern as the existing workflows.
3. Update the workflow table in this document.
4. Add the new workflow to branch protection as a required check.
