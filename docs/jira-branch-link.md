# Jira Branch Link (Husky pre-push)

The pre-push hook links the current branch to its SLK ticket in Jira.

## Why

Jump from a Jira ticket to the pushed branch.

## Variables (personal)

- `JIRA_BASE_URL` — your Jira base URL.
- `JIRA_EMAIL` — your Atlassian account email.
- `JIRA_API_TOKEN` — your own Atlassian API token.

These are personal. They are not in the shared Infisical environments. Create a token at https://id.atlassian.com/manage-profile/security/api-tokens.

Set them locally via `export` in your shell or in a gitignored local `.env`.

## CI

The hook is skipped in CI via `HUSKY=0`.
