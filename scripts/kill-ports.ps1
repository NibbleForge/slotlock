# Free the host ports declared in docker-compose.yml before `docker compose up`.
# Windows (native). Uses Get-NetTCPConnection when available, falls back to netstat/taskkill.

$ErrorActionPreference = 'SilentlyContinue'

$composeFile = $null
foreach ($f in @('compose.yaml','compose.yml','docker-compose.yaml','docker-compose.yml')) {
    if (Test-Path $f) { $composeFile = $f; break }
}

$ports = @()
if ($composeFile) {
    $text = Get-Content $composeFile -Raw
    # Quoted, pure port mappings only (avoids URLs like mongodb://...).
    foreach ($m in [regex]::Matches($text, '"((?:\d{1,3}\.){3}\d{1,3}:)?(\d+):(\d+)(?:/[A-Za-z]+)?"')) {
        $ports += [int]$m.Groups[2].Value
    }
    # Unquoted mappings that occupy a whole YAML list item.
    foreach ($line in ($text -split "`n")) {
        if ($line -match '^\s*-\s+((?:\d{1,3}\.){3}\d{1,3}:)?(\d+):(\d+)(?:/[A-Za-z]+)?\s*$') {
            $ports += [int]$Matches[2]
        }
    }
    $ports = $ports | Sort-Object -Unique
}
if (-not $ports) { $ports = @(27018,6379,1025,8025,8000) }

function Free-Port {
    param([int]$Port)
    # Modern Windows: Get-NetTCPConnection
    try {
        Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue |
            Select-Object -ExpandProperty OwningProcess -Unique |
            ForEach-Object { Stop-Process -Id $_ -Force -ErrorAction SilentlyContinue }
    } catch {}
    # Fallback: netstat + taskkill
    try {
        $pids = netstat -ano 2>$null | Select-String ":$Port\s" | ForEach-Object {
            ($_ -split '\s+')[-1]
        } | Sort-Object -Unique
        foreach ($pid in $pids) {
            if ($pid -match '^\d+$') { taskkill /PID $pid /F 2>$null | Out-Null }
        }
    } catch {}
    Write-Host "port $Port`: freed (or was already free)"
}

foreach ($port in $ports) { Free-Port -Port $port }
exit 0