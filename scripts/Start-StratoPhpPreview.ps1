<#
.SYNOPSIS
    Starts the local STRATO-compatible Apache + PHP 8.3 + MariaDB 11.4 preview on http://localhost:8089.
#>
[CmdletBinding()]
param(
    [switch]$Down
)

$ErrorActionPreference = 'Stop'
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
# Build paths per segment so the script runs on Windows, Linux (CI) and macOS alike (F9).
$ComposeFile = Join-Path $RepoRoot (Join-Path 'strato-php' (Join-Path 'docker' 'compose.local.yaml'))
$ArtifactDir = Join-Path $RepoRoot (Join-Path 'artifacts' 'strato-php-preview')
$EnvFile = Join-Path $ArtifactDir 'preview.env'

if ($Down) {
    if (Test-Path $EnvFile) {
        docker compose --env-file $EnvFile -f $ComposeFile down -v
    } else {
        docker compose -f $ComposeFile down -v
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

@(
    "DB_APP_SECRET=$dbApp"
    "DB_ROOT_SECRET=$dbRoot"
    "LOCAL_ADMIN_SECRET=$adminSec"
) | Set-Content -Path $EnvFile -Encoding ASCII

$ErrorActionPreference = 'Continue'
docker compose --env-file $EnvFile -f $ComposeFile down -v 2>&1 | Out-Null
docker compose --env-file $EnvFile -f $ComposeFile up -d --build --wait
if ($LASTEXITCODE -ne 0) {
    throw "docker compose up failed with exit code $LASTEXITCODE"
}
$ErrorActionPreference = 'Stop'

Write-Host ""
Write-Host "HappyAlmere STRATO PHP + MariaDB preview is LIVE at: http://localhost:8089" -ForegroundColor Green
Write-Host "Local admin account: admin@happyalmere.local (ephemeral secret in $EnvFile)" -ForegroundColor Cyan
