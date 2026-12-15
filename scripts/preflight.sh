#!/usr/bin/env bash
set -u
fail=0
err() { echo "FAIL: $1"; fail=1; }

command -v git >/dev/null || err "git missing. Install Git."
command -v docker >/dev/null || err "docker missing. Install Docker."
docker compose version >/dev/null 2>&1 || err "Compose v2 missing. Install the Compose plugin."
docker info >/dev/null 2>&1 || err "Docker daemon unreachable. Start Docker."
command -v infisical >/dev/null || echo "WARN: infisical missing. Fine only with the .env fallback."

for p in 27017 6379 8025; do
  if (exec 3<>"/dev/tcp/127.0.0.1/$p") 2>/dev/null; then
    err "port $p in use. Stop that service or remap the port."
  fi
done

[ "$fail" -eq 0 ] && echo "All checks passed."
exit "$fail"
