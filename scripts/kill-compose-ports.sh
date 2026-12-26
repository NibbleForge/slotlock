#!/bin/sh
# Free the host ports declared in docker-compose.yml before `docker compose up`.
# Works on Windows (via PowerShell interop), macOS, Fedora and Ubuntu.
# Best-effort: a port that is already free, or a missing tool, is not an error.

set -u

compose_file=""
for f in compose.yaml compose.yml docker-compose.yaml docker-compose.yml; do
  [ -f "$f" ] && compose_file="$f" && break
done

# Extract host ports from compose port mappings (IP:HOST:CONTAINER or HOST:CONTAINER).
host_ports() {
  [ -n "$compose_file" ] && [ -f "$compose_file" ] || return 0
  {
    grep -oE '"(([0-9]{1,3}\.){3}[0-9]{1,3}:)?[0-9]+:[0-9]+(/[A-Za-z]+)?"' "$compose_file" 2>/dev/null
    grep -E -- '^[[:space:]]*-[[:space:]]+(([0-9]{1,3}\.){3}[0-9]{1,3}:)?[0-9]+:[0-9]+(/[A-Za-z]+)?[[:space:]]*$' "$compose_file" 2>/dev/null | grep -oE '(([0-9]{1,3}\.){3}[0-9]{1,3}:)?[0-9]+:[0-9]+(/[A-Za-z]+)?'
  } | tr -d '"' | while IFS= read -r token; do
    token="${token%%/*}"
    case "$token" in
      *:*:*) printf '%s\n' "$token" | cut -d: -f2 ;;
      *:*)   printf '%s\n' "$token" | cut -d: -f1 ;;
    esac
  done | sort -u
}

# Default to the ports used by this project if parsing fails.
ports="$(host_ports)"
if [ -z "$ports" ]; then
  ports="27018
6379
1025
8025
8000"
fi

kill_one() {
  port="$1"

  # Windows (PowerShell interop, also covers WSL -> Windows host).
  if command -v powershell.exe >/dev/null 2>&1; then
    powershell.exe -NoProfile -NonInteractive -Command \
      "\$ErrorActionPreference='SilentlyContinue'; Get-NetTCPConnection -State Listen -LocalPort $port | Select-Object -ExpandProperty OwningProcess -Unique | ForEach-Object { Stop-Process -Id \$_ -Force }" >/dev/null 2>&1 || true
    # Fallback for older Windows / PowerShell without Get-NetTCPConnection.
    if command -v netstat >/dev/null 2>&1 && command -v taskkill >/dev/null 2>&1; then
      for pid in $(netstat -ano 2>/dev/null | awk -v p=":$port" '$0 ~ p {print $NF}' | sort -u); do
        case "$pid" in
          ''|*[!0-9]*) continue ;;
        esac
        taskkill /PID "$pid" /F >/dev/null 2>&1 || true
      done
    fi
  fi

  # macOS / Linux: fuser.
  if command -v fuser >/dev/null 2>&1; then
    fuser -k "${port}/tcp" >/dev/null 2>&1 || true
  fi

  # macOS / Linux: lsof (common spelling variants).
  if command -v lsof >/dev/null 2>&1; then
    for args in "-ti:$port" "-ti :$port"; do
      pids="$(lsof $args 2>/dev/null)" || pids=""
      if [ -n "$pids" ]; then
        printf '%s\n' "$pids" | xargs kill -9 2>/dev/null || true
      fi
    done
  fi

  # Linux: ss to discover PIDs.
  if command -v ss >/dev/null 2>&1; then
    pids="$(ss -H -lptn "sport = :$port" 2>/dev/null | sed -n 's/.*pid=\([0-9][0-9]*\).*/\1/p' | sort -u)"
    if [ -n "$pids" ]; then
      printf '%s\n' "$pids" | xargs kill -9 2>/dev/null || true
    fi
  fi

  printf 'port %s: freed (or was already free)\n' "$port"
}

for port in $ports; do
  case "$port" in
    ''|*[!0-9]*) continue ;;
  esac
  kill_one "$port"
done

exit 0
EOF
chmod +x scripts/kill-ports.sh