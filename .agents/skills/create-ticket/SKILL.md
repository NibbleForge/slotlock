---
name: create-ticket
description: "Use when the user asks to file a Jira ticket, or when another skill (e.g. find-issues) hands off findings to turn into tickets. Creates one or more tickets in Jira from a finding or a list of findings."
compatibility: "Requires the atlassian MCP server or Jira REST credentials (JIRA_BASE_URL, JIRA_EMAIL, JIRA_API_TOKEN)."
---

# Create Ticket (Jira)

Create Jira tickets from a finding or a list of findings. Default project: `SLK`. Default issue type: `Task`. Default priority: `Medium`.

## Input

One finding or a list. Each finding:
- `title` (required): short summary.
- `description` (required): what and why.
- `type` (optional): `Task` | `Bug` | `Story`. Default `Task`.
- `priority` (optional): `Highest` | `High` | `Medium` | `Low` | `Lowest`. Default `Medium`.
- `labels` (optional): list of label strings.
- `components` (optional): list of component names.
- `assignee` (optional): Atlassian account id or email.
- `project` (optional): Jira project key. Defaults to `SLK`; override only when the user names a different project.
- A provided project key is used as-is. Ask the user only when they name a project that is not a real Jira project key.

If the user gives free text instead of structured findings, turn it into one finding: title = first line, description = the rest. If there is no "rest" (single line), ask the user for the description instead of leaving it empty. If the input is empty or has no findings, report "None" and stop.

## Process

1. Normalize input into a list of findings.
2. For each finding, create one Jira issue. Try the MCP path first; once it is unavailable or a tool call fails, use REST for that and all remaining findings.
3. Report each created ticket as `KEY — URL`. On failure, report the error and continue with the next finding. If REST credentials are missing, stop the REST path for all remaining findings and report per-ticket errors.

### Path A: Jira tool via the `atlassian` MCP server (preferred)

Use the `atlassian` server in `.mcp.json`. Discover the create-issue tool (search: "create Jira issue"), then call it with:
- Use the discovered tool's actual parameter names; the list below is a hint. Resolve an email assignee to an accountId (via `/rest/api/3/user/search?query=<email>`) before calling, or pass the accountId directly.
- `projectKey`: default `SLK` (override if user names one).
- `summary`: finding title.
- `description`: finding description (plain text is fine; the tool converts).
- `issueType`: finding type (default `Task`).
- `priority`: finding priority (default `Medium`).
- `labels`: finding labels (if any).
- `components`: finding components (if any).
- `assignee`: finding assignee (if any).

Capture the returned issue key (and URL if present); if no URL is returned, build `${JIRA_BASE_URL}/browse/${key}`.

### Path B: REST API fallback

Use when the MCP server is not connected or the tool call fails.

Load credentials first (never print them):
- Jira credentials are personal and are not in the shared Infisical environments (see `docs/jira-branch-link.md`). Read from `.env` (`JIRA_BASE_URL`, `JIRA_EMAIL`, `JIRA_API_TOKEN`) by default.
- If the user has stored them in Infisical, prefer: `infisical secrets get JIRA_BASE_URL JIRA_EMAIL JIRA_API_TOKEN` (space-separated; add `--plain --silent --env=dev` to capture values).
- If any is missing, stop that path with a clear message and tell the user to set them (see `docs/jira-branch-link.md`).

Then `POST ${JIRA_BASE_URL}/rest/api/3/issue` with `Authorization: Basic base64(email:token)` and `Content-Type: application/json`. Body:

```json
{
  "fields": {
    "project": { "key": "<projectKey>" },
    "summary": "<title>",
    "description": { "type": "doc", "version": 1, "content": [{ "type": "paragraph", "content": [{ "type": "text", "text": "<description>" }] }] },
    "issuetype": { "name": "<type>" },
    "priority": { "name": "<priority>" },
    "labels": ["..."],
    "components": [{ "name": "..." }]
  }
}
```

Drop `labels`, `components`, `priority`, and `assignee` keys when not provided. For assignee use `"assignee": { "id": "<accountId>" }` (resolve email to account id via `/rest/api/3/user/search?query=<email>` if needed).

The JSON body above is a template; omit any field that is not provided.

Capture `key` from the response; build URL `${JIRA_BASE_URL}/browse/${key}`.

## Guardrails

- Never print or expose `JIRA_API_TOKEN`, the `Authorization` header, or any credential value.
- Never invent a project key. Default to `SLK` (this repo's Jira project); ask the user if a different project is needed.
- Create one ticket per finding. Do not merge findings into one ticket unless the user asks.
- Do not set blocking or parent links unless the user asks; keep tickets independent.
- If a finding lacks a title or description, ask for it instead of guessing.
- Report failures per ticket and continue; do not stop the whole batch on one failure.

## Notes for callers (e.g. find-issues)

Pass findings as the shape above. The skill returns a list of `{ key, url }` (or `{ error }` per failed finding). Keep findings small and one-concern each.