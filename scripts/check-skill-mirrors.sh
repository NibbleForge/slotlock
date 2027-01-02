#!/usr/bin/env bash
set -euo pipefail
shopt -s nullglob
cd "$(git rev-parse --show-toplevel)"

required=(create-pr ponytail auto-commit create-ticket find-issues)

for name in "${required[@]}"; do
  link=".claude/skills/$name"
  if [ ! -e "$link" ] && [ ! -L "$link" ]; then
    echo "ERROR: missing required skill: $link"
    exit 1
  fi
done

for d in .claude/skills/*; do
  name=$(basename "$d")
  if [ ! -L "$d" ]; then
    echo "ERROR: $d is not a symlink (expected symlink to ../../.agents/skills/$name)"
    exit 1
  fi

  target=$(readlink "$d")
  expected="../../.agents/skills/$name"
  if [ "$target" != "$expected" ]; then
    echo "ERROR: $d points to '$target', expected '$expected'"
    exit 1
  fi

  if [ ! -d "$d" ]; then
    echo "ERROR: $d does not resolve to a directory"
    exit 1
  fi
done

echo "skill mirrors ok"
