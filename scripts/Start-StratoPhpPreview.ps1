<#
.SYNOPSIS
    Starts the local STRATO-compatible Apache + PHP 8.3 + MariaDB 11.4 preview on http://localhost:8089.
#>
[CmdletBinding()]
param(
    [switch]$Down,
    # Also start the local Mollie API test double (strato-php/docker/compose.mollie-test.yaml).
    [switch]$WithMollieTestDouble
)

$ErrorActionPreference = 'Stop'
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
# Build paths per segment so the script runs on Windows, Linux (CI) and macOS alike (F9).
$ComposeFile = Join-Path $RepoRoot (Join-Path 'strato-php' (Join-Path 'docker' 'compose.local.yaml'))
$ArtifactDir = Join-Path $RepoRoot (Join-Path 'artifacts' 'strato-php-preview')
$EnvFile = Join-Path $ArtifactDir 'preview.env'
$MollieOverlay = Join-Path $RepoRoot (Join-Path 'strato-php' (Join-Path 'docker' 'compose.mollie-test.yaml'))
$ComposeArgs = @('-f', $ComposeFile)
if ($WithMollieTestDouble -or $Down) {
    $ComposeArgs += @('-f', $MollieOverlay)
}

if ($Down) {
    if (Test-Path $EnvFile) {
        docker compose --env-file $EnvFile @ComposeArgs down -v
    } else {
        docker compose @ComposeArgs down -v
    }
    return
}

function New-RandomSecret {
    $bytes = New-Object byte[] 24
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    return 'Ha9!' + ([BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant())
}

New-Item -ItemType Directory -Force -Path $ArtifactDir | Out-Null
$dbApp = New-RandomSecret
$dbRoot = New-RandomSecret
$adminSec = New-RandomSecret
$appSec = New-RandomSecret

@(
    "DB_APP_SECRET=$dbApp"
    "DB_ROOT_SECRET=$dbRoot"
    "LOCAL_ADMIN_SECRET=$adminSec"
    "APP_SECRET=$appSec"
) | Set-Content -Path $EnvFile -Encoding ASCII

$ErrorActionPreference = 'Continue'
docker compose --env-file $EnvFile -f $ComposeFile -f $MollieOverlay down -v 2>&1 | Out-Null
docker compose --env-file $EnvFile @ComposeArgs up -d --build --wait
if ($LASTEXITCODE -ne 0) {
    throw "docker compose up failed with exit code $LASTEXITCODE"
}
$ErrorActionPreference = 'Stop'

# compose --wait only covers MariaDB's healthcheck; wait until Apache + PHP answer /healthz too.
$ready = $false
for ($i = 0; $i -lt 60 -and -not $ready; $i++) {
    try {
        $ready = (Invoke-WebRequest -Uri 'http://127.0.0.1:8089/healthz' -UseBasicParsing -TimeoutSec 2).StatusCode -eq 200
    } catch {
        Start-Sleep -Seconds 1
    }
}
if (-not $ready) {
    throw 'Preview did not answer /healthz with 200 within 60 seconds'
}

Write-Host ""
Write-Host "HappyAlmere STRATO PHP + MariaDB preview is LIVE at: http://localhost:8089" -ForegroundColor Green
Write-Host "Local admin account: admin@happyalmere.local (ephemeral secret in $EnvFile)" -ForegroundColor Cyan
