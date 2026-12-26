#!/bin/sh
# Pre-up checks for a fresh clone. Pass = ok, warn = fix soon, fail = stop.
# No secret values are printed. Run from the repository root against local Docker.
fail=0
ok()   { echo "ok:   $1"; }
warn() { echo "warn: $1"; }
bad()  { echo "fail: $1"; fail=1; }

if command -v git >/dev/null 2>&1; then
  ok "git $(git --version | awk '{print $NF}')"
else
  bad "git not found (see SETUP.md)"
fi

docker_ready=0
if command -v docker >/dev/null 2>&1; then
  if docker_version=$(docker --version 2>/dev/null); then
    ok "docker $(printf '%s\n' "$docker_version" | awk '{print $3}' | tr -d ,)"
  else
    bad "Docker CLI found but failed to execute"
  fi
  if docker compose version >/dev/null 2>&1; then
    ok "docker compose plugin"
  else
    bad "docker compose plugin unavailable; check Docker Desktop or see SETUP.md"
  fi
  if docker info >/dev/null 2>&1; then
    ok "Docker daemon reachable"
    docker_ready=1
  else
    bad "Docker daemon unavailable; start Docker and check your Docker context/permissions"
  fi
else
  bad "docker not found (see SETUP.md)"
fi

if command -v infisical >/dev/null 2>&1; then
  ok "infisical CLI (Option A only)"
else
  warn "infisical CLI not found; use Option B (.env fallback) or see SETUP.md"
fi

if command -v pre-commit >/dev/null 2>&1; then
  ok "pre-commit"
else
  warn "pre-commit not found; run 'pre-commit install' once after clone (see README)"
fi

if command -v node >/dev/null 2>&1; then
  ok "node $(node --version)"
else
  warn "node not found; Husky hooks will not install"
fi

if command -v npm >/dev/null 2>&1; then
  ok "npm $(npm --version)"
else
  warn "npm not found; Husky hooks will not install"
fi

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

compose_file=""
for f in compose.yaml compose.yml docker-compose.yaml docker-compose.yml; do
  [ -f "$f" ] && compose_file="$f" && break
done
if [ -n "$compose_file" ]; then
  ok "Compose file present: $compose_file"
else
  warn "no Compose file yet (Sprint 0 / Phase 2); 'docker compose up' is deferred, not a preflight failure"
fi

# Inspect listening TCP ports without requiring Bash or connecting to services.
# ss is standard on Linux/WSL; lsof is the macOS fallback.
listening_ports() {
  if command -v ss >/dev/null 2>&1 && listeners=$(ss -H -ltn 2>/dev/null); then
    printf '%s\n' "$listeners" | awk '{sub(/^.*:/, "", $4); if ($4 ~ /^[0-9]+$/) print $4}'
  elif command -v lsof >/dev/null 2>&1; then
    listeners=$(lsof -nP -iTCP -sTCP:LISTEN -F n 2>/dev/null)
    status=$?
    # lsof exits 1 when no matching files are found.
    [ "$status" -le 1 ] || return 1
    printf '%s\n' "$listeners" | awk '/^n/ {sub(/^.*:/, ""); if ($0 ~ /^[0-9]+$/) print}'
  else
    return 1
  fi

  # Docker Desktop publishes ports on Windows as well as WSL. Check both
  # hosts when Windows interop is available.
  if command -v powershell.exe >/dev/null 2>&1; then
    # shellcheck disable=SC2016 # PowerShell expands its own variables.
    windows_ports=$(powershell.exe -NoProfile -NonInteractive -Command \
      '$ErrorActionPreference = "Stop"; Get-NetTCPConnection -State Listen | Select-Object -ExpandProperty LocalPort' 2>/dev/null) || return 1
    printf '%s\n' "$windows_ports" | tr -d '\r'
  fi
}

if [ "$docker_ready" -eq 1 ]; then
  # Use Docker metadata rather than Compose commands: the Compose file may
  # not exist yet, or the required environment may not have been injected.
  # Only published TCP host ports count, not container-only exposed ports.
  project_dir=$(pwd -P)
  if published=$(docker ps --format '{{.Label "com.docker.compose.project.working_dir"}}|{{.Ports}}' 2>/dev/null) &&
     ports=$(listening_ports); then
    for port in 27017 6379 1025 8025; do
      owners=$(printf '%s\n' "$published" | awk -F '|' -v port="$port" -v dir="$project_dir" '
        $2 ~ (":" port "->[^,]+/tcp") {
          if ($1 == dir) print "own"
          else print "other"
        }
      ')
      if printf '%s\n' "$owners" | grep -qx other; then
        bad "TCP port $port is published by another Docker container"
      elif printf '%s\n' "$owners" | grep -qx own; then
        ok "TCP port $port is published by this checkout"
      elif printf '%s\n' "$ports" | grep -qx "$port"; then
        bad "TCP port $port is already in use; stop the conflicting process or change the host port mapping"
      else
        ok "TCP port $port is available"
      fi
    done
  else
    bad "could not inspect TCP ports; check Docker access and install ss (Linux/WSL) or lsof (macOS)"
  fi
fi

if [ "$fail" -eq 0 ]; then
  echo "preflight: PASS (warnings are expected before Phase 2)"
else
  echo "preflight: FAIL"
fi
exit "$fail"
