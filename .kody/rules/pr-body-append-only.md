---
title: "Do not overwrite the PR body; append to the end"
scope: "pull-request"
severity_min: "high"
enabled: true
---

## Instructions
When Kody (or any bot or agent) needs to add information to a pull request body, it must not overwrite, replace, or edit the existing PR body content. Instead, it must append the new information to the end of the existing PR body, preserving all original content.

- Never replace the full PR body with new text.
- Never rewrite or reformat the existing PR description.
- If additional details are needed, add them after the existing content.
- Keep the original PR description intact at all times.

## Examples

### Bad example
Replacing the entire PR description with a new summary, discarding the original author's content.

### Good example
Keeping the original PR description and adding new notes or context below it, separated clearly.
