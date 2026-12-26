#!/bin/sh
set -eu
repo=$(CDPATH='' cd -- "$(dirname "$0")/.." && pwd -P)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT HUP INT TERM
awk '/^```yaml$/ {capture=1; next} /^```$/ && capture {exit} capture' \
  "$repo/docs/configuration.md" > "$tmp/compose.yaml"
cd "$tmp"

export DB_CONNECTION=mongodb
export MONGODB_URI='mongodb://mongo:27017/slotlock?replicaSet=rs0'
export MONGODB_DATABASE=slotlock REDIS_HOST=redis CACHE_STORE=redis
export QUEUE_CONNECTION=redis SESSION_DRIVER=redis

validate() {
  docker compose --env-file /dev/null -f compose.yaml config --quiet
}

validate > "$tmp/output" 2>&1
test ! -s "$tmp/output"
echo 'PASS: complete Compose contract (quiet)'

for name in DB_CONNECTION MONGODB_URI MONGODB_DATABASE REDIS_HOST CACHE_STORE QUEUE_CONNECTION SESSION_DRIVER; do
  for mode in missing empty; do
    if (
      if [ "$mode" = missing ]; then unset "$name"; else export "$name="; fi
      validate
    ) > "$tmp/output" 2>&1; then
      echo "FAIL: $name ($mode) accepted" >&2
      exit 1
    fi
    grep -Fq "$name is required" "$tmp/output"
    printf 'PASS: %s (%s) rejected\n' "$name" "$mode"
  done
done
