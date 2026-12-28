#!/bin/sh
# Run docker compose with Infisical secrets first, then .env fallback.
# Usage: ./scripts/compose.sh <docker compose args>
# Example: ./scripts/compose.sh up -d --wait
# Set FORCE_RECREATE=1 (or INFISICAL_FORCE_RECREATE=1) to add --force-recreate.
set -eu

if [ "${1:-}" = "" ]; then
  echo "Usage: $0 <docker compose args>" >&2
  echo "Example: $0 up -d --wait" >&2
  exit 2
fi

source_mode="${SECRETS_SOURCE:-auto}"
infisical_env="${INFISICAL_ENV:-dev}"
compose_command="$1"

force_recreate_raw="${FORCE_RECREATE:-${INFISICAL_FORCE_RECREATE:-auto}}"
case "$force_recreate_raw" in
  1|true|TRUE|True|yes|YES) force_recreate=1 ;;
  0|false|FALSE|False|no|NO) force_recreate=0 ;;
  auto|AUTO|"") force_recreate=auto ;;
  *)
    echo "Unknown FORCE_RECREATE: $force_recreate_raw (use 1/true, 0/false, or auto)" >&2
    exit 2
    ;;
esac

try_infisical() {
  command -v infisical >/dev/null 2>&1 || return 1
  [ -f .infisical.json ] || return 1
  infisical run --silent --env="$infisical_env" -- docker --version >/dev/null 2>&1
}

if [ "$source_mode" = "infisical" ]; then
  if ! command -v infisical >/dev/null 2>&1; then
    echo "infisical CLI not found; install it or set SECRETS_SOURCE=env" >&2
    exit 1
  fi
  if [ "$force_recreate" = "auto" ]; then
    force_recreate=1
  fi
  if [ "$force_recreate" = "1" ] && [ "$compose_command" = "up" ]; then
    set -- "$@" --force-recreate
  fi
  exec infisical run --silent --env="$infisical_env" -- docker compose "$@"
fi

if [ "$source_mode" = "env" ]; then
  if [ "$force_recreate" = "auto" ]; then
    force_recreate=0
  fi
  if [ "$force_recreate" = "1" ] && [ "$compose_command" = "up" ]; then
    set -- "$@" --force-recreate
  fi
  exec docker compose "$@"
fi

if [ "$source_mode" != "auto" ]; then
  echo "Unknown SECRETS_SOURCE: $source_mode (use auto, infisical, or env)" >&2
  exit 2
fi

if try_infisical; then
  if [ "$force_recreate" = "auto" ]; then
    force_recreate=1
  fi
  if [ "$force_recreate" = "1" ] && [ "$compose_command" = "up" ]; then
    set -- "$@" --force-recreate
  fi
  exec infisical run --silent --env="$infisical_env" -- docker compose "$@"
fi

if [ -f .env ]; then
  if [ "$force_recreate" = "auto" ]; then
    force_recreate=0
  fi
  if [ "$force_recreate" = "1" ] && [ "$compose_command" = "up" ]; then
    set -- "$@" --force-recreate
  fi
  exec docker compose "$@"
fi

if command -v infisical >/dev/null 2>&1 && [ -f .infisical.json ]; then
  echo "Infisical is configured but secrets could not be loaded, and no .env file was found." >&2
  echo "Run: infisical login, or create .env from .env.example." >&2
else
  echo "No Infisical session and no .env file found." >&2
  echo "Use Infisical: infisical login && infisical init, then run this command again." >&2
  echo "Or use .env fallback: copy .env.example to .env and fill local-safe values." >&2
fi
exit 1
