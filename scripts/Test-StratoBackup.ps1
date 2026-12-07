<#
.SYNOPSIS
    Restore drill: proves that a downloaded STRATO backup (.sql.gz from Backup-StratoDb.ps1) can be restored.

.DESCRIPTION
    Starts a throwaway MariaDB 11.4 container (no ports published, random root secret), restores the backup
    into it, and prints the row count of every table next to the counts recorded in the backup itself.
    Nothing touches STRATO or the live database. The container is removed afterwards.
    Run this once a month on the newest backup and note the result in docs/operations/RUNBOOK-STRATO-PHP.md.

.EXAMPLE
    pwsh -File .\scripts\Test-StratoBackup.ps1 -BackupFile .\artifacts\strato-backups\happyalmere-20261207-120000.sql.gz
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$BackupFile,
    [string]$Image = 'mariadb:11.4'
)

$ErrorActionPreference = 'Stop'
$BackupFile = (Resolve-Path $BackupFile).Path

# 1. Decompress and check the completion marker written by strato-php/tools/dump-database.php.
$inStream = [System.IO.File]::OpenRead($BackupFile)
try {
    $gzip = New-Object System.IO.Compression.GZipStream($inStream, [System.IO.Compression.CompressionMode]::Decompress)
    $reader = New-Object System.IO.StreamReader($gzip, (New-Object System.Text.UTF8Encoding($false)))
    $sql = $reader.ReadToEnd()
    $reader.Dispose()
} finally { $inStream.Dispose() }

$marker = [regex]::Match($sql, '(?m)^-- HappyAlmere backup complete: (\d+) tables, (\d+) rows\s*$')
if (-not $marker.Success) { throw "Backup has no completion marker: it is incomplete or was made by an older script." }
$expected = @{}
foreach ($m in [regex]::Matches($sql, '(?m)^-- table (\S+) rows (\d+)\s*$')) { $expected[$m.Groups[1].Value] = [int]$m.Groups[2].Value }
Write-Host "Backup says: $($marker.Groups[1].Value) tables, $($marker.Groups[2].Value) rows." -ForegroundColor Cyan

# 2. Restore into a throwaway container.
$name = "happy-restore-drill-$PID"
$secret = [Convert]::ToHexString([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(24))
& docker run -d --name $name -e "MARIADB_ROOT_PASSWORD=$secret" -e MARIADB_DATABASE=happyalmere $Image | Out-Null
if ($LASTEXITCODE -ne 0) { throw "Could not start $Image (is Docker running?)" }
try {
    $ready = $false
    for ($i = 0; $i -lt 60; $i++) {
        & docker exec $name healthcheck.sh --connect --innodb_initialized *> $null
        if ($LASTEXITCODE -eq 0) { $ready = $true; break }
        Start-Sleep -Seconds 2
    }
    if (-not $ready) { throw "Throwaway MariaDB did not become ready." }

    $sql | & docker exec -i -e "MYSQL_PWD=$secret" $name mariadb -uroot happyalmere
    if ($LASTEXITCODE -ne 0) { throw "Restore failed: the SQL did not import cleanly." }

    # 3. Compare row counts table by table.
    $failures = 0
    foreach ($table in ($expected.Keys | Sort-Object)) {
        $count = [int]((& docker exec -e "MYSQL_PWD=$secret" $name mariadb -uroot happyalmere -N -e "SELECT COUNT(*) FROM ``$table``") -join '')
        $ok = $count -eq $expected[$table]
        if (-not $ok) { $failures++ }
        Write-Host ("  [{0}] {1,-28} backup {2,6}  restored {3,6}" -f ($(if ($ok) { 'PASS' } else { 'FAIL' }), $table, $expected[$table], $count))
    }
    if ($failures -gt 0) { throw "$failures table(s) differ after restore." }
    Write-Host "RESTORE DRILL PASSED: $($expected.Count) tables restored with matching row counts." -ForegroundColor Green
} finally {
    & docker rm -f $name *> $null
}
