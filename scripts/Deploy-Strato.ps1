<#
.SYNOPSIS
    Deploys HappyAlmere STRATO PHP 8 files over encrypted SSH/SCP in one command.
    Preserves production app/config.local.php by default unless -IncludeConfig is explicitly passed.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\scripts\Deploy-Strato.ps1 -SshTarget "stu45915271@59923623.ssh.w1.strato.hosting"
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$SshTarget,
    [string]$RemoteDir = 'Happyalmere_NL',
    [switch]$IncludeConfig
)

$ErrorActionPreference = 'Stop'
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
$PublicDir = Join-Path $RepoRoot 'strato-php\public_html'

$rootFiles = @(
    (Join-Path $PublicDir '.htaccess'),
    (Join-Path $PublicDir '.user.ini'),
    (Join-Path $PublicDir 'index.php'),
    (Join-Path $PublicDir 'favicon.svg')
)
$cssFile = Join-Path $PublicDir 'assets\css\site.css'
$appFiles = @(
    (Join-Path $PublicDir 'app\.htaccess'),
    (Join-Path $PublicDir 'app\bootstrap.php'),
    (Join-Path $PublicDir 'app\i18n.php'),
    (Join-Path $PublicDir 'app\cities.php'),
    (Join-Path $PublicDir 'app\districts.php'),
    (Join-Path $PublicDir 'app\guides.php'),
    (Join-Path $PublicDir 'app\config.example.php'),
    (Join-Path $PublicDir 'app\presentation.php'),
    (Join-Path $PublicDir 'app\repository.php'),
    (Join-Path $PublicDir 'app\mollie.php'),
    (Join-Path $PublicDir 'app\mail.php'),
    (Join-Path $PublicDir 'app\listing_edits.php'),
    (Join-Path $PublicDir 'app\data_export.php'),
    (Join-Path $PublicDir 'app\invoices.php'),
    (Join-Path $PublicDir 'app\terms.php'),
    (Join-Path $PublicDir 'app\responsibility.php'),
    (Join-Path $PublicDir 'app\events.php'),
    (Join-Path $PublicDir 'app\map.php'),
    (Join-Path $PublicDir 'app\photos.php'),
    (Join-Path $PublicDir 'app\retention.php'),
    (Join-Path $PublicDir 'app\qr.php'),
    (Join-Path $PublicDir 'app\twofactor.php'),
    (Join-Path $PublicDir 'app\schema.php'),
    (Join-Path $PublicDir 'app\views.php')
)
if ($IncludeConfig) {
    $cfgPath = Join-Path $PublicDir 'app\config.local.php'
    if (-not (Test-Path $cfgPath)) {
        throw "config.local.php not found at $cfgPath"
    }
    $appFiles += $cfgPath
}

Write-Host "Uploading root files to ${SshTarget}:${RemoteDir}/ ..." -ForegroundColor Cyan
& scp @rootFiles "${SshTarget}:${RemoteDir}/"
if ($LASTEXITCODE -ne 0) { throw "scp root files failed ($LASTEXITCODE)" }

Write-Host "Uploading CSS to ${SshTarget}:${RemoteDir}/assets/css/ ..." -ForegroundColor Cyan
& scp $cssFile "${SshTarget}:${RemoteDir}/assets/css/"
if ($LASTEXITCODE -ne 0) { throw "scp CSS failed ($LASTEXITCODE)" }

Write-Host "Uploading map background to ${SshTarget}:${RemoteDir}/assets/map/ ..." -ForegroundColor Cyan
& ssh $SshTarget "mkdir -p ${RemoteDir}/assets/map"
if ($LASTEXITCODE -ne 0) { throw "creating assets/map failed ($LASTEXITCODE)" }
$mapFiles = @(Get-ChildItem (Join-Path $PublicDir 'assets\map') -Filter '*.svg' | ForEach-Object { $_.FullName })
& scp @mapFiles "${SshTarget}:${RemoteDir}/assets/map/"
if ($LASTEXITCODE -ne 0) { throw "scp map files failed ($LASTEXITCODE)" }

Write-Host "Uploading app modules to ${SshTarget}:${RemoteDir}/app/ ..." -ForegroundColor Cyan
& scp @appFiles "${SshTarget}:${RemoteDir}/app/"
if ($LASTEXITCODE -ne 0) { throw "scp app files failed ($LASTEXITCODE)" }

Write-Host "Deploy to ${RemoteDir}/ complete!" -ForegroundColor Green
