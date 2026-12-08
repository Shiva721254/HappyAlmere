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

# The dumper lives in strato-php/tools/dump-database.php so CI can test the exact same code
# with a backup -> restore -> compare round trip. It dumps every base table, not a fixed list.
$dumperPath = Join-Path $RepoRoot 'strato-php/tools/dump-database.php'
$phpDumper = [System.IO.File]::ReadAllText($dumperPath)
$escapedPath = $RemoteAppPath.Replace("'", "\'")
$remoteScript = $phpDumper.Replace("'__REMOTE_BOOTSTRAP__'", "'$escapedPath'")

Write-Host "Connecting over encrypted SSH to $SshTarget to stream MariaDB backup..." -ForegroundColor Cyan
# Decode the SSH output as UTF-8 so Dutch characters (e, a with accents) survive on Windows PowerShell 5.1.
$previousEncoding = [Console]::OutputEncoding
[Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false)
try {
    $sqlContent = $remoteScript | ssh $SshTarget php
} finally {
    [Console]::OutputEncoding = $previousEncoding
}
if ($LASTEXITCODE -ne 0) {
    throw "SSH backup command failed with exit code $LASTEXITCODE"
}
# STRATO's shell php is php-cgi, which prints HTTP headers (X-Powered-By, Content-type) before the
# script output. Keep only the dump itself, so the saved file restores cleanly.
$sqlContent = @($sqlContent)
$dumpStart = -1
for ($i = 0; $i -lt $sqlContent.Count; $i++) {
    if ($sqlContent[$i] -match '^-- HappyAlmere database backup') { $dumpStart = $i; break }
}
if ($dumpStart -lt 0) {
    throw "Backup stream has no dump header. Nothing was saved; run the backup again."
}
if ($dumpStart -gt 0) {
    $sqlContent = $sqlContent[$dumpStart..($sqlContent.Count - 1)]
}
$lastLine = @($sqlContent)[-1]
if ($lastLine -notmatch '^-- HappyAlmere backup complete: (\d+) tables, (\d+) rows$') {
    throw "Backup stream is incomplete (no completion marker). Nothing was saved; run the backup again."
}
Write-Host "Dump contains $($Matches[1]) tables and $($Matches[2]) rows." -ForegroundColor Cyan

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
