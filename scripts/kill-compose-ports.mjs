#!/usr/bin/env node
// Frees host ports declared in docker-compose.yml before `docker compose up`.
// Works on Windows, macOS, Fedora and Ubuntu.
import { execSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';

const cwd = process.cwd();
const composeNames = ['compose.yaml', 'compose.yml', 'docker-compose.yaml', 'docker-compose.yml'];
const composeFile = composeNames.map((n) => path.join(cwd, n)).find((p) => existsSync(p));

const fallback = [27018, 6379, 1025, 8025, 8000];
function portsFromCompose(file) {
  if (!file) return [];
  const text = readFileSync(file, 'utf8');
  const ports = new Set();
  // Quoted port mappings only (avoids URLs such as mongodb://127.0.0.1:27017).
  const quoted = /"((?:\d{1,3}\.){3}\d{1,3}:)?(\d+):(\d+)(?:\/[A-Za-z]+)?"/g;
  let m;
  while ((m = quoted.exec(text)) !== null) ports.add(Number(m[2]));
  // Unquoted mappings in YAML list items: "- 8000:8000".
  const unquoted = /^\s*-\s+((?:\d{1,3}\.){3}\d{1,3}:)?(\d+):(\d+)(?:\/[A-Za-z]+)?\s*$/gm;
  while ((m = unquoted.exec(text)) !== null) ports.add(Number(m[2]));
  return [...ports].sort((a, b) => a - b);
}

const ports = (() => {
  const found = portsFromCompose(composeFile);
  return found.length ? found : fallback;
})();

function run(cmd, opts = {}) {
  try {
    return execSync(cmd, { stdio: ['ignore', 'pipe', 'pipe'], encoding: 'utf8', ...opts });
  } catch (e) {
    return e.stdout || '';
  }
}

function killWindows(port) {
  // PowerShell (modern Windows). Uses Get-NetTCPConnection, falls back to netstat+taskkill.
  const ps = [
    "$ErrorActionPreference='SilentlyContinue'",
    `Get-NetTCPConnection -State Listen -LocalPort ${port} | Select-Object -ExpandProperty OwningProcess -Unique | ForEach-Object { Stop-Process -Id $_ -Force }`,
  ].join('; ');
  run(`powershell -NoProfile -NonInteractive -Command "${ps.replace(/"/g, '\\"')}"`);
  const netstat = run('netstat -ano');
  const pids = new Set();
  for (const line of netstat.split(/\r?\n/)) {
    if (!line.includes(`:${port} `) && !line.includes(`:${port}\r`)) continue;
    const parts = line.trim().split(/\s+/);
    const pid = parts[parts.length - 1];
    if (/^\d+$/.test(pid) && pid !== '0') pids.add(pid);
  }
  for (const pid of pids) run(`taskkill /PID ${pid} /F`);
}

function killUnix(port) {
  // macOS / Ubuntu / Fedora: try fuser, then lsof, then ss.
  run(`fuser -k ${port}/tcp`);
  const lsof = run(`lsof -ti tcp:${port} -sTCP:LISTEN`) || run(`lsof -ti:${port}`);
  for (const pid of lsof.split(/\s+/).filter((p) => /^\d+$/.test(p))) {
    try { process.kill(Number(pid), 'SIGKILL'); } catch { /* already gone */ }
  }
  const ss = run(`ss -H -lptn 'sport = :${port}'`);
  for (const line of ss.split(/\r?\n/)) {
    const m = line.match(/pid=(\d+)/);
    if (m) {
      try { process.kill(Number(m[1]), 'SIGKILL'); } catch { /* already gone */ }
    }
  }
}

const isWindows = process.platform === 'win32';
for (const port of ports) {
  if (isWindows) killWindows(port);
  else killUnix(port);
  console.log(`port ${port}: freed (or was already free)`);
}
