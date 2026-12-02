<#
.SYNOPSIS
    Applies an idempotent SQL expansion file (default: 02_expand_60_almere_spots.sql) directly to live STRATO MariaDB
    over encrypted SSH using Happyalmere_NL/app/bootstrap.php (zero DB passwords on CLI, no phpMyAdmin needed).

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\scripts\Sync-StratoSeed.ps1 -SshTarget "stu45915271@59923623.ssh.w1.strato.hosting"
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$SshTarget,
    [string]$SqlFile = '',
    [string]$RemoteAppPath = 'Happyalmere_NL/app/bootstrap.php'
)

$ErrorActionPreference = 'Stop'
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
if (-not $SqlFile) {
    $SqlFile = Join-Path $RepoRoot 'strato-php\sql\02_expand_60_almere_spots.sql'
}
if (-not (Test-Path $SqlFile)) {
    throw "SQL file not found: $SqlFile"
}

$sqlBytes = [System.IO.File]::ReadAllBytes($SqlFile)
$sqlB64 = [Convert]::ToBase64String($sqlBytes)
$escapedPath = $RemoteAppPath.Replace("'", "\'")

$phpRunner = @"
<?php
declare(strict_types=1);
require '$escapedPath';
`$sql = base64_decode('$sqlB64', true);
if (`$sql === false) { fwrite(STDERR, "Decode failed\n"); exit(1); }
`$pdo = happy_pdo();
`$pdo->exec(`$sql);
`$count = (int) `$pdo->query('SELECT COUNT(*) FROM discovery_entries WHERE is_published = 1')->fetchColumn();
echo "Sync complete! Total published Almere spots: `$count\n";
"@

Write-Host "Applying $(Split-Path -Leaf $SqlFile) to live STRATO MariaDB over SSH..." -ForegroundColor Cyan
$phpRunner | ssh $SshTarget php
if ($LASTEXITCODE -ne 0) {
    throw "SSH SQL sync failed with exit code $LASTEXITCODE"
}
