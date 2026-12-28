# Run docker compose with Infisical secrets first, then .env fallback.
# Usage: ./scripts/compose.ps1 <docker compose args>
# Example: ./scripts/compose.ps1 up -d --wait
# Set FORCE_RECREATE=1 (or INFISICAL_FORCE_RECREATE=1) to add --force-recreate.
param(
    [Parameter(ValueFromRemainingArguments = $true)]
    [string[]]$ComposeArgs
)

$ErrorActionPreference = 'Stop'

if (-not $ComposeArgs -or $ComposeArgs.Count -eq 0) {
    [Console]::Error.WriteLine("Usage: ./scripts/compose.ps1 <docker compose args>`nExample: ./scripts/compose.ps1 up -d --wait")
    exit 2
}

$sourceMode = if ($env:SECRETS_SOURCE) { $env:SECRETS_SOURCE } else { "auto" }
$infisicalEnv = if ($env:INFISICAL_ENV) { $env:INFISICAL_ENV } else { "dev" }

# Explicit override wins; otherwise auto-decide based on the source actually used.
$forceRecreateExplicit = $false
$forceRecreate = $false
if ($env:FORCE_RECREATE -eq "1" -or $env:FORCE_RECREATE -eq "true") { $forceRecreate = $true; $forceRecreateExplicit = $true }
if ($env:FORCE_RECREATE -eq "0" -or $env:FORCE_RECREATE -eq "false") { $forceRecreate = $false; $forceRecreateExplicit = $true }
if ($env:INFISICAL_FORCE_RECREATE -eq "1" -or $env:INFISICAL_FORCE_RECREATE -eq "true") { $forceRecreate = $true; $forceRecreateExplicit = $true }
if ($env:INFISICAL_FORCE_RECREATE -eq "0" -or $env:INFISICAL_FORCE_RECREATE -eq "false") { $forceRecreate = $false; $forceRecreateExplicit = $true }

function Test-Infisical {
    if (-not (Get-Command infisical -ErrorAction SilentlyContinue)) { return $false }
    if (-not (Test-Path ".infisical.json")) { return $false }
    & infisical run --silent --env=$infisicalEnv -- docker --version *> $null
    return $LASTEXITCODE -eq 0
}

# Resolve the actual source first so force-recreate defaults match that source.
$useInfisical = $false
$useEnv = $false
if ($sourceMode -eq "infisical") {
    if (-not (Get-Command infisical -ErrorAction SilentlyContinue)) {
        [Console]::Error.WriteLine("infisical CLI not found; install it or set SECRETS_SOURCE=env")
        exit 1
    }
    $useInfisical = $true
} elseif ($sourceMode -eq "env") {
    $useEnv = $true
} elseif ($sourceMode -eq "auto") {
    if (Test-Infisical) {
        $useInfisical = $true
    } elseif (Test-Path ".env") {
        $useEnv = $true
    } else {
        if ((Get-Command infisical -ErrorAction SilentlyContinue) -and (Test-Path ".infisical.json")) {
            [Console]::Error.WriteLine("Infisical is configured but secrets could not be loaded, and no .env file was found. Run: infisical login, or create .env from .env.example.")
        } else {
            [Console]::Error.WriteLine("No Infisical session and no .env file found. Use Infisical (infisical login && infisical init) or create .env from .env.example.")
        }
        exit 1
    }
} else {
    [Console]::Error.WriteLine("Unknown SECRETS_SOURCE: $sourceMode (use auto, infisical, or env)")
    exit 2
}

# Auto default: force-recreate on Infisical (rotating secrets), not on .env fallback.
if (-not $forceRecreateExplicit) {
    $forceRecreate = $useInfisical
}

# --force-recreate is only valid for "docker compose up".
$composeArgs = @($ComposeArgs)
if ($forceRecreate -and $composeArgs.Count -gt 0 -and $composeArgs[0] -eq "up") {
    $composeArgs += "--force-recreate"
}

if ($useInfisical) {
    & infisical run --silent --env=$infisicalEnv -- docker compose @composeArgs
    exit $LASTEXITCODE
}

if ($useEnv) {
    & docker compose @composeArgs
    exit $LASTEXITCODE
}
