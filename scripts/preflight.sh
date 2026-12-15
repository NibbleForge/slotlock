#!/bin/sh
# Pre-up checks for a fresh clone. Pass = ok, warn = fix soon, fail = stop.
# No secret values are printed. Container checks wait for the Phase 2 Compose file.
fail=0
ok()   { echo "ok:   $1"; }
warn() { echo "warn: $1"; }
bad()  { echo "fail: $1"; fail=1; }

command -v git >/dev/null 2>&1 && ok "git $(git --version | awk '{print $NF}')" || bad "git not found (see SETUP.md)"
command -v docker >/dev/null 2>&1 && ok "docker $(docker --version | awk '{print $NF}' | tr -d ,)" || bad "docker not found (see SETUP.md)"
docker compose version >/dev/null 2>&1 && ok "docker compose plugin" || bad "docker compose plugin missing (see SETUP.md)"
command -v infisical >/dev/null 2>&1 && ok "infisical CLI (Option A only)" || warn "infisical CLI not found; use Option B (.env fallback) or see SETUP.md"
command -v pre-commit >/dev/null 2>&1 && ok "pre-commit" || warn "pre-commit not found; run 'pre-commit install' once after clone (see README)"

if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  if git ls-files | grep -qx '.env' || git ls-files | grep -qx '.infisical.json'; then
    bad ".env or .infisical.json is tracked by git; remove it from the index"
  else
    ok "no secret file is tracked by git"
  fi
  case "$(git status --porcelain -- .env .infisical.json 2>/dev/null)" in
    *".env"*|*".infisical"*) bad "git status shows a secret file" ;;
    *) ok "git status shows no secret file (.env, .infisical.json)" ;;
  esac
else
  warn "not inside a git work tree; skip git secret checks"
fi

if [ -f .env ]; then
  if git check-ignore -q .env 2>/dev/null; then ok ".env exists and git ignores it (Option B)"; else warn ".env exists but git ignore was not confirmed (not a git repo?)"; fi
else
  warn "no .env file; Option A (Infisical) needs none, Option B copies .env.example"
fi

if ls compose.yaml compose.yml docker-compose.yaml docker-compose.yml >/dev/null 2>&1; then
  # shellcheck disable=SC2012
  ok "Compose file present: $(ls compose.yaml compose.yml docker-compose.yaml docker-compose.yml 2>/dev/null | head -1)"
else
  warn "no Compose file yet (Sprint 0 / Phase 2); 'docker compose up' is deferred, not a preflight failure"
fi

[ "$fail" -eq 0 ] && echo "preflight: PASS (warnings are expected before Phase 2)" || echo "preflight: FAIL"
exit "$fail"
