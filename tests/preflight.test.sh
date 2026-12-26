#!/bin/sh
# Isolated preflight regression tests. Docker and port discovery are stubbed.
set -eu
repo=$(CDPATH='' cd -- "$(dirname "$0")/.." && pwd -P)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT HUP INT TERM
mkdir -p "$tmp/bin" "$tmp/project"
cd "$tmp/project"
project=$(pwd -P)

cat > "$tmp/bin/docker" <<'MOCK'
#!/bin/sh
case "$1" in
  --version) echo "Docker version 29.0.0," ;;
  compose) exit 0 ;;
  info) exit "${DAEMON_STATUS:-0}" ;;
  ps) printf '%s\n' "${PUBLISHED_PORTS:-}" ;;
  *) exit 1 ;;
esac
MOCK
cat > "$tmp/bin/ss" <<'MOCK'
#!/bin/sh
printf '%s\n' "${HOST_LISTENERS:-}"
MOCK
cat > "$tmp/bin/powershell.exe" <<'MOCK'
#!/bin/sh
printf '%s\r\n' "${WINDOWS_PORTS:-}"
MOCK
chmod +x "$tmp/bin/"*
PATH="$tmp/bin:$PATH"
export PATH

check() {
  expected_status=$1
  expected_message=$2
  shift 2
  status=0
  output=$(env "$@" sh "$repo/scripts/preflight.sh") || status=$?
  if [ "$status" -ne "$expected_status" ] ||
     ! printf '%s\n' "$output" | grep -Fq "$expected_message"; then
    printf 'Expected exit %s and message "%s"; got exit %s\n%s\n' \
      "$expected_status" "$expected_message" "$status" "$output" >&2
    exit 1
  fi
  printf 'PASS: %s\n' "$expected_message"
}

check 0 'preflight: PASS'
check 1 'Docker daemon unavailable' DAEMON_STATUS=1
for port in 27017 6379 1025 8025; do
  check 1 "TCP port $port is already in use" \
    "HOST_LISTENERS=LISTEN 0 128 127.0.0.1:$port 0.0.0.0:*"
  check 1 "TCP port $port is published by another Docker container" \
    "PUBLISHED_PORTS=/other/project|0.0.0.0:$port->$port/tcp"
  check 0 "TCP port $port is published by this checkout" \
    "PUBLISHED_PORTS=$project|0.0.0.0:$port->$port/tcp, [::]:$port->$port/tcp" \
    "HOST_LISTENERS=LISTEN 0 128 0.0.0.0:$port 0.0.0.0:*"
done
check 0 'TCP port 1025 is available'
check 1 'TCP port 1025 is already in use' WINDOWS_PORTS=1025
check 1 'TCP port 8025 is already in use' WINDOWS_PORTS=8025
check 0 'TCP port 6379 is available' 'PUBLISHED_PORTS=/other/project|6379/tcp'
check 0 'TCP port 6379 is available' 'PUBLISHED_PORTS=/other/project|0.0.0.0:16379->6379/tcp'
check 0 'TCP port 6379 is available' 'PUBLISHED_PORTS=/other/project|0.0.0.0:6379->6379/udp'
check 1 'TCP port 6379 is published by another Docker container' \
  "PUBLISHED_PORTS=$project|127.0.0.1:6379->6379/tcp
/other/project|192.0.2.1:6379->6379/tcp"
