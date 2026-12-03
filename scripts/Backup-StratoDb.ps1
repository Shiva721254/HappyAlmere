<#
.SYNOPSIS
    Creates a timestamped, gzipped off-STRATO backup of the live HappyAlmere MariaDB database over encrypted SSH.
    Reads DB credentials strictly on STRATO from Happyalmere_NL/app/config.local.php (zero DB secrets on CLI or in Git).

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\scripts\Backup-StratoDb.ps1 -SshTarget "stu45915271@59923623.ssh.w1.strato.hosting"
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$SshTarget,
    [string]$RemoteAppPath = 'Happyalmere_NL/app/bootstrap.php',
    [string]$OutputDir = ''
)

$ErrorActionPreference = 'Stop'
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
if (-not $OutputDir) {
    $OutputDir = Join-Path $RepoRoot 'artifacts\strato-backups'
}
New-Item -ItemType Directory -Force -Path $OutputDir | Out-Null

$stamp = (Get-Date).ToUniversalTime().ToString('yyyyMMdd-HHmmss')
$sqlPath = Join-Path $OutputDir "happyalmere-$stamp.sql"
$gzPath = "$sqlPath.gz"

$phpDumper = @'
<?php
declare(strict_types=1);
require __REMOTE_BOOTSTRAP__;
$pdo = happy_pdo();
$tables = [
    'discovery_entries',
    'local_events',
    'entry_daily_stats',
    'listing_correction_tips',
    'partner_orders',
    'entry_tags',
    'users',
    'user_favorites',
    'business_submissions',
    'business_claims',
    'portal_audit_events',
    'portal_rate_limits',
];
echo "-- HappyAlmere Off-STRATO Backup (UTC: " . gmdate('Y-m-d H:i:s') . ")\n";
echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
foreach ($tables as $t) {
    $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch();
    if (!$create) { continue; }
    $ddl = array_values($create)[1];
    echo "DROP TABLE IF EXISTS `$t`;\n$ddl;\n\n";
    $rows = $pdo->query("SELECT * FROM `$t`");
    while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
        $cols = array_map(static fn(string $c): string => "`$c`", array_keys($row));
        $vals = array_map(static fn($v): string => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
        echo "INSERT INTO `$t` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
    }
    echo "\n";
}
echo "SET FOREIGN_KEY_CHECKS = 1;\n";
'@

$escapedPath = $RemoteAppPath.Replace("'", "\'")
$remoteScript = $phpDumper.Replace('__REMOTE_BOOTSTRAP__', "'$escapedPath'")

Write-Host "Connecting over encrypted SSH to $SshTarget to stream MariaDB backup..." -ForegroundColor Cyan
$sqlContent = $remoteScript | ssh $SshTarget php
if ($LASTEXITCODE -ne 0) {
    throw "SSH backup command failed with exit code $LASTEXITCODE"
}

$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($sqlPath, ($sqlContent -join "`n") + "`n", $utf8NoBom)

# Compress to .sql.gz and remove raw uncompressed SQL
$inStream = [System.IO.File]::OpenRead($sqlPath)
try {
    $outStream = [System.IO.File]::Create($gzPath)
    try {
        $gzip = New-Object System.IO.Compression.GZipStream($outStream, [System.IO.Compression.CompressionLevel]::Optimal)
        try {
            $inStream.CopyTo($gzip)
        } finally { $gzip.Dispose() }
    } finally { $outStream.Dispose() }
} finally { $inStream.Dispose() }

Remove-Item -Force $sqlPath
$hash = (Get-FileHash -Algorithm SHA256 -Path $gzPath).Hash.ToLowerInvariant()
$kb = [Math]::Round((Get-Item $gzPath).Length / 1KB, 1)

Write-Host "Backup complete: $gzPath ($kb KB)" -ForegroundColor Green
Write-Host "SHA-256: $hash" -ForegroundColor Cyan
