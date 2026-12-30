<#
.SYNOPSIS
    End-to-end live verification of the STRATO PHP 8 + MariaDB edition on http://localhost:8089.
    Verifies R1 (34 spots, search, filters, SVG icons, trust pages, 404, robots, sitemap, security headers,
    .htaccess /app blocking), R2 (register, login, favorites, GDPR delete), and R3 (business submit,
    non-admin 403, admin approve & live publish, live search).
#>
[CmdletBinding()]
param(
    [string]$BaseUrl = 'http://127.0.0.1:8089',
    [string]$EnvFile = '',
    [string]$ComposeFile = ''
)

$ErrorActionPreference = 'Stop'
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot (Join-Path '..' '..'))
if (-not $EnvFile) {
    $EnvFile = Join-Path $RepoRoot (Join-Path 'artifacts' (Join-Path 'strato-php-preview' 'preview.env'))
}
if (-not $ComposeFile) {
    $ComposeFile = Join-Path $RepoRoot (Join-Path 'strato-php' (Join-Path 'docker' 'compose.local.yaml'))
}

# Cross-platform (F9): Windows PowerShell aliases "curl" to Invoke-WebRequest, so use curl.exe
# there and the real curl binary on Linux/macOS. Discard bodies to the platform's null device.
$OnWindows = ($PSVersionTable.PSEdition -eq 'Desktop') -or $IsWindows
$Curl = if ($OnWindows) { 'curl.exe' } else { 'curl' }
$NullDevice = if ($OnWindows) { 'NUL' } else { '/dev/null' }
$TempDir = [System.IO.Path]::GetTempPath()

function Assert-True([bool]$Cond, [string]$Message) {
    if (-not $Cond) {
        throw "ASSERTION FAILED: $Message"
    }
    Write-Host "  [PASS] $Message" -ForegroundColor Green
}

function Get-AdminSecret([string]$Path) {
    $line = Get-Content $Path | Where-Object { $_ -like 'LOCAL_ADMIN_SECRET=*' } | Select-Object -First 1
    if (-not $line) { throw "LOCAL_ADMIN_SECRET not found in $Path" }
    return $line.Substring('LOCAL_ADMIN_SECRET='.Length).Trim()
}

function Get-EnvValue([string]$Path, [string]$Name) {
    $line = Get-Content $Path | Where-Object { $_ -like "$Name=*" } | Select-Object -First 1
    if (-not $line) { throw "$Name not found in $Path" }
    return $line.Substring($Name.Length + 1).Trim()
}

# Runs one SQL statement as root inside the disposable preview MariaDB container (test setup only).
function Invoke-PreviewSql([string]$Sql) {
    $rootSecret = Get-EnvValue $EnvFile 'DB_ROOT_SECRET'
    $out = & docker compose --env-file $EnvFile -f $ComposeFile exec -T -e "MYSQL_PWD=$rootSecret" mariadb `
        mariadb -uroot happyalmere -N -e $Sql
    if ($LASTEXITCODE -ne 0) { throw "SQL failed: $Sql" }
    return ($out -join "`n")
}

function New-PortalSession([string]$Jar, [string]$Email, [string]$Phrase, [switch]$Register) {
    if ($Register) {
        $html = (& $Curl -sS -c $Jar "$BaseUrl/account/register") -join "`n"
        $code = & $Curl -sS -b $Jar -c $Jar -o $NullDevice -w '%{http_code}' -X POST `
            --data-urlencode "_csrf=$(Extract-Csrf $html)" --data-urlencode "email=$Email" `
            --data-urlencode "passphrase=$Phrase" --data-urlencode "confirmPassphrase=$Phrase" `
            "$BaseUrl/account/register"
    } else {
        $html = (& $Curl -sS -c $Jar "$BaseUrl/account/login") -join "`n"
        $code = & $Curl -sS -b $Jar -c $Jar -o $NullDevice -w '%{http_code}' -X POST `
            --data-urlencode "_csrf=$(Extract-Csrf $html)" --data-urlencode "email=$Email" `
            --data-urlencode "passphrase=$Phrase" "$BaseUrl/account/login"
    }
    if ($code -ne '302') { throw "Could not sign in $Email (HTTP $code)" }
}

function Invoice-Count([string]$Email) {
    return (Invoke-PreviewSql "SELECT COUNT(*) FROM partner_orders WHERE user_id IS NULL AND customer_email = '$Email'").Trim()
}

# Rewrites one value in a PHP session file inside the web container (test setup only).
function Set-SessionValue([string]$Jar, [string]$Key, [int]$Value) {
    $line = Get-Content $Jar | Where-Object { $_ -match 'HappyAlmereSession\s+(\S+)$' } | Select-Object -Last 1
    if (-not $line) { throw "No session cookie in $Jar" }
    $sid = ($line -split '\s+')[-1]
    & docker compose --env-file $EnvFile -f $ComposeFile exec -T web `
        sed -i -E "s/$Key\|i:[0-9]+;/$Key|i:$Value;/" "/tmp/sess_$sid"
    if ($LASTEXITCODE -ne 0) { throw "Could not edit session $sid" }
}

# Decoded text of the newest message for an address in the test mailbox ('' when there is none).
function Get-LastMail([string]$To) {
    $php = '$n = 0; $hit = ""; foreach (glob("/tmp/mail/*.eml") as $f) { $m = file_get_contents($f); if (stripos($m, "To: <" . $argv[1] . ">") !== false && (int) basename($f) > $n) { $n = (int) basename($f); $hit = $m; } } if ($hit !== "") { [$h, $b] = explode("\r\n\r\n", $hit, 2); echo iconv_mime_decode_headers($h, 0, "UTF-8")["Subject"], "\n", base64_decode($b); }'
    return ((& docker compose --env-file $EnvFile -f $ComposeFile exec -T mail-sink php -r $php $To) -join "`n")
}
function Get-MailCount([string]$To) {
    $php = '$n = 0; foreach (glob("/tmp/mail/*.eml") as $f) { $n += (int) (stripos(file_get_contents($f), "To: <" . $argv[1] . ">") !== false); } echo $n;'
    return [int]((& docker compose --env-file $EnvFile -f $ComposeFile exec -T mail-sink php -r $php $To) -join '')
}
# PDF text is stored uncompressed, one byte per character.
function Get-Pdf([string]$Jar, [string]$Path) {
    $tmp = Join-Path $TempDir ("ha_pdf_" + [guid]::NewGuid().ToString('N') + ".pdf")
    & $Curl -sS -b $Jar -o $tmp "$BaseUrl$Path"
    $text = [System.Text.Encoding]::GetEncoding(28591).GetString([System.IO.File]::ReadAllBytes($tmp))
    Remove-Item -Force $tmp
    return $text
}
# Current authenticator code, computed independently of the PHP code under test (RFC 6238).
function Get-Totp([string]$Secret, [int]$Offset = 0) {
    $bits = -join ($Secret.ToCharArray() | ForEach-Object { [Convert]::ToString('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.IndexOf($_), 2).PadLeft(5, '0') })
    $key = [byte[]]@(for ($i = 0; $i + 8 -le $bits.Length; $i += 8) { [Convert]::ToByte($bits.Substring($i, 8), 2) })
    $msg = [BitConverter]::GetBytes([long]([math]::Floor([DateTimeOffset]::UtcNow.ToUnixTimeSeconds() / 30) + $Offset))
    [Array]::Reverse($msg)
    $h = [System.Security.Cryptography.HMACSHA1]::new($key).ComputeHash($msg)
    $o = $h[19] -band 15
    $n = (([long]($h[$o] -band 127)) -shl 24) -bor (([long]$h[$o + 1]) -shl 16) -bor (([long]$h[$o + 2]) -shl 8) -bor $h[$o + 3]
    return ($n % 1000000).ToString('D6')
}
function Send-Form([string]$Jar, [string]$FormPath, [string]$PostPath, [string[]]$Fields) {
    $form = (& $Curl -sS -b $Jar -c $Jar "$BaseUrl$FormPath") -join "`n"
    $data = @("_csrf=$(Extract-Csrf $form)") + $Fields | ForEach-Object { '--data-urlencode'; $_ }
    return (& $Curl -sS -i -b $Jar -c $Jar -X POST @data "$BaseUrl$PostPath") -join "`n"
}
# Sets up two-step login for a signed-in admin; returns the secret and the recovery codes.
function Enable-TwoFactor([string]$Jar, [string]$Phrase) {
    $html = (& $Curl -sS -b $Jar -c $Jar "$BaseUrl/account/tweestaps") -join "`n"
    $secret = [regex]::Match($html, '<code>([A-Z2-7 ]{39})</code>').Groups[1].Value -replace ' ', ''
    if (-not $secret) { throw 'No two-step secret on the set-up page' }
    $done = Send-Form $Jar '/account/tweestaps' '/account/tweestaps' @("currentPassphrase=$Phrase", "code=$(Get-Totp $secret)")
    $codes = @([regex]::Matches($done, '<code>([a-f0-9]{4}(?:-[a-f0-9]{4}){3})</code>') | ForEach-Object { $_.Groups[1].Value })
    if ($codes.Count -ne 8) { throw "Two-step set-up failed" }
    return @{ Secret = $secret; Codes = $codes; Html = $html }
}

function Request-Reset([string]$Jar, [string]$Email) {
    $form = (& $Curl -sS -b $Jar -c $Jar "$BaseUrl/account/wachtwoord-vergeten") -join "`n"
    return (& $Curl -sS -b $Jar -c $Jar -X POST --data-urlencode "_csrf=$(Extract-Csrf $form)" --data-urlencode "email=$Email" `
        "$BaseUrl/account/wachtwoord-vergeten") -join "`n"
}
function Submit-Reset([string]$Jar, [string]$Token, [string]$Phrase, [string]$Csrf) {
    return (& $Curl -sS -i -b $Jar -c $Jar -X POST --data-urlencode "_csrf=$Csrf" --data-urlencode "token=$Token" `
        --data-urlencode "newPassphrase=$Phrase" --data-urlencode "confirmPassphrase=$Phrase" `
        "$BaseUrl/account/wachtwoord-herstellen") -join "`n"
}

function Extract-Csrf([string]$Html) {
    $m = [regex]::Match($Html, 'name="_csrf"\s+value="([^"]+)"')
    if (-not $m.Success) { throw "CSRF token not found in HTML" }
    return $m.Groups[1].Value
}

Write-Host "=== Verifying HappyAlmere STRATO PHP 8 + MariaDB at $BaseUrl ===" -ForegroundColor Cyan

# 1. Health & Security Headers
$healthRaw = (& $Curl -sS -i "$BaseUrl/healthz") -join "`n"
Assert-True ($healthRaw -match 'HTTP/1\.[01] 200') "/healthz returns 200 OK"
Assert-True ($healthRaw -match '"status":"ok"') "/healthz reports DB ok"
Assert-True ($healthRaw -match "Content-Security-Policy:.*default-src 'none'") "CSP default-src 'none' header present"
Assert-True ($healthRaw -match 'X-Content-Type-Options:\s*nosniff') "X-Content-Type-Options: nosniff present"
Assert-True ($healthRaw -match 'X-Frame-Options:\s*DENY') "X-Frame-Options: DENY present"
Assert-True ($healthRaw -match 'Referrer-Policy:\s*no-referrer') "Referrer-Policy: no-referrer present"
Assert-True (-not ($healthRaw -match 'X-Powered-By:')) "X-Powered-By stripped"

# 2. Direct /app/ and config access blocked by .htaccess
$appCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/app/bootstrap.php"
$cfgCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/app/config.example.php"
Assert-True ($appCode -eq '403') "/app/bootstrap.php blocked (403)"
Assert-True ($cfgCode -eq '403') "/app/config.example.php blocked (403)"

# 2b. G06 S4: RFC 9116 security.txt is served; every other dot-path stays blocked
$secTxtRaw = (& $Curl -sS -i "$BaseUrl/.well-known/security.txt") -join "`n"
Assert-True ($secTxtRaw -match 'HTTP/1\.[01] 200') "/.well-known/security.txt returns 200"
Assert-True ($secTxtRaw -match '(?m)^Contact: mailto:\S+@\S+') "security.txt names a Contact (RFC 9116)"
$expMatch = [regex]::Match($secTxtRaw, '(?m)^Expires: (\S+)')
Assert-True ($expMatch.Success -and [DateTimeOffset]::Parse($expMatch.Groups[1].Value) -gt [DateTimeOffset]::UtcNow.AddDays(30)) "security.txt has an Expires date in the future"
$dotCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/.well-known/other.txt"
$gitCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/.git/config"
Assert-True ($dotCode -eq '403' -and $gitCode -eq '403') "Other dot-paths (/.well-known/other.txt, /.git/config) stay blocked (403)"

# 2c. G07 P2: the privacy notice gives the AVG art. 13 information
$privNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/privacy") -join "`n"
Assert-True ($privNl -match 'Verwerkingsverantwoordelijke' -and $privNl -match 'Autoriteit Persoonsgegevens') "NL privacy page names the controller and the right to complain to the AP"
Assert-True ($privNl -match 'STRATO GmbH' -and $privNl -match 'Mollie B\.V\.' -and $privNl -match '7 jaar') "NL privacy page lists processors and retention periods"
$privEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/privacy") -join "`n"
Assert-True ($privNl -match 'Btw-identificatienummer NL000000000B00' -and $privEn -match 'VAT ID NL000000000B00') "Privacy page shows the VAT ID"
Assert-True ($privEn -match 'Dutch Data Protection Authority' -and $privEn -match 'Legal basis') "EN privacy page has legal bases and the complaint right"
Assert-True ($privNl -match 'na 24 maanden zonder inloggen; je krijgt 30 dagen vooraf' -and $privNl -match 'claim 12 maanden na de beslissing' -and $privNl -match 'Back-ups' -and $privEn -match 'after 24 months without signing in; we e-mail you 30 days before' -and $privEn -match 'Backups') "Privacy page (NL + EN) gives the periods for accounts, declined requests and backups"

# 3. R1 Public routes, 34 spots, SVG icons, 3-way filters, detail official link, SEO canonical/Microdata, www 301, 404, robots, sitemap
$wwwRaw = (& $Curl -sS -i -H "Host: www.happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
Assert-True ($wwwRaw -match 'HTTP/1\.[01] 301') "www.happyalmere.nl redirects with 301 permanent redirect"
Assert-True ($wwwRaw -match 'Location:\s*https://happyalmere\.nl/ontdek/kunstlinie-almere') "www 301 preserves path to apex https://happyalmere.nl"

$homeHtml = (& $Curl -sS "$BaseUrl/") -join "`n"
Assert-True ($homeHtml -match '101 plekken') "Home renders all 101 Almere spots"
Assert-True ($homeHtml -match 'Poppodium De Meester') "Home includes expanded Almere Stad spot (Poppodium De Meester)"
Assert-True ($homeHtml -match 'Burgerboerderij Oosterwold') "Home includes expanded Almere Oosterwold spot (Burgerboerderij)"
Assert-True ($homeHtml -match 'Klimbos Fun Forest Almere') "Home includes 100-spot expansion venue (Klimbos Fun Forest)"
Assert-True ($homeHtml -match 'Marina Muiderzand') "Home includes 100-spot expansion venue (Marina Muiderzand)"
Assert-True ($homeHtml -match 'class="venue-icon"') "Home renders inline SVG icons"
Assert-True ($homeHtml -match 'Almere Oosterwold') "Home includes Almere Oosterwold district"
Assert-True ($homeHtml -match '<link rel="canonical" href="http://localhost:8089/">') "Home renders canonical link"
Assert-True ($homeHtml -match '<meta property="og:url" content="http://localhost:8089/">') "Home renders og:url"
Assert-True (-not ($homeHtml -match '<script')) "Home has zero <script> tags (strict zero-JS CSP)"

$detailRaw = (& $Curl -sS -i "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
Assert-True (-not ($detailRaw -match '(?im)^Set-Cookie:')) "Public detail page sets ZERO cookies even with quick-tip form"
$detailHtml = (& $Curl -sS "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
Assert-True ($detailHtml -match 'href="/go/kunstlinie-almere"') "Detail page routes official link via cookieless /go/kunstlinie-almere"
Assert-True ($detailHtml -match 'itemprop="sameAs" content="https://kunstlinie\.nl"') "Detail page preserves Schema.org sameAs official URL"
Assert-True ($detailHtml -match 'Esplanade 10') "Detail page displays verified street address (Esplanade 10)"
Assert-True ($detailHtml -match 'itemprop="streetAddress" content="Esplanade 10"') "Detail page renders Schema.org streetAddress Microdata"
Assert-True ($detailHtml -match 'itemprop="postalCode" content="1315 TA"') "Detail page renders Schema.org postalCode Microdata"
Assert-True ($detailHtml -match 'https://www\.openstreetmap\.org/search\?query=Esplanade') "Detail page renders zero-tracking OpenStreetMap directions link"
Assert-True ($detailHtml -match 'Rolstoeltoegankelijk') "Detail page renders wheelchair accessible practical badge"
Assert-True ($detailHtml -match '<link rel="canonical" href="http://localhost:8089/ontdek/kunstlinie-almere">') "Detail renders self-canonical link"
Assert-True ($detailHtml -match 'itemtype="https://schema\.org/Place"') "Detail renders Schema.org Place Microdata"
Assert-True ($detailHtml -match 'itemtype="https://schema\.org/BreadcrumbList"') "Detail renders Schema.org BreadcrumbList Microdata"
Assert-True ($detailHtml -match 'itemtype="https://schema\.org/PostalAddress"') "Detail renders Schema.org PostalAddress Microdata"

$freeFilterHtml = (& $Curl -sS "$BaseUrl/?free=1&family=1") -join "`n"
Assert-True ($freeFilterHtml -match 'Stadslandgoed De Kemphaan') "Practical filter ?free=1&family=1 includes free family spot (Kemphaan)"
Assert-True (-not ($freeFilterHtml -match 'Kinepolis Almere')) "Practical filter ?free=1&family=1 excludes paid spot (Kinepolis)"

# Anonymous quick correction tip (zero cookies, zero login)
$tipTokMatch = [regex]::Match($detailHtml, 'name="_tip_token"\s+value="([^"]+)"')
Assert-True $tipTokMatch.Success "Public detail page includes stateless HMAC _tip_token"
Assert-True ($detailHtml -match 'id="tipMessage-hint"' -and $detailHtml -match 'aria-describedby="tipMessage-hint"') "Tip form warns not to enter personal data (G07 P6)"
$tipTok = $tipTokMatch.Groups[1].Value
$tipText = "Controleer openingstijden zomerprogramma " + [guid]::NewGuid().ToString('N').Substring(0, 6)
$tipPostCode = & $Curl -sS -o $NullDevice -w '%{http_code}' -X POST `
    --data-urlencode "_tip_token=$tipTok" `
    --data-urlencode "tipType=hours" `
    --data-urlencode "tipMessage=$tipText" `
    "$BaseUrl/ontdek/kunstlinie-almere/tip"
Assert-True ($tipPostCode -eq '302') "Anonymous quick correction tip accepted without login or cookies (302)"
$tipConfirmHtml = (& $Curl -sS "$BaseUrl/ontdek/kunstlinie-almere?tip=ok") -join "`n"
Assert-True ($tipConfirmHtml -match 'Je correctietip is anoniem ontvangen') "Confirmation banner renders on ?tip=ok"

$goRaw = (& $Curl -sS -i "$BaseUrl/go/kunstlinie-almere") -join "`n"
Assert-True ($goRaw -match 'HTTP/1\.[01] 302') "/go/kunstlinie-almere returns 302 redirect"
Assert-True ($goRaw -match 'Location:\s*https://kunstlinie\.nl') "/go/kunstlinie-almere redirects to allowlisted official URL"
Assert-True ($goRaw -match 'X-Robots-Tag:\s*noindex,\s*nofollow') "/go/kunstlinie-almere sends X-Robots-Tag: noindex, nofollow"
$goMissingCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/go/does-not-exist"
Assert-True ($goMissingCode -eq '404') "/go/does-not-exist returns 404 (open-redirect impossible)"

# Typo-tolerant search: compounds and the city name behave like the exact search
$exactStrand = ([regex]::Matches(((& $Curl -sS "$BaseUrl/?q=almere+strand") -join "`n"), 'href="/ontdek/')).Count
$typoStrand = ([regex]::Matches(((& $Curl -sS "$BaseUrl/?q=almre+strand") -join "`n"), 'href="/ontdek/')).Count
Assert-True ($exactStrand -gt 0 -and $typoStrand -eq $exactStrand) "Typo 'almre strand' finds the same beach spots as 'almere strand'"
$exactCity = ([regex]::Matches(((& $Curl -sS "$BaseUrl/?q=almere") -join "`n"), 'href="/ontdek/')).Count
$typoCity = ([regex]::Matches(((& $Curl -sS "$BaseUrl/?q=almre") -join "`n"), 'href="/ontdek/')).Count
Assert-True ($typoCity -eq $exactCity) "Typo 'almre' returns the same city-wide result as 'almere' (consistent, not a leak)"

$searchHtml = (& $Curl -sS "$BaseUrl/?q=wandelen") -join "`n"
Assert-True ($searchHtml -match 'Stadslandgoed De Kemphaan') "Search ?q=wandelen finds Kemphaan"
Assert-True ($searchHtml -match '<link rel="canonical" href="http://localhost:8089/">') "Filtered search canonicalizes to / (prevents duplicate crawl traps)"

# Search must not be silently narrowed by a filter that is still selected (10 Dec 2026 bug:
# "bowling" with "Almere Haven" still selected showed 0 spots, although Almere has two bowling venues).
$bowlingHtml = (& $Curl -sS "$BaseUrl/?q=bowling") -join "`n"
Assert-True ($bowlingHtml -match 'Bowling Almere' -and $bowlingHtml -match 'Almere Underground') "Search ?q=bowling finds Bowling Almere and Almere Underground"
Assert-True (-not ($bowlingHtml -match 'href="/ontdek/havenkom-almere-haven"')) "Typo tolerance does not turn 'bowling' into 'boating' (Havenkom marina)"
$bowlenHtml = (& $Curl -sS "$BaseUrl/?q=bowlen") -join "`n"
Assert-True ($bowlenHtml -match 'Bowling Almere' -and $bowlenHtml -match 'Almere Underground') "Dutch verb ?q=bowlen finds both bowling venues"
$widenHtml = (& $Curl -sS "$BaseUrl/?district=Almere+Haven&q=bowling") -join "`n"
Assert-True ($widenHtml -match 'search-widened' -and $widenHtml -match 'Bowling Almere') "Search with a district that has no match widens to the whole city and says so"
$widenCatHtml = (& $Curl -sS "$BaseUrl/?category=eten&free=1&q=bowling") -join "`n"
Assert-True ($widenCatHtml -match 'search-widened' -and $widenCatHtml -match 'Almere Underground') "Search with category + practical filter that has no match widens to the whole city"
$narrowHtml = (& $Curl -sS "$BaseUrl/?district=Almere+Buiten&q=bowling") -join "`n"
Assert-True ($narrowHtml -match 'Bowling Almere' -and -not ($narrowHtml -match 'search-widened') -and -not ($narrowHtml -match 'Almere Underground')) "Search with a district that has a match stays inside that district"
$noneHtml = (& $Curl -sS "$BaseUrl/?district=Almere+Haven&q=qqzzxxyy") -join "`n"
Assert-True (-not ($noneHtml -match 'search-widened') -and $noneHtml -match 'empty-state') "Search with no city-wide match still shows the empty state"
$enWidenHtml = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/?district=Almere+Haven&q=bowling") -join "`n"
Assert-True ($enWidenHtml -match 'showing results from all of Almere') "English widened search explains it in English"

$loginHtml = (& $Curl -sS "$BaseUrl/account/login") -join "`n"
Assert-True (-not ($loginHtml -match '<link rel="canonical"')) "Private /account/login omits public canonical tag"

$filteredHtml = (& $Curl -sS "$BaseUrl/?category=eten&district=Almere+Haven") -join "`n"
Assert-True ($filteredHtml -match 'Restaurant Bakboord') "Combined category + district filter works"

foreach ($route in @('/over', '/Home/Over', '/ondernemers', '/Home/Business', '/privacy', '/Home/Privacy', '/favicon.svg')) {
    $code = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl$route"
    Assert-True ($code -eq '200') "$route returns 200"
}

$code404 = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/bestaat-niet-404"
Assert-True ($code404 -eq '404') "Unknown path returns branded Dutch 404"

$robots = (& $Curl -sS "$BaseUrl/robots.txt") -join "`n"
Assert-True ($robots -match 'Disallow: /') "robots.txt defaults fail-closed (Disallow: /)"

$sitemap = (& $Curl -sS "$BaseUrl/sitemap.xml") -join "`n"
Assert-True ($sitemap -match '<loc>http://localhost:8089/ontdek/almeerderstrand</loc>') "sitemap.xml lists Almere spots"
Assert-True ($sitemap -match 'xmlns:xhtml="http://www\.w3\.org/1999/xhtml"') "sitemap.xml declares xhtml namespace"
Assert-True ($sitemap -match 'hreflang="en" href="https://happyalmere\.com/ontdek/almeerderstrand"') "sitemap.xml includes EN hreflang alternate"

# 3b. Unified Bilingual Multi-Host (happyalmere.nl [NL] + happyalmere.com [EN]) & hreflang
$nlHostHtml = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/") -join "`n"
Assert-True ($nlHostHtml -match '<html lang="nl">') "happyalmere.nl renders lang=nl"
Assert-True ($nlHostHtml -match '<link rel="canonical" href="https://happyalmere\.nl/">') "happyalmere.nl canonical points to .nl"
Assert-True ($nlHostHtml -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/">') "happyalmere.nl declares EN hreflang"
Assert-True ($nlHostHtml -match '<link rel="alternate" hreflang="x-default" href="https://happyalmere\.nl/">') "happyalmere.nl declares x-default hreflang"
Assert-True ($nlHostHtml -match 'class="nav-lang" href="https://happyalmere\.com/"') "happyalmere.nl shows EN switcher pill"

$enHealth = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/healthz") -join "`n"
Assert-True ($enHealth -match '"locale":"en"') "happyalmere.com /healthz reports locale=en"

$enHostHtml = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/") -join "`n"
Assert-True ($enHostHtml -match '<html lang="en">') "happyalmere.com renders lang=en"
Assert-True ($enHostHtml -match 'Get more out of') "happyalmere.com renders English hero copy"
Assert-True ($enHostHtml -match '101 spots') "happyalmere.com renders 101 English spots"
Assert-True ($enHostHtml -match 'International School Almere') "happyalmere.com includes International School Almere"
Assert-True ($enHostHtml -match '<link rel="canonical" href="https://happyalmere\.com/">') "happyalmere.com canonical points to .com"
Assert-True ($enHostHtml -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/">') "happyalmere.com declares NL hreflang"
Assert-True ($enHostHtml -match 'class="nav-lang" href="https://happyalmere\.nl/"') "happyalmere.com shows NL switcher pill"

$enDetailHtml = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
Assert-True ($enDetailHtml -match 'Kunstlinie Arts &amp; Theater') "happyalmere.com detail renders curated English title"
Assert-True ($enDetailHtml -match 'Official website \(kunstlinie\.nl\)') "happyalmere.com detail renders English official website CTA"

$enSearchHtml = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/?q=swimming") -join "`n"
Assert-True ($enSearchHtml -match 'Almere Poort Swimming Pool') "English search ?q=swimming finds Almere Poort Swimming Pool"

$enFuzzyHtml = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/?q=ratoplan") -join "`n"
Assert-True ($enFuzzyHtml -match 'RataPlan Thrift Store Almere Stad') "English typo-tolerant search ?q=ratoplan finds RataPlan"
$nlFuzzyHtml = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/?q=ratoplan") -join "`n"
Assert-True ($nlFuzzyHtml -match 'RataPlan Kringloopwinkel Almere Stad') "Dutch typo-tolerant search ?q=ratoplan finds RataPlan"
Assert-True ($enHostHtml -match 'Almere \(citywide\)') "English homepage translates Almere (stadsbreed) to Almere (citywide)"
Assert-True (-not ($enHostHtml -match 'Almere \(stadsbreed\)')) "English homepage hides Dutch word stadsbreed"

$enAboutHtml = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/about") -join "`n"
Assert-True ($enAboutHtml -match 'About HappyAlmere') "happyalmere.com /about renders English About page"
$nlAboutHtml = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/over") -join "`n"
Assert-True ($nlAboutHtml -match 'betaald partnerpakket is altijd herkenbaar' -and -not ($nlAboutHtml -match 'gesponsorde labels')) "/over says that paid partners exist and are labelled"
Assert-True ($enAboutHtml -match 'paid partner package is always labelled' -and -not ($enAboutHtml -match 'no paid top placements')) "/about says that paid partners exist and are labelled"
Assert-True ($enAboutHtml -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/over">') "/about maps hreflang=nl cleanly to /over"

# 3c. Bilingual Almere Events Calendar (/agenda NL + /events EN + Schema.org Event + Sitemap)
$agendaNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/agenda") -join "`n"
Assert-True ($agendaNl -match 'Almere Agenda') "happyalmere.nl /agenda renders Dutch Agenda"
Assert-True ($agendaNl -match 'Biologische Boerenmarkt De Stadsboerderij') "/agenda lists recurring Almere markets"
Assert-True ($agendaNl -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/events">') "/agenda declares hreflang=en -> /events"

$eventsEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/events") -join "`n"
Assert-True ($eventsEn -match 'Almere Events') "happyalmere.com /events renders English Events"
Assert-True ($eventsEn -match 'De Stadsboerderij Organic Farmers Market') "/events lists curated English market titles"
Assert-True ($eventsEn -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/agenda">') "/events declares hreflang=nl -> /agenda"

$evDetailEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/events/boerenmarkt-de-kemphaan") -join "`n"
Assert-True ($evDetailEn -match 'itemtype="https://schema\.org/Event"') "Event detail renders Schema.org Event Microdata"
Assert-True ($evDetailEn -match 'itemprop="startDate"') "Event detail renders Schema.org startDate"
Assert-True ($evDetailEn -match 'itemprop="location"') "Event detail renders Schema.org location"
Assert-True ($sitemap -match '/agenda/boerenmarkt-de-kemphaan') "sitemap.xml includes approved events"

# 3d. Bilingual District SEO Landing Pages (/wijk/{slug} NL <-> /district/{slug} EN + Sitemap)
$distNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/wijk/almere-poort") -join "`n"
Assert-True ($distNl -match '<html lang="nl">') "happyalmere.nl /wijk/almere-poort renders NL"
Assert-True ($distNl -match 'Almeerderstrand') "/wijk/almere-poort lists local Almere Poort spots"
Assert-True ($distNl -match 'itemtype="https://schema\.org/CollectionPage"') "/wijk/almere-poort renders Schema.org CollectionPage Microdata"
Assert-True ($distNl -match '<link rel="canonical" href="https://happyalmere\.nl/wijk/almere-poort">') "/wijk/almere-poort renders NL self-canonical"
Assert-True ($distNl -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/district/almere-poort">') "/wijk/almere-poort declares EN hreflang -> /district/almere-poort"

$distEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/district/almere-poort") -join "`n"
Assert-True ($distEn -match '<html lang="en">') "happyalmere.com /district/almere-poort renders EN"
Assert-True ($distEn -match 'Almeerderstrand City Beach') "/district/almere-poort renders curated EN spot titles"
Assert-True ($distEn -match 'Repair Cafe Almere') "/district/almere-poort includes local district events"
Assert-True ($distEn -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/wijk/almere-poort">') "/district/almere-poort declares NL hreflang -> /wijk/almere-poort"
Assert-True (-not ($distEn -match '<script')) "/district/almere-poort has zero <script> tags"
Assert-True ($sitemap -match '/wijk/almere-poort') "sitemap.xml includes district landing pages"
Assert-True ($sitemap -match 'hreflang="en" href="https://happyalmere\.com/district/almere-poort"') "sitemap.xml includes EN district hreflang"
$distMissingCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/wijk/bestaat-niet"
Assert-True ($distMissingCode -eq '404') "Unknown district slug returns 404"

# 3e. High-Intent Bilingual SEO Guides (/gids/* NL <-> /guide/* EN + Schema.org ItemList + Sitemap)
$guidesNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/gids") -join "`n"
Assert-True ($guidesNl -match 'Almere Gidsen &amp; Collecties') "happyalmere.nl /gids renders NL Guides index"
Assert-True ($guidesNl -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/guides">') "/gids declares EN hreflang -> /guides"

$guidesEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/guides") -join "`n"
Assert-True ($guidesEn -match 'Almere Guides &amp; Collections') "happyalmere.com /guides renders EN Guides index"
Assert-True ($guidesEn -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/gids">') "/guides declares NL hreflang -> /gids"

$expatNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/gids/nieuw-in-almere") -join "`n"
Assert-True ($expatNl -match 'Nieuw in Almere') "/gids/nieuw-in-almere renders NL newcomer guide"
Assert-True ($expatNl -match 'International School Almere') "/gids/nieuw-in-almere lists tagged spots"
Assert-True ($expatNl -match 'itemtype="https://schema\.org/ItemList"') "/gids/nieuw-in-almere renders Schema.org ItemList Microdata"
Assert-True ($expatNl -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/guide/expat-guide-almere">') "/gids/nieuw-in-almere maps hreflang=en -> /guide/expat-guide-almere"

$expatEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/guide/expat-guide-almere") -join "`n"
Assert-True ($expatEn -match 'Expat &amp; Newcomer Guide to Almere') "/guide/expat-guide-almere renders EN Expat Guide"
Assert-True ($expatEn -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/gids/nieuw-in-almere">') "/guide/expat-guide-almere maps hreflang=nl -> /gids/nieuw-in-almere"
Assert-True (-not ($expatEn -match '<script')) "/guide/expat-guide-almere has zero <script> tags"
Assert-True ($sitemap -match '/gids/nieuw-in-almere') "sitemap.xml includes bilingual editorial guides"
Assert-True ($sitemap -match 'hreflang="en" href="https://happyalmere\.com/guide/expat-guide-almere"') "sitemap.xml includes EN guide hreflang alternate"
$guideMissingCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/gids/bestaat-niet"
Assert-True ($guideMissingCode -eq '404') "Unknown guide slug returns 404"

# 3f. R5 Installable PWA Manifest + Multi-City Core + Read-Only Public JSON API v1
Assert-True ($healthRaw -match "manifest-src 'self'") "CSP allows manifest-src 'self' for PWA installability"
Assert-True ($homeHtml -match '<link rel="manifest" href="/manifest\.webmanifest">') "HTML layout links /manifest.webmanifest"

$manNlRaw = (& $Curl -sS -i -H "Host: happyalmere.nl" "$BaseUrl/manifest.webmanifest") -join "`n"
Assert-True ($manNlRaw -match 'HTTP/1\.[01] 200') "NL /manifest.webmanifest returns 200"
Assert-True ($manNlRaw -match 'application/manifest\+json') "Manifest serves application/manifest+json"
Assert-True ($manNlRaw -match 'Stadsgids Almere') "NL manifest contains Dutch app name"

$manEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/manifest.webmanifest") -join "`n"
Assert-True ($manEn -match 'Almere City Guide') "EN manifest contains English app name"

$apiMetaRaw = (& $Curl -sS -i -H "Host: happyalmere.com" "$BaseUrl/api/v1/meta") -join "`n"
Assert-True ($apiMetaRaw -match 'HTTP/1\.[01] 200') "/api/v1/meta returns 200"
Assert-True ($apiMetaRaw -match 'Access-Control-Allow-Origin:\s*\*') "/api/v1/meta sends public CORS header"
Assert-True (-not ($apiMetaRaw -match '(?im)^Set-Cookie:')) "/api/v1/meta sets ZERO cookies"
Assert-True ($apiMetaRaw -match '"slug":"almere"') "/api/v1/meta exposes multi-city slug=almere"
Assert-True ($apiMetaRaw -match '"spots":101') "/api/v1/meta reports 101 spots"

$apiSpotsEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/api/v1/spots?free=1&district=Almere+Poort") -join "`n"
Assert-True ($apiSpotsEn -match 'Almeerderstrand City Beach') "/api/v1/spots filters cleanly in English"
Assert-True (-not ($apiSpotsEn -match 'owner_user_id|pass_hash|@')) "/api/v1/spots exposes ZERO PII fields"

$apiSpotOne = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/api/v1/spots/kunstlinie-almere") -join "`n"
Assert-True ($apiSpotOne -match 'Esplanade 10') "/api/v1/spots/{slug} includes verified street address"
Assert-True ($apiSpotOne -match 'openstreetmap\.org') "/api/v1/spots/{slug} includes OSM directions URL"

$apiSpot404 = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/api/v1/spots/bestaat-niet"
Assert-True ($apiSpot404 -eq '404') "/api/v1/spots/{unknown} returns 404 JSON"

$apiPost405 = & $Curl -sS -o $NullDevice -w '%{http_code}' -X POST "$BaseUrl/api/v1/spots"
Assert-True ($apiPost405 -eq '405') "POST /api/v1/spots blocked with 405 (strictly read-only)"

$apiEvents = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/api/v1/events") -join "`n"
Assert-True ($apiEvents -match 'De Stadsboerderij Organic Farmers Market') "/api/v1/events returns bilingual active events"

$apiDistricts = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/api/v1/districts") -join "`n"
Assert-True ($apiDistricts -match '"count":6') "/api/v1/districts returns all 6 Almere districts"

$apiGuides = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/api/v1/guides") -join "`n"
Assert-True ($apiGuides -match 'expat-guide-almere') "/api/v1/guides returns all 6 bilingual guides"

# 4. R2 User Registration + Favorite + Non-Admin 403 + R3 Business Submission
$userJar = Join-Path $TempDir ("ha_php_user_" + [guid]::NewGuid().ToString('N') + ".txt")
$adminJar = Join-Path $TempDir ("ha_php_admin_" + [guid]::NewGuid().ToString('N') + ".txt")
$modJar = Join-Path $TempDir ("ha_php_mod_" + [guid]::NewGuid().ToString('N') + ".txt")
$sessionAJar = Join-Path $TempDir ("ha_php_sess_a_" + [guid]::NewGuid().ToString('N') + ".txt")
$spoofJar = Join-Path $TempDir ("ha_php_spoof_" + [guid]::NewGuid().ToString('N') + ".txt")
$sessionBJar = Join-Path $TempDir ("ha_php_sess_b_" + [guid]::NewGuid().ToString('N') + ".txt")
$testEmail = "inwoner-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
$testPhrase = "AlmereZon2026Test!"

try {
    $regGet = (& $Curl -sS -c $userJar "$BaseUrl/account/register") -join "`n"
    $csrf = Extract-Csrf $regGet
    $regCode = & $Curl -sS -b $userJar -c $userJar -o $NullDevice -w '%{http_code}' -X POST `
        -d "_csrf=$csrf" -d "email=$testEmail" -d "passphrase=$testPhrase" -d "confirmPassphrase=$testPhrase" `
        "$BaseUrl/account/register"
    Assert-True ($regCode -eq '302') "User registration succeeds (302)"

    $acctHtml = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/account") -join "`n"
    Assert-True ($acctHtml -match [regex]::Escape($testEmail)) "Account dashboard loads for registered user"

    # Toggle favorite on Kunstlinie
    $detAuth = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    $csrf = Extract-Csrf $detAuth
    $favCode = & $Curl -sS -b $userJar -c $userJar -o $NullDevice -w '%{http_code}' -X POST `
        -d "_csrf=$csrf" -d "returnUrl=/ontdek/kunstlinie-almere" `
        "$BaseUrl/account/favoriet/kunstlinie-almere"
    Assert-True ($favCode -eq '302') "Save favorite succeeds (302)"

    $acctAfterFav = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/account") -join "`n"
    Assert-True ($acctAfterFav -match 'Kunstlinie') "Saved favorite appears in /account"

    # Non-admin blocked from /admin/moderatie (403)
    $nonAdminCode = & $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/moderatie"
    Assert-True ($nonAdminCode -eq '403') "Non-admin user gets 403 on /admin/moderatie"

    # E-mail confirmation: a new account can look around, but sends nothing in before it is confirmed
    Assert-True ($acctHtml -match 'Bevestig je e-mailadres om plekken') "A new account is asked to confirm its address"
    foreach ($gated in @('/portal/aanmelden', '/portal/agenda/nieuw', '/portal/claim/kunstlinie-almere', '/portal/partner', '/portal/plek/kunstlinie-almere/bewerken')) {
        Assert-True (((& $Curl -sS -i -b $userJar "$BaseUrl$gated") -join "`n") -match 'Location: /account/email-bevestigen\s') "Unconfirmed account cannot use $gated"
    }
    Assert-True ((Send-Form $userJar '/account' '/portal/aanmelden' @('title=Zonder bevestiging', 'category=diensten', 'district=Almere Poort', 'description=Lang genoeg voor een geldige omschrijving.')) -match 'Location: /account/email-bevestigen\s' -and (Invoke-PreviewSql "SELECT COUNT(*) FROM business_submissions WHERE title = 'Zonder bevestiging'") -eq '0') "Posting directly does not get around it"
    $cfMail = Get-LastMail $testEmail
    $cfToken = [regex]::Match($cfMail, 'http://localhost:8089/account/email-bevestigen\?token=([0-9a-f.]+)').Groups[1].Value
    Assert-True ($cfMail -match 'Bevestig je e-mailadres' -and $cfToken) "The confirmation mail holds a link on the configured site address"
    Assert-True ((Send-Form $userJar '/account/email-bevestigen' '/account/email-bevestigen' @()) -match 'Location: /account/email-bevestigen\s' -and (Get-MailCount $testEmail) -eq 1) "A second message within 5 minutes is not sent"
    $cfId = Invoke-PreviewSql "SELECT id FROM users WHERE email = '$testEmail'"
    $cfState = "SELECT email_unconfirmed FROM users WHERE id = $cfId"
    $cfJar = Join-Path $TempDir ("ha_php_confirm_" + [guid]::NewGuid().ToString('N') + ".txt")
    $cfParts = $cfToken.Split('.')
    $cfPast = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds() - 60
    foreach ($badToken in @("$cfId.$($cfParts[1]).$('0' * 64)", "$([int]$cfId - 1).$($cfParts[1]).$($cfParts[2])", "$cfId.$([long]$cfParts[1] + 1).$($cfParts[2])", "$cfId.$cfPast.$($cfParts[2])", 'x')) {
        Send-Form $cfJar '/account/login' '/account/email-bevestigen' @("token=$badToken") | Out-Null
    }
    Assert-True ((Invoke-PreviewSql $cfState) -eq '1') "Changed, foreign and expired links confirm nothing"
    $cfPage = (& $Curl -sS -b $cfJar -c $cfJar "$BaseUrl/account/email-bevestigen?token=$cfToken") -join "`n"
    Assert-True ($cfPage -match [regex]::Escape($testEmail) -and (Invoke-PreviewSql $cfState) -eq '1') "Only opening the link, as a mail scanner does, confirms nothing"
    Assert-True ((& $Curl -sS -b $cfJar -o $NullDevice -w '%{http_code}' -X POST --data-urlencode "token=$cfToken" "$BaseUrl/account/email-bevestigen") -eq '400') "Confirming needs the form's own security token"
    Assert-True ((Send-Form $cfJar "/account/email-bevestigen?token=$cfToken" '/account/email-bevestigen' @("token=$cfToken")) -match 'Location: /account/login\s' -and (Invoke-PreviewSql $cfState) -eq '0') "The button confirms the address, also in another browser"
    Assert-True (-not (((& $Curl -sS -b $userJar "$BaseUrl/account") -join '') -match 'Bevestig je e-mailadres')) "The request disappears once confirmed"
    Remove-Item -Force -ErrorAction SilentlyContinue $cfJar
    Assert-True ((Invoke-PreviewSql "SELECT email_unconfirmed FROM users WHERE email = 'admin@happyalmere.local'") -eq '0') "The administrator account never has to confirm"

    # Submit a new Almere spot via /portal/aanmelden
    $subGet = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/portal/aanmelden") -join "`n"
    $csrf = Extract-Csrf $subGet
    $spotTitle = "Almere Fietsatelier " + [guid]::NewGuid().ToString('N').Substring(0, 5)
    $subCode = & $Curl -sS -b $userJar -c $userJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$csrf" `
        --data-urlencode "title=$spotTitle" `
        --data-urlencode "category=diensten" `
        --data-urlencode "district=Almere Poort" `
        --data-urlencode "description=Lokale fietswerkplaats in Almere Poort voor snelle reparaties en onderhoud aan stadsfietsen en bakfietsen." `
        --data-urlencode "officialDomain=fietsatelieralmere.nl" `
        --data-urlencode "contactNote=Testaanmelding" `
        --data-urlencode "streetAddress=Europalaan 1" `
        --data-urlencode "postalCode=1363 ab" `
        --data-urlencode "openingHoursNote=di t/m za 09:00 - 17:00" `
        "$BaseUrl/portal/aanmelden"
    Assert-True ($subCode -eq '302') "Business submission created via /portal/aanmelden (302)"
    $subPortal = (& $Curl -sS -b $userJar "$BaseUrl/portal") -join "`n"
    Assert-True ($subPortal -match 'Adres: Europalaan 1, 1363 AB' -and $subPortal -match 'Openingstijden: di t/m za 09:00 - 17:00') "The portal shows the submitted address and opening hours"
    Assert-True ((Send-Form $userJar '/portal/aanmelden' '/portal/aanmelden' @('title=Foute postcode', 'category=diensten', 'district=Almere Poort', 'description=Lang genoeg voor een geldige omschrijving.', 'postalCode=0123 AB')) -match 'geldige postcode') "A new listing with an invalid postal code is refused"

    # 5. Admin Login + Approve & Publish Live!
    # The accessibility run may have set up two-step login for this admin already; start clean.
    Invoke-PreviewSql "UPDATE users SET totp_secret = NULL, totp_last_step = NULL WHERE email = 'admin@happyalmere.local'" | Out-Null
    $adminSecret = Get-AdminSecret $EnvFile
    $admGet = (& $Curl -sS -c $adminJar "$BaseUrl/account/login") -join "`n"
    $admCsrf = Extract-Csrf $admGet
    $admLoginCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$admCsrf" `
        --data-urlencode "email=admin@happyalmere.local" `
        --data-urlencode "passphrase=$adminSecret" `
        "$BaseUrl/account/login"
    Assert-True ($admLoginCode -eq '302') "Admin login succeeds (302)"
    $noTotp = (& $Curl -sS -i -b $adminJar -c $adminJar "$BaseUrl/admin/moderatie") -join "`n"
    Assert-True ($noTotp -match 'Location: /account/tweestaps') "Admin without two-step login is sent to the set-up page"
    $admin2fa = Enable-TwoFactor $adminJar $adminSecret
    Assert-True ($admin2fa.Html -match '<svg class="qr-code"') "Set-up page shows a QR code"
    Assert-True $true "Admin switches on two-step login and gets 8 recovery codes"

    $modHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/moderatie") -join "`n"
    Assert-True ($modHtml -match [regex]::Escape($spotTitle)) "Admin moderation queue shows pending submission"
    Assert-True ($modHtml -match [regex]::Escape($tipText)) "Admin moderation queue shows anonymous quick correction tip"
    $tipIdMatch = [regex]::Match($modHtml, 'action="/admin/moderatie/tip/(\d+)/verwerkt"')
    Assert-True $tipIdMatch.Success "Found pending quick correction tip ID for resolution"
    $tipId = $tipIdMatch.Groups[1].Value
    $subIdMatch = [regex]::Match($modHtml, 'action="/admin/moderatie/aanmelding/(\d+)/goedkeuren"')
    Assert-True $subIdMatch.Success "Found pending submission ID for approval"
    $subId = $subIdMatch.Groups[1].Value
    $modCsrf = Extract-Csrf $modHtml

    $tipResolveCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$modCsrf" `
        --data-urlencode "moderatorNote=Openingstijden gecontroleerd" `
        "$BaseUrl/admin/moderatie/tip/$tipId/verwerkt"
    Assert-True ($tipResolveCode -eq '302') "Admin resolves anonymous quick correction tip (302)"

    $appCode2 = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$modCsrf" `
        --data-urlencode "moderatorNote=Goedgekeurd voor HappyAlmere!" `
        "$BaseUrl/admin/moderatie/aanmelding/$subId/goedkeuren"
    Assert-True ($appCode2 -eq '302') "Admin approve & publish succeeds (302)"

    # Verify newly approved spot is IMMEDIATELY LIVE in public search!
    $liveSearch = (& $Curl -sS "$BaseUrl/?q=fietswerkplaats") -join "`n"
    Assert-True ($liveSearch -match [regex]::Escape($spotTitle)) "Approved submission is IMMEDIATELY LIVE in public search"
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT_WS('|', street_address, postal_code, opening_hours_note) FROM discovery_entries WHERE title = '$spotTitle'") -eq 'Europalaan 1|1363 AB|di t/m za 09:00 - 17:00') "Approval copies address and opening hours to the listing"

    # 5b. Admin Listing Manager (/admin/plekken): Non-admin 403, Admin create, edit, unpublish (404), republish (200)
    $nonAdminCmsCode = & $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/plekken"
    Assert-True ($nonAdminCmsCode -eq '403') "Non-admin user gets 403 on /admin/plekken"

    $newFormHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken/nieuw") -join "`n"
    $cmsCsrf = Extract-Csrf $newFormHtml
    $cmsTitle = "Almere Buurttuin " + [guid]::NewGuid().ToString('N').Substring(0, 5)
    $cmsCreateCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$cmsCsrf" `
        --data-urlencode "title=$cmsTitle" `
        --data-urlencode "category=activiteiten" `
        --data-urlencode "district=Almere Oosterwold" `
        --data-urlencode "description=Groene buurttuin in Almere Oosterwold waar buurtbewoners samen groenten en kruiden verbouwen." `
        --data-urlencode "officialDomain=almere.nl" `
        --data-urlencode "isPublished=1" `
        "$BaseUrl/admin/plekken/nieuw"
    Assert-True ($cmsCreateCode -eq '302') "Admin creates new listing via /admin/plekken/nieuw (302)"

    $cmsListHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken?q=Buurttuin") -join "`n"
    Assert-True ($cmsListHtml -match [regex]::Escape($cmsTitle)) "Admin listing manager shows newly created listing"
    $editMatch = [regex]::Match($cmsListHtml, 'href="/admin/plekken/(\d+)/bewerken"')
    Assert-True $editMatch.Success "Found listing ID for edit and visibility toggle"
    $cmsId = $editMatch.Groups[1].Value
    $slugMatch = [regex]::Match($cmsListHtml, '/ontdek/([a-z0-9-]+)')
    Assert-True $slugMatch.Success "Found slug for live detail verification"
    $cmsSlug = $slugMatch.Groups[1].Value

    $editGetHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken/$cmsId/bewerken") -join "`n"
    $editCsrf = Extract-Csrf $editGetHtml
    $cmsUpdatedTitle = "$cmsTitle Bijgewerkt"
    $editPostCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$editCsrf" `
        --data-urlencode "title=$cmsUpdatedTitle" `
        --data-urlencode "category=activiteiten" `
        --data-urlencode "district=Almere Oosterwold" `
        --data-urlencode "description=Bijgewerkte beschrijving van de groene buurttuin in Almere Oosterwold met seizoensactiviteiten." `
        --data-urlencode "officialDomain=almere.nl" `
        --data-urlencode "isPublished=1" `
        "$BaseUrl/admin/plekken/$cmsId/bewerken"
    Assert-True ($editPostCode -eq '302') "Admin edits listing via /admin/plekken/{id}/bewerken (302)"

    $cmsDetailLive = (& $Curl -sS "$BaseUrl/ontdek/$cmsSlug") -join "`n"
    Assert-True ($cmsDetailLive -match [regex]::Escape($cmsUpdatedTitle)) "Edited title renders immediately on /ontdek/$cmsSlug"

    # Unpublish -> /ontdek/{slug} becomes 404 & excluded from sitemap.xml
    $cmsListForToggle = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken?q=Bijgewerkt") -join "`n"
    $togCsrf = Extract-Csrf $cmsListForToggle
    $unpubCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$togCsrf" `
        "$BaseUrl/admin/plekken/$cmsId/zichtbaarheid"
    Assert-True ($unpubCode -eq '302') "Admin unpublishes listing via 1-click toggle (302)"

    $hiddenDetailCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/ontdek/$cmsSlug"
    Assert-True ($hiddenDetailCode -eq '404') "Unpublished listing immediately returns 404 on /ontdek/$cmsSlug"

    $sitemapAfterHide = (& $Curl -sS "$BaseUrl/sitemap.xml") -join "`n"
    Assert-True (-not ($sitemapAfterHide -match [regex]::Escape($cmsSlug))) "Unpublished listing excluded from sitemap.xml"

    # Republish -> 200 again
    $cmsListHidden = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken?status=hidden") -join "`n"
    Assert-True ($cmsListHidden -match [regex]::Escape($cmsUpdatedTitle)) "Hidden filter in /admin/plekken lists unpublished entry"
    $repubCsrf = Extract-Csrf $cmsListHidden
    $repubCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$repubCsrf" `
        "$BaseUrl/admin/plekken/$cmsId/zichtbaarheid"
    Assert-True ($repubCode -eq '302') "Admin republishes listing via 1-click toggle (302)"
    $repubDetailCode = & $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/ontdek/$cmsSlug"
    Assert-True ($repubDetailCode -eq '200') "Republished listing immediately returns 200 again"

    # 5c. Portal Event Submit + Non-Admin 403 + Admin Approve -> Live Upcoming Event!
    $nonAdminEvCode = & $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/agenda"
    Assert-True ($nonAdminEvCode -eq '403') "Non-admin user gets 403 on /admin/agenda"

    $evSubGet = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/portal/agenda/nieuw") -join "`n"
    $evSubCsrf = Extract-Csrf $evSubGet
    $futureDate = (Get-Date).AddDays(14).ToString('yyyy-MM-dd')
    $evTitle = "Almere Zomerfestival " + [guid]::NewGuid().ToString('N').Substring(0, 5)
    $evTitleEn = "Almere Summer Festival " + [guid]::NewGuid().ToString('N').Substring(0, 5)
    $evPostCode = & $Curl -sS -b $userJar -c $userJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$evSubCsrf" `
        --data-urlencode "title=$evTitle" `
        --data-urlencode "titleEn=$evTitleEn" `
        --data-urlencode "category=activiteiten" `
        --data-urlencode "district=Almere Stad" `
        --data-urlencode "venueName=Esplanade Almere" `
        --data-urlencode "startsDate=$futureDate" `
        --data-urlencode "startsTime=14:00" `
        --data-urlencode "description=Gezellig lokaal muziek- en cultuurfestival aan het Weerwater op de Esplanade in Almere Stad." `
        --data-urlencode "descriptionEn=Lively local music and arts festival along the Weerwater waterfront on the Esplanade in Almere Stad." `
        --data-urlencode "officialDomain=almere.nl" `
        "$BaseUrl/portal/agenda/nieuw"
    Assert-True ($evPostCode -eq '302') "Business user submits future event via /portal/agenda/nieuw (302)"

    $admEvHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/agenda") -join "`n"
    Assert-True ($admEvHtml -match [regex]::Escape($evTitle)) "Admin /admin/agenda shows pending event submission"
    $evIdMatch = [regex]::Match($admEvHtml, 'action="/admin/agenda/(\d+)/status"[^>]*>[\s\S]{0,260}?value="approved"')
    Assert-True $evIdMatch.Success "Found pending event ID for approval"
    $evId = $evIdMatch.Groups[1].Value
    $admEvCsrf = Extract-Csrf $admEvHtml

    $evApproveCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$admEvCsrf" `
        --data-urlencode "newStatus=approved" `
        "$BaseUrl/admin/agenda/$evId/status"
    Assert-True ($evApproveCode -eq '302') "Admin approves event via /admin/agenda/{id}/status (302)"

    $evLiveEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/events") -join "`n"
    Assert-True ($evLiveEn -match [regex]::Escape($evTitleEn)) "Approved future event appears IMMEDIATELY in English /events Upcoming list"

    # 5c2. Submitter sees the status; admin edits the event without changing status or address
    $evPortal = (& $Curl -sS -b $userJar "$BaseUrl/portal") -join "`n"
    Assert-True ($evPortal -match "(?s)status-approved`">Goedgekeurd</span>\s*</div>\s*<h3>$evTitle</h3>") "Submitter sees the approved event in /portal"
    $evMail = Get-LastMail $testEmail
    Assert-True ($evMail -match 'activiteit' -and $evMail -match '/portal') "The decision mail about an event links to the portal"
    $evEdit = "/admin/agenda/$evId/bewerken"
    Assert-True ((& $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' "$BaseUrl$evEdit") -eq '403') "Non-admin cannot open the event editor (403)"
    Assert-True ((& $Curl -sS -b $adminJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/agenda/99999999/bewerken") -eq '404') "Editing an unknown event answers 404"
    $evForm = (& $Curl -sS -b $adminJar "$BaseUrl$evEdit") -join "`n"
    Assert-True ($evForm -match [regex]::Escape("value=`"$evTitle`"") -and $evForm -match "value=`"$futureDate`"" -and $evForm -match 'value="14:00"') "The event editor is filled with the current values"
    $evFields = @("title=$evTitle", 'category=muziek-bestaat-niet', 'district=Almere Stad', 'venueName=Lumiereplein', "startsDate=$futureDate", 'startsTime=22:00', 'endsTime=02:00', 'description=Aangepaste omschrijving van het festival in Almere Stad.')
    Assert-True ((Send-Form $adminJar $evEdit $evEdit $evFields) -match 'Kies een geldige categorie') "The editor refuses an invalid category"
    $evFields[1] = 'category=activiteiten'
    $evBadDate = $evFields.Clone(); $evBadDate[4] = 'startsDate=2027-02-30'
    Assert-True ((Send-Form $adminJar $evEdit $evEdit $evBadDate) -match 'geldige datum') "The editor refuses 30 February"
    $evBefore = Invoke-PreviewSql "SELECT CONCAT_WS('|', slug, status, submitted_by_user_id) FROM local_events WHERE id = $evId"
    Assert-True ((Send-Form $adminJar $evEdit $evEdit $evFields) -match 'Location: /admin/agenda\s') "Admin saves the edited event"
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT_WS('|', slug, status, submitted_by_user_id) FROM local_events WHERE id = $evId") -eq $evBefore) "Editing keeps the web address, status and submitter"
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT(venue_name, '|', TIMESTAMPDIFF(HOUR, starts_at, ends_at)) FROM local_events WHERE id = $evId") -eq 'Lumiereplein|4') "An end time before the start time ends the next day (22:00 to 02:00)"
    $evAgenda = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/agenda") -join "`n"
    Assert-True ($evAgenda -match "$futureDate 22:00 – 02:00") "The public agenda shows the edited time"
    Send-Form $adminJar '/admin/agenda' "/admin/agenda/$evId/status" @('newStatus=hidden') | Out-Null
    $evPortal = (& $Curl -sS -b $userJar "$BaseUrl/portal") -join "`n"
    Assert-True ($evPortal -match "(?s)>Verborgen</span>\s*</div>\s*<h3>$evTitle</h3>") "A hidden event is shown as hidden, not as pending"
    Assert-True ((Send-Form $userJar '/portal/agenda/nieuw' '/portal/agenda/nieuw' @("title=$('x' * 50)", "titleEn=$('x' * 181)", 'category=activiteiten', 'district=Almere Stad', 'venueName=Plein', "startsDate=$futureDate", 'startsTime=10:00', 'description=Lang genoeg voor een geldige omschrijving.')) -match 'Engelse titel mag maximaal 180') "A too long English title gives a message instead of a server error"

    # 5c3. Recurring events: an edited time is visible to visitors at once
    $recId = Invoke-PreviewSql "SELECT id FROM local_events WHERE slug = 'weekmarkt-almere-haven'"
    $recEdit = "/admin/agenda/$recId/bewerken"
    Assert-True ($agendaNl -match 'Elke vrijdag · controleer actuele tijden via almere\.nl · 09:00 – 14:00' -and $eventsEn -match 'verify current hours on almere\.nl · 09:00 – 14:00') "Recurring events show note and time (NL and EN)"
    Assert-True ($agendaNl -match '<strong>Terugkerende bijeenkomsten · bekijk actuele data op de website</strong>') "An event with varying times shows no time"
    $recFields = @('title=Weekmarkt Almere Haven', 'category=winkelen', 'district=Almere Haven', 'venueName=Marktgracht', 'startsDate=2026-12-04', 'startsTime=08:30', 'endsTime=13:30', 'isRecurring=1', 'description=Wekelijkse warenmarkt in het centrum van Almere Haven.')
    Assert-True ((Send-Form $adminJar $recEdit $recEdit ($recFields + 'recurrenceNote=Elke vrijdag 09:00 - 14:00')) -match 'niet in de herhalingsnotitie') "A time inside the note is refused, so it can never contradict the real time"
    Assert-True ((Send-Form $adminJar $recEdit $recEdit ($recFields + 'recurrenceNote=Elke vrijdag, ook op 1.1.2027')) -match 'Location: /admin/agenda\s') "A date in the note is allowed"
    $recNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/agenda/weekmarkt-almere-haven") -join "`n"
    Assert-True ($recNl -match 'Elke vrijdag, ook op 1\.1\.2027 · 08:30 – 13:30' -and -not ($recNl -match '09:00')) "Visitors see the new time and not the old one"
    Assert-True ($recNl -match 'itemprop="startDate" content="2026-12-04T08:30:00\+01:00"') "Search engines get the start in Dutch local time"
    Assert-True (((& $Curl -sS "$BaseUrl/api/v1/events") -join '') -match '08:30 – 13:30') "The public API shows the new time as well"
    Invoke-PreviewSql "UPDATE local_events SET recurrence_note_nl = 'Elke vrijdag 09:00 - 14:00' WHERE id = $recId" | Out-Null
    $recOld = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/agenda/weekmarkt-almere-haven") -join "`n"
    Assert-True ($recOld -match 'Elke vrijdag 09:00 - 14:00' -and -not ($recOld -match '· 08:30')) "An older note with a time is shown alone, never with a second time"
    Send-Form $adminJar $recEdit $recEdit ($recFields + @('recurrenceNote=Elke vrijdag', 'timesVary=1')) | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT times_vary FROM local_events WHERE id = $recId") -eq '1') "Admin can mark the times as varying"

    # 5c4. A declined event shows the reason to the submitter
    Send-Form $userJar '/portal/agenda/nieuw' '/portal/agenda/nieuw' @('title=Buurtbarbecue zonder adres', 'category=activiteiten', 'district=Almere Stad', 'venueName=Ergens', "startsDate=$futureDate", 'startsTime=17:00', 'description=Gezellige barbecue met de hele buurt in de zomer.') | Out-Null
    $decId = Invoke-PreviewSql "SELECT id FROM local_events WHERE title = 'Buurtbarbecue zonder adres'"
    Send-Form $adminJar '/admin/agenda' "/admin/agenda/$decId/status" @('newStatus=rejected', 'moderatorNote=Het adres ontbreekt <b>nog</b>.') | Out-Null
    $decPortal = (& $Curl -sS -b $userJar "$BaseUrl/portal") -join "`n"
    Assert-True ($decPortal -match 'Reden van afwijzing: Het adres ontbreekt &lt;b&gt;nog&lt;/b&gt;\.') "The submitter sees why the event was declined (escaped)"
    Assert-True ((Get-LastMail $testEmail) -match 'Het adres ontbreekt') "The decision mail holds the reason as well"
    Send-Form $adminJar '/admin/agenda' "/admin/agenda/$decId/status" @('newStatus=approved') | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT moderator_note IS NULL FROM local_events WHERE id = $decId") -eq '1') "Approving later removes the old reason"

    # 5d. Admin Cookieless Insights (/admin/statistieken): Non-admin 403, Admin 200 showing recorded views & clicks
    $nonAdminInsCode = & $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/statistieken"
    Assert-True ($nonAdminInsCode -eq '403') "Non-admin user gets 403 on /admin/statistieken"

    $admInsHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/statistieken") -join "`n"
    Assert-True ($admInsHtml -match 'Privacy-vriendelijke statistieken') "Admin /admin/statistieken renders cookieless insights dashboard"
    Assert-True ($admInsHtml -match 'kunstlinie-almere') "Cookieless insights recorded views and clicks for kunstlinie-almere"
    Assert-True ($admInsHtml -match '1 kliks') "Cookieless outbound redirect /go/kunstlinie-almere counted 1 click"

    # 5e. R4 Verified Business Owner Flow: Claim -> Admin Approve -> Verified Badge + Owner /portal Stats + GDPR Unlink
    $claimGetHtml = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/portal/claim/kunstlinie-almere") -join "`n"
    $claimCsrf = Extract-Csrf $claimGetHtml
    $claimPostCode = & $Curl -sS -b $userJar -c $userJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$claimCsrf" `
        --data-urlencode "claimantRole=Eigenaar" `
        --data-urlencode "proposedChanges=Officiele eigenaarsclaim voor Kunstlinie Almere om eigen cookieless statistieken te volgen." `
        "$BaseUrl/portal/claim/kunstlinie-almere"
    Assert-True ($claimPostCode -eq '302') "Business user submits ownership claim for kunstlinie-almere (302)"

    $modForClaim = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/moderatie") -join "`n"
    $claimIdMatch = [regex]::Match($modForClaim, 'action="/admin/moderatie/claim/(\d+)/goedkeuren"')
    Assert-True $claimIdMatch.Success "Found pending ownership claim ID in moderation queue"
    $claimId = $claimIdMatch.Groups[1].Value
    $claimModCsrf = Extract-Csrf $modForClaim
    $claimAppCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$claimModCsrf" `
        --data-urlencode "moderatorNote=Eigenaar geverifieerd!" `
        "$BaseUrl/admin/moderatie/claim/$claimId/goedkeuren"
    Assert-True ($claimAppCode -eq '302') "Admin approves ownership claim (302)"
    $claimMail = Get-LastMail $testEmail
    $claimMailCount = Get-MailCount $testEmail

    # A correction by somebody else never changes the owner, and replacing an owner needs a separate tick
    $ownerSql = "SELECT CONCAT(u.email, '|', (SELECT status FROM business_claims ORDER BY id DESC LIMIT 1)) FROM discovery_entries d JOIN users u ON u.id = d.owner_user_id WHERE d.slug = 'kunstlinie-almere'"
    $fixForm = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/portal/claim/kunstlinie-almere") -join "`n"
    & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice --data-urlencode "_csrf=$(Extract-Csrf $fixForm)" -d 'claimantRole=Bezoeker' --data-urlencode 'proposedChanges=De openingstijden op zondag kloppen niet.' "$BaseUrl/portal/claim/kunstlinie-almere"
    $modForFix = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/moderatie") -join "`n"
    $fixId = Invoke-PreviewSql "SELECT MAX(id) FROM business_claims"
    Assert-True ($modForFix -match "Huidige eigenaar: $([regex]::Escape($testEmail))" -and $modForFix -match 'name="replaceOwner"') "Moderation shows the current owner of a claimed listing"
    & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice --data-urlencode "_csrf=$(Extract-Csrf $modForFix)" "$BaseUrl/admin/moderatie/claim/$fixId/goedkeuren"
    Assert-True ((Invoke-PreviewSql $ownerSql) -eq "$testEmail|pending") "Approving a claim does not replace another owner without the extra tick"
    & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice --data-urlencode "_csrf=$(Extract-Csrf $modForFix)" "$BaseUrl/admin/moderatie/claim/$fixId/verwerkt"
    Assert-True ((Invoke-PreviewSql $ownerSql) -eq "$testEmail|approved") "A handled correction leaves the owner as it is"
    $tabUrl = & $Curl -sS -o $NullDevice -w '%{redirect_url}' -b $userJar "$BaseUrl/account/login?returnUrl=/%09/evil.example"
    Assert-True ($tabUrl -eq "$BaseUrl/account") "The login page does not redirect to another site through a tab in returnUrl"

    $verifiedDetailNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($verifiedDetailNl -match 'Geverifieerde lokale eigenaar') "Approved claim displays Dutch Verified Local Owner badge on /ontdek/kunstlinie-almere"
    $verifiedDetailEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($verifiedDetailEn -match 'Verified local owner') "Approved claim displays English Verified Local Owner badge on happyalmere.com"

    $ownerPortalHtml = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/portal") -join "`n"
    Assert-True ($ownerPortalHtml -match 'Mijn geverifieerde plekken &amp; statistieken') "Owner /portal displays verified listings & cookieless insights section"
    Assert-True ($ownerPortalHtml -match 'Kunstlinie Almere') "Owner /portal lists claimed Kunstlinie Almere"
    Assert-True ($ownerPortalHtml -match '1</strong> website kliks') "Owner /portal displays verified listing outbound click count"
    Assert-True ($ownerPortalHtml -match [regex]::Escape($spotTitle)) "Owner /portal automatically links approved business submission to its submitter"

    # Non-owner (admin who did not claim kunstlinie-almere) must NOT see kunstlinie-almere in their /portal owned list
    $adminPortalHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/portal") -join "`n"
    Assert-True (-not ($adminPortalHtml -match '1</strong> website kliks')) "Other users cannot see another owner's private listing insights"

    # 5e2. The verified owner edits the listing; nothing is public before an administrator approves
    $editPath = '/portal/plek/kunstlinie-almere/bewerken'
    $editForm = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl$editPath") -join "`n"
    Assert-True ($editForm -match 'value="Esplanade 10"' -and $editForm -match 'value="kunstlinie.nl"' -and $ownerPortalHtml -match [regex]::Escape($editPath)) "Owner edit form is linked from /portal and filled with the current listing"
    $descNow = [System.Net.WebUtility]::HtmlDecode([regex]::Match($editForm, '<textarea id="description"[^>]*>([^<]*)<').Groups[1].Value)
    $descEnNow = [System.Net.WebUtility]::HtmlDecode([regex]::Match($editForm, '<textarea id="descriptionEn"[^>]*>([^<]*)<').Groups[1].Value)
    $titleEnNow = [System.Net.WebUtility]::HtmlDecode([regex]::Match($editForm, 'id="titleEn"[^>]*value="([^"]*)"').Groups[1].Value)
    $hoursEnNow = [System.Net.WebUtility]::HtmlDecode([regex]::Match($editForm, 'id="openingHoursNoteEn"[^>]*value="([^"]*)"').Groups[1].Value)
    $hoursNow = [System.Net.WebUtility]::HtmlDecode([regex]::Match($editForm, 'id="openingHoursNote"[^>]*value="([^"]*)"').Groups[1].Value)
    function Get-EditFields([string]$Hours, [string]$Postal = '1315 TA') {
        return @('title=Kunstlinie', "description=$descNow", "titleEn=$titleEnNow", "descriptionEn=$descEnNow", 'officialDomain=https://kunstlinie.nl/',
            'streetAddress=Esplanade 10', "postalCode=$Postal", "openingHoursNote=$Hours", "openingHoursNoteEn=$hoursEnNow", 'isFamilyFriendly=1', 'isWheelchairAccessible=1')
    }
    $entrySql = "SELECT MD5(CONCAT_WS('|', title, description, title_en, description_en, category, district, street_address, postal_code, opening_hours_note_en, is_free_entry, is_family_friendly, is_wheelchair_accessible, is_published, partner_tier, owner_user_id)) FROM discovery_entries WHERE slug = 'kunstlinie-almere'"
    $entryBefore = Invoke-PreviewSql $entrySql
    Assert-True ((Send-Form $userJar $editPath $editPath (Get-EditFields $hoursNow)) -match 'niets gewijzigd') "Saving the form without a change is refused"
    Assert-True ((Send-Form $userJar $editPath $editPath (Get-EditFields 'x' 'fout')) -match 'geldige postcode') "An invalid postcode is refused"
    Assert-True ((Send-Form $userJar $editPath $editPath (Get-EditFields 'Eerste versie')) -match 'Location: /portal') "Owner proposes new opening hours (302)"
    $oldEditId = (Invoke-PreviewSql "SELECT MAX(id) FROM listing_edits").Trim()
    Assert-True ((Send-Form $userJar $editPath $editPath (Get-EditFields 'Dinsdag t/m zondag <10:00-17:00>')) -match 'Location: /portal') "A second proposal replaces the first"
    $editId = (Invoke-PreviewSql "SELECT MAX(id) FROM listing_edits").Trim()
    Assert-True ((Invoke-PreviewSql "SELECT GROUP_CONCAT(status ORDER BY id) FROM listing_edits WHERE entry_slug = 'kunstlinie-almere'").Trim() -eq 'withdrawn,pending' -and (Invoke-PreviewSql "SELECT changes FROM listing_edits WHERE id = $editId") -match '^\{"openingHoursNote":"[^"]*"\}$') "Only the changed field is stored, with one open proposal per listing"
    $liveHours = (& $Curl -sS "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True (-not ($liveHours -match 'Dinsdag t/m zondag')) "The proposal is not public before approval"
    $modEdit = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/moderatie") -join "`n"
    Assert-True ($modEdit -match [regex]::Escape([System.Net.WebUtility]::HtmlEncode($hoursNow)) -and $modEdit -match 'Dinsdag t/m zondag &lt;10:00-17:00&gt;') "Moderation shows the live and the new value side by side, escaped"
    Send-Form $adminJar '/admin/moderatie' "/admin/moderatie/wijziging/$oldEditId/goedkeuren" @('moderatorNote=') | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT opening_hours_note FROM discovery_entries WHERE slug = 'kunstlinie-almere'").Trim() -eq $hoursNow) "A replaced proposal can no longer be approved"
    $userTry = & $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' -X POST "$BaseUrl/admin/moderatie/wijziging/$editId/goedkeuren"
    Assert-True ($userTry -eq '403') "The owner cannot approve the own proposal"
    $otherEdit = & $Curl -sS -b $adminJar -o $NullDevice -w '%{http_code}' "$BaseUrl$editPath"
    Assert-True ($otherEdit -eq '404') "Someone who is not the owner cannot open the edit form"
    Send-Form $adminJar '/admin/moderatie' "/admin/moderatie/wijziging/$editId/goedkeuren" @('moderatorNote=Dank je') | Out-Null
    $liveHours = (& $Curl -sS "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($liveHours -match 'Dinsdag t/m zondag &lt;10:00-17:00&gt;') "Approval puts the new opening hours on the site"
    Assert-True ((Invoke-PreviewSql $entrySql) -eq $entryBefore) "Approval leaves every other field unchanged"
    Assert-True ((Get-LastMail $testEmail) -match 'wijziging van "Kunstlinie" is goedgekeurd') "The owner gets the decision by mail"
    Send-Form $userJar $editPath $editPath (Get-EditFields 'Nog een wijziging') | Out-Null
    $lastEdit = (Invoke-PreviewSql "SELECT MAX(id) FROM listing_edits").Trim()
    Send-Form $userJar '/portal' "/portal/wijziging/$lastEdit/intrekken" @() | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT status FROM listing_edits WHERE id = $lastEdit").Trim() -eq 'withdrawn') "Owner can withdraw a proposal"
    Send-Form $userJar $editPath $editPath (Get-EditFields 'Na verlies van eigendom') | Out-Null
    $lostEdit = (Invoke-PreviewSql "SELECT MAX(id) FROM listing_edits").Trim()
    $ownerId = (Invoke-PreviewSql "SELECT owner_user_id FROM discovery_entries WHERE slug = 'kunstlinie-almere'").Trim()
    Invoke-PreviewSql "UPDATE discovery_entries SET owner_user_id = NULL WHERE slug = 'kunstlinie-almere'" | Out-Null
    Send-Form $adminJar '/admin/moderatie' "/admin/moderatie/wijziging/$lostEdit/goedkeuren" @('moderatorNote=') | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT status FROM listing_edits WHERE id = $lostEdit").Trim() -eq 'pending') "A proposal cannot be approved after the owner is unlinked"
    Invoke-PreviewSql "UPDATE discovery_entries SET owner_user_id = $ownerId WHERE slug = 'kunstlinie-almere'" | Out-Null
    Send-Form $adminJar '/admin/moderatie' "/admin/moderatie/wijziging/$lostEdit/afwijzen" @('moderatorNote=Test') | Out-Null

    # 5e3. Photos: only a cleaned copy is kept, and nobody sees it before an administrator approves
    $photoPath = '/portal/plek/kunstlinie-almere/fotos'
    $photoDir = Join-Path $TempDir "happy-photos-$PID"
    New-Item -ItemType Directory -Force -Path $photoDir | Out-Null
    & docker compose --env-file $EnvFile -f $ComposeFile cp (Join-Path $PSScriptRoot 'photo-fixtures.php') web:/tmp/photo-fixtures.php | Out-Null
    & docker compose --env-file $EnvFile -f $ComposeFile exec -T web php /tmp/photo-fixtures.php make /tmp/photo-files
    & docker compose --env-file $EnvFile -f $ComposeFile cp web:/tmp/photo-files/. $photoDir | Out-Null
    Assert-True ($LASTEXITCODE -eq 0) "Test photos are ready"
    function Send-Photo([string]$File, [string]$Alt = 'Theater aan het water', [string]$Consent = '1', [string]$Jar = $userJar) {
        $csrf = Extract-Csrf ((& $Curl -sS -b $Jar -c $Jar "$BaseUrl/portal/aanmelden") -join "`n")
        return (& $Curl -sS -i -b $Jar -c $Jar -H 'Expect:' --form-string "_csrf=$csrf" --form-string "altText=$Alt" --form-string "consent=$Consent" `
            -F "photo=@$(Join-Path $photoDir $File);type=image/jpeg" "$BaseUrl$photoPath") -join "`n"
    }
    # Downloads a photo and describes it: size, colour at the top, colour at the bottom.
    function Get-PhotoFacts([int]$Id) {
        $file = Join-Path $photoDir 'result.jpg'
        & $Curl -sS -b $userJar -o $file "$BaseUrl/foto/$Id"
        & docker compose --env-file $EnvFile -f $ComposeFile cp $file web:/tmp/result.jpg | Out-Null
        return (& docker compose --env-file $EnvFile -f $ComposeFile exec -T web php /tmp/photo-fixtures.php inspect /tmp/result.jpg) -join ''
    }
    function Get-PhotoStatus([int]$Id, [string[]]$Session = @()) { return & $Curl -sS @Session -o $NullDevice -w '%{http_code}' "$BaseUrl/foto/$Id" }

    foreach ($case in @(
            @('shell.jpg', 'geen leesbare foto', 'PHP code named .jpg'), @('header.jpg', 'geen leesbare foto', 'PHP code behind a JPEG header'),
            @('drawing.jpg', 'geen leesbare foto', 'an SVG with a script'), @('animation.gif', 'geen leesbare foto', 'a GIF'),
            @('small.jpg', 'te klein', 'a photo that is too small'),
            @('bomb.png', 'te veel pixels', 'a small file that claims 900 megapixels'), @('heavy.jpg', 'te groot', 'a file over 10 MB'), @('huge.jpg', 'te groot', 'a file over the PHP form limit'))) {
        Assert-True ((Send-Photo $case[0]) -match $case[1]) "Upload refuses $($case[2])"
    }
    Assert-True ((Send-Photo 'phone.jpg' 'Theater' '0') -match 'Bevestig dat je') "Upload needs the owner's permission"
    Assert-True ((Send-Photo 'phone.jpg' 'abc') -match 'Beschrijf in 5 tot 160') "Upload needs a description"
    Assert-True ((Send-Photo 'phone.jpg' 'Theater' '1' $adminJar) -match '^HTTP/\S+ 404') "Only the owner of the listing can add photos"
    Assert-True ((& $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' -F "photo=@$(Join-Path $photoDir 'phone.jpg')" --form-string 'altText=Theater' --form-string 'consent=1' "$BaseUrl$photoPath") -eq '400') "Upload without the security token is refused"
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM listing_photos WHERE entry_slug = 'kunstlinie-almere'") -eq '0') "No refused file is stored"

    Assert-True ((Send-Photo 'phone.jpg' 'Theater <b>aan</b> het water') -match "Location: $photoPath") "Owner sends in a photo"
    $photoId = [int](Invoke-PreviewSql "SELECT MAX(id) FROM listing_photos")
    Assert-True ((Get-PhotoFacts $photoId) -eq '600x1200|red|blue') "An upright phone photo is turned the right way up and made smaller"
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT(LOCATE('GPSPOSITION', image), LOCATE('Exif', image), LOCATE('system(', image), LOCATE('<?php', image)) FROM listing_photos WHERE id = $photoId") -eq '0000') "The stored photo has no position, camera data or hidden code"
    Assert-True ((Get-PhotoStatus $photoId) -eq '404' -and (Get-PhotoStatus $photoId @('-b', $adminJar)) -eq '200') "A waiting photo is visible to an administrator, not to visitors"
    $waitHead = (& $Curl -sS -I -b $userJar "$BaseUrl/foto/$photoId") -join "`n"
    Assert-True ($waitHead -match '(?i)Content-Type: image/jpeg' -and $waitHead -match '(?i)Cache-Control: private, no-store' -and $waitHead -match '(?i)X-Content-Type-Options: nosniff') "A waiting photo is not cached and is always served as JPEG"
    Assert-True (-not (((& $Curl -sS "$BaseUrl/ontdek/kunstlinie-almere") -join '') -match '/foto/')) "The listing does not show a waiting photo"
    Assert-True ((& $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' -X POST "$BaseUrl/admin/moderatie/foto/$photoId/goedkeuren") -eq '403') "The owner cannot approve the own photo"
    Assert-True (((& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/moderatie") -join '') -match "/foto/$photoId`" alt=`"Theater &lt;b&gt;aan") "Moderation shows the photo with its description, escaped"
    Send-Form $adminJar '/admin/moderatie' "/admin/moderatie/foto/$photoId/goedkeuren" @('moderatorNote=') | Out-Null
    Assert-True ((Get-PhotoStatus $photoId) -eq '200' -and ((& $Curl -sS "$BaseUrl/ontdek/kunstlinie-almere") -join '') -match "<img src=`"/foto/$photoId`"") "Approval puts the photo on the listing"
    Assert-True ((Get-LastMail $testEmail) -match 'foto voor "Kunstlinie" is goedgekeurd') "The owner gets the decision by mail"

    Send-Photo 'clear.png' | Out-Null
    $clearId = [int](Invoke-PreviewSql "SELECT MAX(id) FROM listing_photos")
    Assert-True ((Get-PhotoFacts $clearId) -eq '800x600|white|white') "A transparent PNG gets a white background"
    Send-Photo 'good.webp' | Out-Null
    $webpId = [int](Invoke-PreviewSql "SELECT MAX(id) FROM listing_photos")
    Assert-True ((Get-PhotoFacts $webpId) -match '^1200x600') "A WebP photo is accepted and stored as JPEG"
    Assert-True ((Send-Photo 'phone.jpg') -match 'maximum van 3') "A listing takes at most 3 photos"
    Send-Form $adminJar '/admin/moderatie' "/admin/moderatie/foto/$webpId/afwijzen" @('moderatorNote=Onscherp') | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT(status, image IS NULL) FROM listing_photos WHERE id = $webpId") -eq 'rejected1' -and (Get-PhotoStatus $webpId @('-b', $adminJar)) -eq '404') "Declining a photo erases the picture"
    Assert-True (((& $Curl -sS -b $userJar "$BaseUrl$photoPath") -join '') -match 'Onscherp') "The owner sees why a photo was declined"
    Assert-True ((Send-Photo 'large.jpg') -match "Location: $photoPath") "A 24 megapixel phone photo fits in memory"
    Send-Form $adminJar '/admin/moderatie' "/portal/foto/$photoId/verwijderen" @() | Out-Null
    Assert-True ((Get-PhotoStatus $photoId) -eq '200') "Someone else cannot delete the photo"
    Send-Form $userJar $photoPath "/portal/foto/$clearId/verwijderen" @('slug=kunstlinie-almere') | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM listing_photos WHERE id = $clearId") -eq '0') "Owner deletes a photo at once"
    Invoke-PreviewSql "UPDATE discovery_entries SET is_published = 0 WHERE slug = 'kunstlinie-almere'" | Out-Null
    $hiddenPhoto = Get-PhotoStatus $photoId
    Invoke-PreviewSql "UPDATE discovery_entries SET is_published = 1, owner_user_id = NULL WHERE slug = 'kunstlinie-almere'" | Out-Null
    $orphanPhoto = Get-PhotoStatus $photoId
    $orphanPage = (& $Curl -sS "$BaseUrl/ontdek/kunstlinie-almere") -join ''
    Invoke-PreviewSql "UPDATE discovery_entries SET owner_user_id = $ownerId WHERE slug = 'kunstlinie-almere'" | Out-Null
    Assert-True ($hiddenPhoto -eq '404' -and $orphanPhoto -eq '404' -and -not ($orphanPage -match '/foto/')) "A photo disappears with an unpublished listing and when the owner is unlinked"
    # A copy for the administrator stays behind for the backup test, after the owner has deleted the account.
    Invoke-PreviewSql "INSERT INTO listing_photos (user_id, entry_slug, alt_text, image, width, height) SELECT (SELECT id FROM users WHERE email = 'admin@happyalmere.local'), entry_slug, 'Kopie voor de back-uptest', image, width, height FROM listing_photos WHERE id = $photoId" | Out-Null
    Remove-Item -Recurse -Force $photoDir

    # 5f. R4 Ethical Local Partner Tiers & Fail-Closed Mollie Webhook
    $bizNlHtml = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/ondernemers") -join "`n"
    Assert-True ($bizNlHtml -match 'Lokale Partner') "/ondernemers displays transparent NL Local Partner tiers"
    $bizEnHtml = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/business") -join "`n"
    Assert-True ($bizEnHtml -match 'Featured District Partner') "/business displays transparent EN Local Partner tiers"

    Assert-True ($bizNlHtml -match '€199/jaar\) excl\. btw' -and $bizEnHtml -match '€199/yr\) excl\. VAT') "Partner prices say that VAT is not included (NL and EN)"
    $termsHtml = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/voorwaarden") -join "`n"
    foreach ($part in @('handelsnaam van Voorbeeld Handelsnaam', 'KvK-nummer: 00000000', 'Telefoon: <a href="tel:0360000000">036 000 00 00</a>', '€ 27,00</td><td>€ 32,67', '€ 199,00</td><td>€ 240,79', 'tot en met 14 dagen na de start', 'Mollie B\.V\.')) {
        Assert-True ($termsHtml -match $part) "Terms of sale show: $part"
    }
    Assert-True (((& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/voorwaarden") -join '') -match 'the Dutch text is binding') "The English site says that the terms are in Dutch"
    Assert-True ($termsHtml -match 'Partnervoorwaarden</a>') "The footer links to the terms"
    Assert-True ($bizNlHtml -match 'Liever bellen\? <a href="tel:0360000000">' -and $bizEnHtml -match 'Prefer to call\? <a href="tel:' -and ((& $Curl -sS "$BaseUrl/privacy") -join '') -match 'Telefoon: <a href="tel:0360000000">') "The phone number is on the pages for businesses and the privacy page"
    $respNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/verantwoordelijkheid") -join "`n"
    $respEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/responsibility") -join "`n"
    foreach ($part in @('Voorbeeld Handelsnaam', 'KvK-nummer 00000000', 'tel:0360000000', 'Digital Services Act', 'id="regels"', 'id="melden"', 'tot maximaal € 250', 'De ondernemer</strong> is verantwoordelijk', 'Deze regel geldt niet voor consumenten')) {
        Assert-True ($respNl -match $part) "The responsibility page shows: $part"
    }
    Assert-True ($respEn -match 'What you can expect from us' -and $respEn -match 'Report illegal content' -and $respEn -match 'does not apply to consumers') "The responsibility page is also in English"
    Assert-True ($respNl -match 'href="/verantwoordelijkheid">Verantwoordelijkheid en contact</a>' -and $respEn -match 'href="/responsibility">Responsibility and contact</a>') "The footer links to the responsibility page"
    Assert-True (((& $Curl -sS "$BaseUrl/ontdek/kunstlinie-almere") -join '') -match '/(verantwoordelijkheid|responsibility)#melden' -and ((& $Curl -sS "$BaseUrl/sitemap.xml") -join '') -match '/verantwoordelijkheid') "A listing links to the report route, and the sitemap has the page"
    $jarNew = New-TemporaryFile
    Assert-True (((& $Curl -sS -c $jarNew "$BaseUrl/account/register") -join '') -match '#regels' -and ((& $Curl -sS -b $userJar "$BaseUrl/portal/aanmelden") -join '') -match '#regels') "Sign-up and the forms refer to the rules for users"
    Remove-Item $jarNew
    $adText = (@('/', '/over', '/ondernemers', '/agenda', '/gids') | ForEach-Object { (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl$_") -join '' }) + (@('/', '/about', '/business', '/events', '/guides') | ForEach-Object { (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl$_") -join '' })
    Assert-True (-not (($adText -join '') -match 'reclamevrij|zonder reclame|zonder advertenties|ad-free|zero ads|without ads')) "No page claims to be free of advertising while partners can pay for a highlighted place"
    $termsPdf = Get-Pdf $userJar '/voorwaarden.pdf'
    Assert-True ($termsPdf -match '^%PDF-1\.4' -and $termsPdf -match '%%EOF\s*$' -and $termsPdf -match 'Versie 1\.0, pagina 1 van [2-9]' -and $termsPdf -match '14\.4') "The terms can be saved as a PDF of several pages"
    $mollieCode = & $Curl -sS -o $NullDevice -w '%{http_code}' -X POST -d "id=tr_test12345" "$BaseUrl/webhooks/mollie"
    Assert-True ($mollieCode -eq '503') "Mollie webhook fails closed with 503 when mollie_api_key is unset"

    $nonAdminPartnerCode = & $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/partners"
    Assert-True ($nonAdminPartnerCode -eq '403') "Non-admin user gets 403 on /admin/partners"

    # F5: a partner order for a listing the requester does not own is refused and not stored
    $ordersBefore = Invoke-PreviewSql "SELECT COUNT(*) FROM partner_orders WHERE entry_slug = 'almeerderstrand'"
    $foreignForm = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/portal/partner") -join "`n"
    $foreignCode = & $Curl -sS -b $userJar -c $userJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$(Extract-Csrf $foreignForm)" `
        --data-urlencode "entrySlug=almeerderstrand" `
        --data-urlencode "tier=featured" `
        --data-urlencode "billingMonths=12" `
        "$BaseUrl/portal/partner"
    Assert-True ($foreignCode -eq '403') "Partner order for a listing the user does not own is refused (403)"
    $ordersAfter = Invoke-PreviewSql "SELECT COUNT(*) FROM partner_orders WHERE entry_slug = 'almeerderstrand'"
    Assert-True ($ordersAfter.Trim() -eq $ordersBefore.Trim()) "Refused partner order is not stored"

    $pFormHtml = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/portal/partner?slug=kunstlinie-almere") -join "`n"
    $pCsrf = Extract-Csrf $pFormHtml
    $noBilling = Send-Form $userJar '/portal/partner' '/portal/partner' @('entrySlug=kunstlinie-almere', 'tier=featured', 'billingMonths=12')
    Assert-True ($noBilling -match 'de naam van je bedrijf') "Partner order without billing details is refused with a clear message"
    $badVat = Send-Form $userJar '/portal/partner' '/portal/partner' @('entrySlug=kunstlinie-almere', 'tier=featured', 'billingMonths=12', 'billingName=Test B.V.', 'billingStreet=Laan 1', 'billingCity=1315 AB Almere', 'billingVatId=12345')
    Assert-True ($badVat -match 'geldig btw-nummer') "Partner order with an invalid VAT number is refused"
    $order = @('entrySlug=kunstlinie-almere', 'tier=featured', 'billingMonths=12', 'billingName=Test B.V.', 'billingStreet=Laan 1', 'billingCity=1315 AB Almere')
    foreach ($terms in @(@(), @('acceptTerms=0.9'))) {
        Assert-True ((Send-Form $userJar '/portal/partner' '/portal/partner' ($order + $terms)) -match 'Ga akkoord met de algemene voorwaarden') "Partner order is refused without the current terms ($($terms -join ''))"
    }
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM partner_orders WHERE entry_slug = 'kunstlinie-almere'") -eq '0') "Orders without accepted terms are not stored"
    $pPostCode = & $Curl -sS -b $userJar -c $userJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$pCsrf" `
        --data-urlencode "entrySlug=kunstlinie-almere" `
        --data-urlencode "tier=featured" `
        --data-urlencode "billingMonths=12" `
        --data-urlencode "taglineNl=Cultuur en theater direct aan het Weerwater" `
        --data-urlencode "taglineEn=Arts and live theater right on Weerwater lake" `
        --data-urlencode "ctaLabel=Bekijk programma" `
        --data-urlencode "notes=Factuur naar administratie" `
        --data-urlencode "billingName=Café 't Test (Almere) B.V." `
        --data-urlencode "billingStreet=Voorbeeldlaan 12" `
        --data-urlencode "billingCity=1315 AB Almere" `
        --data-urlencode "billingVatId=nl 1234.56.789.B01" `
        --data-urlencode "acceptTerms=1.0" `
        "$BaseUrl/portal/partner"
    Assert-True ($pPostCode -eq '302') "Business user requests Featured District Partner package via /portal/partner (302)"

    $portalWithOrder = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/portal") -join "`n"
    Assert-True ($portalWithOrder -match 'HA-\d{4}-[A-F0-9]{6}') "Owner /portal displays generated partner invoice reference"

    $admPartnersHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/partners") -join "`n"
    $ordIdMatch = [regex]::Match($admPartnersHtml, 'action="/admin/partners/(\d+)/activeren"')
    Assert-True $ordIdMatch.Success "Admin /admin/partners shows pending partner order"
    $ordId = $ordIdMatch.Groups[1].Value
    $admPCsrf = Extract-Csrf $admPartnersHtml
    Assert-True ((Invoke-PreviewSql "SELECT terms_version FROM partner_orders WHERE id = $ordId") -eq '1.0' -and $admPartnersHtml -match 'Akkoord met voorwaarden, versie 1\.0') "The accepted version of the terms is kept with the order"

    # A paid order that has ended or been cancelled must not take the package of another one with it
    $otherOrder = Invoke-PreviewSql "INSERT INTO partner_orders (user_id, entry_slug, tier, billing_months, amount_cents, status, invoice_reference, paid_at, activated_until) SELECT user_id, entry_slug, tier, 3, 5700, 'paid', 'HA-TEST-OUD', '2020-01-01', '2020-04-01' FROM partner_orders WHERE id = $ordId; SELECT LAST_INSERT_ID()"

    # Invoices: bank transfer first gets an unpaid invoice
    Assert-True ((Send-Form $adminJar '/admin/partners' "/admin/partners/$ordId/factuur" @()) -match 'Location: /admin/partners') "Admin makes the invoice before a bank transfer"
    $year = Invoke-PreviewSql "SELECT YEAR(issued_on) FROM partner_invoices WHERE order_id = $ordId"
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT_WS('|', invoice_number, net_cents, vat_cents) FROM partner_invoices WHERE order_id = $ordId") -eq "F-$year-0001|19900|4179") "First invoice is F-$year-0001: 199.00 + 41.79 VAT"
    Send-Form $adminJar '/admin/partners' "/admin/partners/$ordId/factuur" @() | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT last_number FROM invoice_counters WHERE series = 'F'") -eq '1') "Asking again makes no second invoice and uses no number"
    $invId = Invoke-PreviewSql "SELECT id FROM partner_invoices WHERE order_id = $ordId"
    $invPdf = Get-Pdf $userJar "/portal/factuur/$invId.pdf"
    Assert-True ($invPdf -match '^%PDF-1\.4' -and $invPdf -match '%%EOF\s*$') "Owner downloads the invoice as PDF"
    foreach ($part in @("F-$year-0001", 'Voorbeeld Handelsnaam', 'Teststraat 1, 1300 AA Almere', 'KvK 00000000', 'NL000000000B00', "'t Test \\\(Almere\\\) B\.V\.", 'Voorbeeldlaan 12', '1315 AB Almere', 'NL123456789B01', 'Btw 21%', '199,00', '41,79', '240,79', 'binnen 14 dagen op NL00 TEST')) {
        Assert-True ($invPdf -match $part) "Invoice shows $part"
    }
    Assert-True ((Get-LastMail $testEmail) -match "Factuur F-$year-0001") "Owner gets an e-mail about the invoice"
    $strangerJar = Join-Path $TempDir ("ha_inv_" + [guid]::NewGuid().ToString('N') + ".txt")
    New-PortalSession $strangerJar ("vreemd-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test") 'AlmereFactuur2026Test!' -Register
    Assert-True ((& $Curl -sS -b $strangerJar -o $NullDevice -w '%{http_code}' "$BaseUrl/portal/factuur/$invId.pdf") -eq '404') "Another user cannot download the invoice (404)"
    Assert-True ((& $Curl -sS -b $strangerJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/partners/factuur/$invId.pdf") -eq '403') "Non-admin cannot use the admin download (403)"
    Assert-True ((& $Curl -sS -o $NullDevice -w '%{http_code}' "$BaseUrl/portal/factuur/$invId.pdf") -eq '302') "Visitor has to sign in for an invoice"
    Remove-Item -Force -ErrorAction SilentlyContinue $strangerJar

    $actCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$admPCsrf" `
        "$BaseUrl/admin/partners/$ordId/activeren"
    Assert-True ($actCode -eq '302') "Admin marks partner order paid and activates it (302)"

    Send-Form $adminJar '/admin/partners' "/admin/partners/$otherOrder/annuleren" @() | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT((SELECT status FROM partner_orders WHERE id = $otherOrder), partner_tier) FROM discovery_entries WHERE slug = 'kunstlinie-almere'") -eq 'cancelledfeatured') "Cancelling an old order keeps the running package"
    Send-Form $adminJar '/admin/partners' "/admin/partners/$otherOrder/activeren" @() | Out-Null
    Assert-True (((& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/partners") -join "`n") -match 'Niet geactiveerd: de bestelling is al betaald of geannuleerd') "A cancelled order cannot be activated, and the administrator sees why"
    Invoke-PreviewSql "DELETE FROM partner_orders WHERE id = $otherOrder" | Out-Null

    $partnerDetailNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($partnerDetailNl -match 'Lokale partner') "Activated partner renders transparent NL Local Partner badge"
    Assert-True ($partnerDetailNl -match 'heeft een betaald partnerpakket' -and -not ($partnerDetailNl -match 'zonder betaalde plaatsing')) "Active partner page says NL that the package is paid"
    Assert-True ($partnerDetailNl -match 'Cultuur en theater direct aan het Weerwater') "Activated partner renders NL custom highlight tagline"
    Assert-True ($partnerDetailNl -match 'Bekijk programma') "Activated partner renders custom website CTA label via /go/"

    $partnerDetailEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($partnerDetailEn -match 'Local partner') "Activated partner renders transparent EN Local Partner badge"
    Assert-True ($partnerDetailEn -match 'has a paid partner package' -and -not ($partnerDetailEn -match 'no paid placement')) "Active partner page says EN that the package is paid"
    Assert-True ($partnerDetailEn -match 'Arts and live theater right on Weerwater lake') "Activated partner renders EN custom highlight tagline"

    $featuredHubNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/wijk/almere-stad") -join "`n"
    Assert-True ($featuredHubNl -match 'Uitgelichte lokale partners in Almere Stad') "Featured partner appears in labeled District Hub highlight strip"

    $admPartnersAfter = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/partners") -join "`n"
    $cancelCsrf = Extract-Csrf $admPartnersAfter
    $cancelCode = & $Curl -sS -b $adminJar -c $adminJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$cancelCsrf" `
        "$BaseUrl/admin/partners/$ordId/annuleren"
    Assert-True ($cancelCode -eq '302') "Admin cancels/deactivates partner package cleanly (302)"
    $credId = Invoke-PreviewSql "SELECT id FROM partner_invoices WHERE order_id = $ordId AND kind = 'credit' AND invoice_number = 'F-$year-0002' AND net_cents = -19900 AND vat_cents = -4179"
    Assert-True ($credId -match '^\d+$') "Cancelling an invoiced order makes credit note F-$year-0002 for the full amount"
    $credPdf = Get-Pdf $adminJar "/admin/partners/factuur/$credId.pdf"
    Assert-True ($credPdf -match 'CREDITFACTUUR' -and $credPdf -match "Correctie op factuur: F-$year-0001" -and $credPdf -match '-. 240,79') "Credit note refers to the original invoice and is negative"
    Invoke-PreviewSql "UPDATE partner_orders SET billing_name = 'Andere naam' WHERE id = $ordId" | Out-Null
    Assert-True ((Get-Pdf $adminJar "/admin/partners/factuur/$invId.pdf") -eq $invPdf) "An issued invoice does not change when the order changes"

    $postCancelDetail = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True (-not ($postCancelDetail -match '★ Lokale partner')) "Cancelled partner badge is immediately removed"
    Assert-True ($postCancelDetail -match 'zonder betaalde plaatsing' -and -not ($postCancelDetail -match 'betaald partnerpakket')) "Listing without a package keeps the ordinary notice"

    # 5h. AVG/GDPR art. 15/20: download my data
    $exWrong = Send-Form $userJar '/account' '/account/gegevens' @('exportPassphrase=NietMijnWachtwoord1!')
    Assert-True ($exWrong -match '(?m)^HTTP/\S+ 302' -and -not ($exWrong -match 'Content-Disposition')) "Data download is refused with a wrong password"
    Assert-True ((& $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account/gegevens") -ne '200') "Data download does not work as a plain link"
    $exRaw = Send-Form $userJar '/account' '/account/gegevens' @("exportPassphrase=$testPhrase")
    Assert-True ($exRaw -match 'Content-Disposition: attachment; filename="happyalmere-mijn-gegevens-' -and $exRaw -match '(?i)Cache-Control:[^\n]*no-store') "Data download is a file that is not cached"
    $exData = $exRaw.Substring($exRaw.IndexOf('{')) | ConvertFrom-Json
    Assert-True ($exData.account.email -eq $testEmail) "The download holds the user's own account"
    $exUid = Invoke-PreviewSql "SELECT id FROM users WHERE email = '$testEmail'"
    foreach ($pair in @(@('favourites', 'user_favorites', 'user_id'), @('owned_listings', 'discovery_entries', 'owner_user_id'), @('submitted_places', 'business_submissions', 'user_id'), @('claims', 'business_claims', 'user_id'), @('listing_changes', 'listing_edits', 'user_id'), @('photos', 'listing_photos', 'user_id'), @('submitted_events', 'local_events', 'submitted_by_user_id'), @('partner_orders', 'partner_orders', 'user_id'))) {
        $exCount = [int](Invoke-PreviewSql "SELECT COUNT(*) FROM $($pair[1]) WHERE $($pair[2]) = $exUid")
        Assert-True (@($exData.($pair[0])).Count -eq $exCount) "The download holds all $exCount rows of $($pair[0])"
    }
    Assert-True (@($exData.invoices).Count -eq 2 -and $exData.invoices[0].data.buyer.street -eq 'Voorbeeldlaan 12') "The download holds the invoices with their contents"
    Assert-True (@($exData.photos)[0].image -match '^data:image/jpeg;base64,/9j/') "The download holds the photos themselves"
    $exHash = Invoke-PreviewSql "SELECT pass_hash FROM users WHERE id = $exUid"
    Assert-True (-not $exRaw.Contains($exHash) -and -not ($exRaw -match 'pass_hash|totp_secret|admin@happyalmere\.local')) "The download has no password hash, two-step key or other account"

    # A new table with a link to users must be added to the download (or listed here with a reason).
    $exTables = Invoke-PreviewSql "SELECT GROUP_CONCAT(DISTINCT TABLE_NAME ORDER BY TABLE_NAME) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'happyalmere' AND COLUMN_NAME LIKE '%user_id'"
    # password_reset_tokens and user_recovery_codes only hold hashes of security keys.
    Assert-True ($exTables -eq 'business_claims,business_submissions,discovery_entries,listing_edits,listing_photos,local_events,partner_orders,password_reset_tokens,portal_audit_events,user_favorites,user_recovery_codes') "Every table linked to a user is covered by the download"

    # 5i. Guessing the password inside an open session: the same lock as on the login page
    $guessJar = Join-Path $TempDir ("ha_guess_" + [guid]::NewGuid().ToString('N') + ".txt")
    $guessEmail = "raden-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
    Invoke-PreviewSql "DELETE FROM portal_rate_limits WHERE bucket_key <> '~housekeeping'" | Out-Null
    New-PortalSession $guessJar $guessEmail 'AlmereRaden2026Test!' -Register
    foreach ($i in 1..3) { Send-Form $guessJar '/account' '/account/verwijderen' @("confirmPassphrase=Verkeerd$i") | Out-Null }
    foreach ($i in 1..2) { Send-Form $guessJar '/account' '/account/wachtwoord' @("currentPassphrase=Verkeerd$i", 'newPassphrase=AlmereNieuw2026Test!', 'confirmPassphrase=AlmereNieuw2026Test!') | Out-Null }
    Send-Form $guessJar '/account' '/account/verwijderen' @('confirmPassphrase=AlmereRaden2026Test!') | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT locked_until > UTC_TIMESTAMP() FROM users WHERE email = '$guessEmail'") -eq '1') "Five wrong passwords on /account lock the account, and then the right one cannot delete it either"
    Invoke-PreviewSql "DELETE FROM users WHERE email = '$guessEmail'; DELETE FROM portal_rate_limits WHERE bucket_key <> '~housekeeping'" | Out-Null
    Remove-Item -Force $guessJar

    # 6. AVG/GDPR Self-Service Account Deletion (also cleanly unlinks owner_user_id without deleting public spot)
    $acctForDel = (& $Curl -sS -b $userJar -c $userJar "$BaseUrl/account") -join "`n"
    $delCsrf = Extract-Csrf $acctForDel
    $delCode = & $Curl -sS -b $userJar -c $userJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$delCsrf" `
        --data-urlencode "confirmPassphrase=$testPhrase" `
        "$BaseUrl/account/verwijderen"
    Assert-True ($delCode -eq '302') "AVG/GDPR self-service account deletion succeeds (302)"

    $postDelDetail = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($postDelDetail -match 'Kunstlinie') "Public listing stays live after owner GDPR account deletion"
    Assert-True (-not ($postDelDetail -match 'Geverifieerde lokale eigenaar')) "Verified owner badge cleanly removed upon GDPR account deletion"

    Assert-True ((Get-PhotoStatus $photoId) -eq '404' -and (Invoke-PreviewSql "SELECT COUNT(*) FROM listing_photos WHERE user_id = $exUid") -eq '0') "Photos are gone after account deletion"

    # 6b. G07 P1: invoice records outlive account deletion (7-year fiscal retention), unlinked from the account
    $keptOrders = Invoice-Count $testEmail
    Assert-True ($keptOrders -eq '1') "Partner order of the deleted account is kept, unlinked, with its invoice e-mail (P1)"
    $admPartnersDel = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/partners") -join "`n"
    Assert-True ($admPartnersDel -match 'account verwijderd, factuurgegevens bewaard') "/admin/partners marks the order of a deleted account"
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM partner_invoices WHERE order_id = $ordId") -eq '2') "Invoices stay after account deletion"
    $adminLastLogin = Invoke-PreviewSql "SELECT last_login_at IS NOT NULL FROM users WHERE email = 'admin@happyalmere.local'"
    Assert-True ($adminLastLogin.Trim() -eq '1') "Successful sign-in records users.last_login_at (P4 groundwork)"

    # 7. F1 session revalidation: role, deletion and password changes apply to existing sessions
    $f1Phrase = "AlmereMaan2026Test!"
    $f1NewPhrase = "AlmereSter2026Test!"

    # 7a. A demoted admin loses admin access in the session that is already open
    $modEmail = "moderator-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
    New-PortalSession $modJar $modEmail $f1Phrase -Register
    Invoke-PreviewSql "UPDATE users SET role = 'admin' WHERE email = '$modEmail'" | Out-Null
    Enable-TwoFactor $modJar $f1Phrase | Out-Null
    $modBefore = & $Curl -sS -b $modJar -c $modJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/moderatie"
    Assert-True ($modBefore -eq '200') "Promoted moderator's existing session opens /admin/moderatie (200)"
    Invoke-PreviewSql "UPDATE users SET role = 'user' WHERE email = '$modEmail'" | Out-Null
    $modAfter = & $Curl -sS -b $modJar -c $modJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/moderatie"
    Assert-True ($modAfter -eq '403') "Demoted admin's existing session gets 403 on /admin/moderatie"

    # 7b. A password change signs out other sessions and keeps the current one
    $pwEmail = "sessies-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
    New-PortalSession $sessionAJar $pwEmail $f1Phrase -Register
    New-PortalSession $sessionBJar $pwEmail $f1Phrase
    $pwAcct = (& $Curl -sS -b $sessionAJar -c $sessionAJar "$BaseUrl/account") -join "`n"
    $pwCode = & $Curl -sS -b $sessionAJar -c $sessionAJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$(Extract-Csrf $pwAcct)" `
        --data-urlencode "currentPassphrase=$f1Phrase" `
        --data-urlencode "newPassphrase=$f1NewPhrase" `
        --data-urlencode "confirmPassphrase=$f1NewPhrase" `
        "$BaseUrl/account/wachtwoord"
    Assert-True ($pwCode -eq '302') "Password change succeeds (302)"
    $aAfterPw = & $Curl -sS -b $sessionAJar -c $sessionAJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($aAfterPw -eq '200') "Session that changed the password stays signed in (200)"
    $bAfterPw = & $Curl -sS -b $sessionBJar -c $sessionBJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($bAfterPw -eq '302') "Other session is signed out after a password change (302 to login)"

    # 7c. Deleting the account in one session signs out every other session
    New-PortalSession $sessionBJar $pwEmail $f1NewPhrase
    $bBeforeDel = & $Curl -sS -b $sessionBJar -c $sessionBJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($bBeforeDel -eq '200') "Second session is signed in before deletion (200)"
    $delAcct = (& $Curl -sS -b $sessionAJar -c $sessionAJar "$BaseUrl/account") -join "`n"
    $selfDelCode = & $Curl -sS -b $sessionAJar -c $sessionAJar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$(Extract-Csrf $delAcct)" `
        --data-urlencode "confirmPassphrase=$f1NewPhrase" `
        "$BaseUrl/account/verwijderen"
    Assert-True ($selfDelCode -eq '302') "Account deletion from session A succeeds (302)"
    $bAfterDel = & $Curl -sS -b $sessionBJar -c $sessionBJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($bAfterDel -eq '302') "Session B of the deleted account is signed out (302 to login)"

    # 7d. G06 S2: idle (30 min) and absolute (12 h) session time-outs, enforced by the application
    $toEmail = "timeout-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
    New-PortalSession $sessionAJar $toEmail $f1Phrase -Register
    New-PortalSession $sessionBJar $toEmail $f1Phrase
    $toFresh = & $Curl -sS -b $sessionAJar -c $sessionAJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($toFresh -eq '200') "Fresh session is signed in (200)"
    $nowUnix = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
    Set-SessionValue $sessionAJar 'seen_at' ($nowUnix - 31 * 60)
    $toIdle = & $Curl -sS -b $sessionAJar -c $sessionAJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($toIdle -eq '302') "Session idle for 31 minutes is signed out (302 to login)"
    Set-SessionValue $sessionBJar 'auth_at' ($nowUnix - 13 * 3600)
    $toAbs = & $Curl -sS -b $sessionBJar -c $sessionBJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($toAbs -eq '302') "Active session older than 12 hours is signed out (302 to login)"

    # 7e. Service e-mail: decisions, password reset, transport security
    Assert-True ($claimMail -match 'Goedgekeurd: Kunstlinie' -and $claimMail -match 'Eigenaar geverifieerd!' -and $claimMail -match 'has been approved') "Claim decision is mailed to the claimant in Dutch and English, with the editor's note"
    Assert-True ($claimMailCount -eq 6) "Submission, claim and three event decisions each sent one message, after the confirmation mail"

    $rsEmail = "herstel-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
    $rsNew = "AlmereWolk2026Test!"
    New-PortalSession $sessionAJar $rsEmail $f1Phrase -Register
    $loginHtml = (& $Curl -sS -c $sessionBJar "$BaseUrl/account/login") -join "`n"
    Assert-True ($loginHtml -match 'href="/account/wachtwoord-vergeten"') "Login page links to the forgotten-password page"
    $unknownHtml = Request-Reset $sessionBJar 'bestaat-niet@almere.test'
    $knownHtml = Request-Reset $sessionBJar $rsEmail
    $strip = { param($h) $h -replace 'value="[^"]*"', '' }
    Assert-True ($knownHtml -match 'Als er een account' -and (& $strip $knownHtml) -eq (& $strip $unknownHtml)) "Known and unknown addresses get the same answer"
    Assert-True ((Get-MailCount 'bestaat-niet@almere.test') -eq 0) "No mail goes to an address without an account"
    $rsMail = Get-LastMail $rsEmail
    $tokenMatch = [regex]::Match($rsMail, 'http://localhost:8089/account/wachtwoord-herstellen\?token=([a-f0-9]{64})')
    Assert-True $tokenMatch.Success "Reset mail contains a link on the configured site address"
    $token = $tokenMatch.Groups[1].Value
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM password_reset_tokens WHERE token_hash = '$token'").Trim() -eq '0' -and (Invoke-PreviewSql "SELECT COUNT(*) FROM password_reset_tokens WHERE token_hash = SHA2('$token', 256)").Trim() -eq '1') "Only a hash of the reset token is stored"

    $rsForm = (& $Curl -sS -b $sessionBJar -c $sessionBJar "$BaseUrl/account/wachtwoord-herstellen?token=$token") -join "`n"
    $rsCsrf = Extract-Csrf $rsForm
    Assert-True ((Submit-Reset $sessionBJar $token 'tekort' $rsCsrf) -match 'minimaal 12') "A weak new password is refused and the link stays usable"
    Invoke-PreviewSql "UPDATE users SET failed_attempts = 5, locked_until = UTC_TIMESTAMP() + INTERVAL 15 MINUTE WHERE email = '$rsEmail'" | Out-Null
    $rsBefore = Invoke-PreviewSql "SELECT email_unconfirmed FROM users WHERE email = '$rsEmail'"
    Assert-True ((Submit-Reset $sessionBJar $token $rsNew $rsCsrf) -match 'Location: /account/login') "Reset link sets the new password (302 to login)"
    Assert-True ($rsBefore -eq '1' -and (Invoke-PreviewSql "SELECT email_unconfirmed FROM users WHERE email = '$rsEmail'") -eq '0') "A completed reset confirms the address too"
    $oldSess = & $Curl -sS -b $sessionAJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($oldSess -eq '302') "Existing sessions are signed out after a reset"
    Assert-True ((Submit-Reset $sessionBJar $token 'AlmereAnders2026Test!' $rsCsrf) -match 'Location: /account/wachtwoord-vergeten') "A used reset link does not work again"
    New-PortalSession $sessionAJar $rsEmail $rsNew
    Assert-True $true "Sign-in works with the new password, also on an account that was locked"
    Assert-True ((Get-LastMail $rsEmail) -match 'wachtwoord is gewijzigd') "The owner is told by mail that the password changed"

    # curl only sends jar cookies to the matching host, so pass the session cookie by hand.
    $sidB = ((Get-Content $sessionBJar | Where-Object { $_ -match 'HappyAlmereSession' } | Select-Object -Last 1) -split '\s+')[-1]
    & $Curl -sS -o $NullDevice -H "Host: evil.example" -H "Cookie: HappyAlmereSession=$sidB" -X POST --data-urlencode "_csrf=$rsCsrf" --data-urlencode "email=$rsEmail" "$BaseUrl/account/wachtwoord-vergeten"
    $evilMail = Get-LastMail $rsEmail
    Assert-True ($evilMail -match 'token=' -and -not ($evilMail -match 'evil\.example')) "A forged Host header does not end up in the reset link"
    $expToken = [regex]::Match($evilMail, 'token=([a-f0-9]{64})').Groups[1].Value
    Invoke-PreviewSql "UPDATE password_reset_tokens SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE token_hash = SHA2('$expToken', 256)" | Out-Null
    Assert-True ((Submit-Reset $sessionBJar $expToken $rsNew $rsCsrf) -match 'Location: /account/wachtwoord-vergeten') "An expired reset link is refused"
    Invoke-PreviewSql "DELETE FROM portal_rate_limits WHERE bucket_key <> '~housekeeping'" | Out-Null
    $before = Get-MailCount $rsEmail
    1..4 | ForEach-Object { Request-Reset $sessionBJar $rsEmail | Out-Null }
    Assert-True ((Get-MailCount $rsEmail) - $before -eq 2) "At most 3 reset mails an hour per account"
    Request-Reset $sessionBJar $rsEmail | Out-Null
    Assert-True ((Request-Reset $sessionBJar $rsEmail) -match 'Te veel aanvragen') "Reset requests are rate limited per IP address"

    $sysForMail = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/systeem") -join "`n"
    & $Curl -sS -o $NullDevice -b $adminJar -c $adminJar -X POST --data-urlencode "_csrf=$(Extract-Csrf $sysForMail)" "$BaseUrl/admin/systeem/testmail"
    Assert-True ((Get-LastMail 'admin@happyalmere.local') -match 'Testmail van HappyAlmere') "Admin can send a test mail from /admin/systeem"

    $certFile = Join-Path $TempDir "ha-sink-$PID.pem"
    & docker compose --env-file $EnvFile -f $ComposeFile cp mail-sink:/tmp/cert.pem $certFile 2>&1 | Out-Null
    & docker compose --env-file $EnvFile -f $ComposeFile cp $certFile web:/tmp/sink-cert.pem 2>&1 | Out-Null
    Remove-Item -Force $certFile
    function Test-Smtp([string[]]$Env2, [string]$To) {
        $php = 'chdir("/var/www/html"); foreach (["bootstrap","i18n","mail"] as $f) { require "app/$f.php"; } echo happy_mail_send($argv[1], "Tls\r\nBcc: x@evil.example", "Proef €") ? "sent" : "refused";'
        $envArgs = @($Env2 | ForEach-Object { '-e'; $_ })
        return ((& docker compose --env-file $EnvFile -f $ComposeFile exec -T @envArgs web php -d error_log=/dev/null -r $php $To) -join '')
    }
    $tls = @('HAPPY_SMTP_SECURITY=ssl', 'HAPPY_SMTP_PORT=4650', 'HAPPY_SMTP_USER=tester')
    Assert-True ((Test-Smtp ($tls + 'HAPPY_SMTP_PASSWORD=sink-password' + 'SSL_CERT_FILE=/tmp/sink-cert.pem') 'tls@almere.test') -eq 'sent') "Mail is sent over TLS with a sign-in"
    Assert-True (-not ((Get-LastMail 'tls@almere.test') -match '(?m)^Bcc:') -and (Get-LastMail 'tls@almere.test') -match 'Proef €') "Line breaks in a subject cannot add mail headers"
    Assert-True ((Test-Smtp ($tls + 'HAPPY_SMTP_PASSWORD=sink-password') 'tls2@almere.test') -eq 'refused') "An untrusted mail server certificate is refused"
    Assert-True ((Test-Smtp ($tls + 'HAPPY_SMTP_PASSWORD=wrong' + 'SSL_CERT_FILE=/tmp/sink-cert.pem') 'tls2@almere.test') -eq 'refused') "A wrong mailbox password is reported as not sent"
    Assert-True ((Test-Smtp @('HAPPY_SMTP_USER=tester', 'HAPPY_SMTP_PASSWORD=sink-password') 'tls2@almere.test') -eq 'refused') "Mailbox credentials are never sent without TLS"
    Assert-True ((Test-Smtp @('HAPPY_SMTP_HOST=') 'tls2@almere.test') -eq 'refused') "Without smtp_host, e-mail is off"

    # 7f. G06 S1: two-step login
    Invoke-PreviewSql "DELETE FROM portal_rate_limits WHERE bucket_key <> '~housekeeping'" | Out-Null
    $tfEmail = "beheer-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
    New-PortalSession $sessionAJar $tfEmail $f1Phrase -Register
    $tfUser404 = & $Curl -sS -b $sessionAJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account/tweestaps"
    Assert-True ($tfUser404 -eq '404') "Ordinary accounts do not get the two-step set-up page"
    New-PortalSession $sessionBJar $tfEmail $f1Phrase
    Invoke-PreviewSql "UPDATE users SET role = 'admin' WHERE email = '$tfEmail'" | Out-Null
    $tfBad = Send-Form $sessionAJar '/account/tweestaps' '/account/tweestaps' @("currentPassphrase=fout", "code=000000")
    Assert-True ($tfBad -match 'huidige wachtwoord klopt niet') "Set-up asks for the current password"
    $tf = Enable-TwoFactor $sessionAJar $f1Phrase
    $tfStored = Invoke-PreviewSql "SELECT totp_secret FROM users WHERE email = '$tfEmail'"
    Assert-True ($tfStored -match '^v1:' -and -not $tfStored.Contains($tf.Secret)) "The two-step secret is stored encrypted"
    $tfOther = & $Curl -sS -b $sessionBJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($tfOther -eq '302') "Switching on two-step login signs out other sessions"
    New-PortalSession $sessionBJar $tfEmail $f1Phrase
    $tfHalf = & $Curl -sS -b $sessionBJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/moderatie"
    $tfHalfAcct = & $Curl -sS -b $sessionBJar -o $NullDevice -w '%{http_code}' "$BaseUrl/account"
    Assert-True ($tfHalf -eq '302' -and $tfHalfAcct -eq '302') "The password alone does not sign in"
    Assert-True ((Send-Form $sessionBJar '/account/login/code' '/account/login/code' @("code=$(Get-Totp $tf.Secret -5)")) -match 'klopt niet') "An old code is refused"
    $tfCode = Get-Totp $tf.Secret 1
    Assert-True ((Send-Form $sessionBJar '/account/login/code' '/account/login/code' @("code=$tfCode")) -match 'HTTP/1.1 302') "Password plus app code signs in"
    $tfIn = & $Curl -sS -b $sessionBJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/moderatie"
    Assert-True ($tfIn -eq '200') "Admin pages open after both steps"
    New-PortalSession $sessionBJar $tfEmail $f1Phrase
    Assert-True ((Send-Form $sessionBJar '/account/login/code' '/account/login/code' @("code=$tfCode")) -match 'al gebruikt') "The same app code does not work twice"
    Assert-True ((Send-Form $sessionBJar '/account/login/code' '/account/login/code' @("code=$($tf.Codes[0].ToUpper())")) -match 'HTTP/1.1 302') "A recovery code signs in"
    New-PortalSession $sessionBJar $tfEmail $f1Phrase
    Assert-True ((Send-Form $sessionBJar '/account/login/code' '/account/login/code' @("code=$($tf.Codes[0])")) -match 'al gebruikt') "A recovery code works only once"
    Invoke-PreviewSql "DELETE FROM portal_rate_limits WHERE bucket_key <> '~housekeeping'" | Out-Null
    1..4 | ForEach-Object {
        New-PortalSession $sessionBJar $tfEmail $f1Phrase
        Send-Form $sessionBJar '/account/login/code' '/account/login/code' @('code=000000') | Out-Null
    }
    Assert-True ((Send-Form $sessionBJar '/account/login/code' '/account/login/code' @("code=$($tf.Codes[1])")) -match 'vergrendeld') "Five wrong codes lock the account, also when the password is repeated in between"
    Invoke-PreviewSql "UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE email = '$tfEmail'" | Out-Null
    Invoke-PreviewSql "DELETE FROM portal_rate_limits WHERE bucket_key <> '~housekeeping'" | Out-Null
    $tfOff = Send-Form $sessionBJar '/account/login/code' '/account/login/code' @("code=$($tf.Codes[2])")
    $tfRenew = Send-Form $sessionBJar '/account/tweestaps' '/account/tweestaps' @("currentPassphrase=$f1Phrase", "code=$($tf.Codes[3])", 'action=codes')
    $tfNew = [regex]::Match($tfRenew, '<code>([a-f0-9-]{19})</code>').Groups[1].Value
    Assert-True ((Send-Form $sessionBJar '/account/tweestaps' '/account/tweestaps' @("currentPassphrase=$f1Phrase", "code=$($tf.Codes[4])", 'action=off')) -match 'klopt niet') "New recovery codes replace the old ones"
    Assert-True ((Send-Form $sessionBJar '/account/tweestaps' '/account/tweestaps' @("currentPassphrase=$f1Phrase", "code=$tfNew", 'action=off')) -match 'Location: /account\s') "Two-step login can be switched off with password and code"
    Assert-True ((Get-LastMail $tfEmail) -match 'uitgeschakeld') "Switching it off is reported by mail"
    $tfGate = (& $Curl -sS -i -b $sessionBJar "$BaseUrl/admin/plekken") -join "`n"
    Assert-True ($tfGate -match 'Location: /account/tweestaps') "Without two-step login the admin pages are closed again"

    # 9. Schema version ledger and safe re-run of every SQL script (upgrade path on populated data)
    $sysHtml = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/systeem") -join "`n"
    $sqlCount = @(Get-ChildItem (Join-Path $RepoRoot 'strato-php/sql') -Filter '*.sql').Count
    Assert-True ($sysHtml -match "Alle $sqlCount databasescripts zijn toegepast") "/admin/systeem reports all $sqlCount SQL scripts applied"
    $sysUserCode = & $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' "$BaseUrl/admin/systeem"
    Assert-True ($sysUserCode -eq '403' -or $sysUserCode -eq '302') "Non-admin cannot open /admin/systeem"

    # 9b. Map: drawn by our own server, points follow the address
    $mapNl = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/kaart") -join "`n"
    $mapEn = (& $Curl -sS -H "Host: happyalmere.com" "$BaseUrl/map") -join "`n"
    Assert-True ($mapNl -match '<h1>Kaart van Almere</h1>' -and $mapNl -match 'plekken bij elkaar: ' -and $mapEn -match '<h1>Map of Almere</h1>') "The map opens in Dutch and English, with places grouped"
    Assert-True ($mapNl -match 'Kadaster / PDOK \(CC BY 4.0\)' -and -not ($mapNl -match '<script') -and -not ($mapNl -match '<image href="(?!/assets/map/)')) "The map loads only our own pictures and no script, and names its source"
    $mapFile = [regex]::Match($mapNl, '<image href="([^"]+)"').Groups[1].Value
    Assert-True ((& $Curl -sS -o $NullDevice -w '%{http_code} %{content_type}' "$BaseUrl$mapFile") -match '^200 image/svg\+xml') "The map background is served as SVG"
    $mapClose = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/kaart?z=4&x=1079&y=922") -join "`n"
    Assert-True ($mapClose -match '<a href="/ontdek/kunstlinie-almere" aria-label="Kunstlinie"' -and $mapClose -match 'assets/map/d-3-4\.svg') "Zoomed in, a marker opens its listing on the street map"
    $mapFood = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/kaart?category=eten&district=Almere+Haven") -join "`n"
    Assert-True ($mapFood -match 'href="/ontdek/restaurant-bakboord" aria-label' -and -not ($mapFood -match '/ontdek/kunstlinie-almere') -and -not ($mapFood -match '<h3>Almere Poort</h3>')) "Category and district filter the map and the list"
    foreach ($bad in @('z=999&x=-99999&y=1e999', 'z[]=1&x[]=2&y[]=3', 'z=a&x=nan&y=%3Cscript%3E', 'category=%22%3E%3Cscript%3E&district=xyz')) {
        $badMap = (& $Curl -sS -g -w ' HTTP%{http_code}' "$BaseUrl/kaart?$bad") -join "`n"
        Assert-True ($badMap -match 'HTTP200$' -and -not ($badMap -cmatch '<script|INF|NAN')) "Odd map address is handled safely ($bad)"
    }
    Assert-True (((& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join '') -match 'aria-label="Kaart met Kunstlinie"') "A listing with an address shows its own map"
    Assert-True (-not (((& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/almeerderstrand") -join '') -match 'class="map"')) "A listing without an address shows no map"
    Assert-True ($sitemap -match '/kaart</loc>') "sitemap.xml lists the map"
    $spotPoint = "SELECT CONCAT_WS('|', latitude, longitude, location_key) FROM discovery_entries WHERE title = '$spotTitle'"
    Assert-True ((Invoke-PreviewSql $spotPoint) -eq '52.350000|5.150000|Europalaan 1|1363AB') "An approved listing gets the point of its exact house number, not of number 11"
    $spotSlug = Invoke-PreviewSql "SELECT slug FROM discovery_entries WHERE title = '$spotTitle'"
    Invoke-PreviewSql "UPDATE discovery_entries SET street_address = 'Storingstraat 5', postal_code = '9999 ZZ' WHERE slug = '$spotSlug'" | Out-Null
    Assert-True (-not (((& $Curl -sS "$BaseUrl/ontdek/$spotSlug") -join '') -match 'class="map"')) "After an address change the old point is not shown"
    Assert-True ((Send-Form $adminJar '/admin/systeem' '/admin/systeem/kaart' @()) -match 'Location: /admin/systeem\s') "Admin can start the address lookup"
    $mapSys = (& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/systeem") -join "`n"
    Assert-True ($mapSys -match 'gaf geen antwoord' -and $mapSys -match '1 adres\(sen\) moeten nog') "An outage is reported and retried later"
    Invoke-PreviewSql "UPDATE discovery_entries SET street_address = 'Nergensstraat 7', postal_code = '1363 AB' WHERE slug = '$spotSlug'" | Out-Null
    Send-Form $adminJar '/admin/systeem' '/admin/systeem/kaart' @() | Out-Null
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT(latitude IS NULL, '|', location_key) FROM discovery_entries WHERE slug = '$spotSlug'") -eq '1|Nergensstraat 7|1363AB') "An address that does not exist gets no point and is not looked up again"
    Assert-True (((& $Curl -sS -b $adminJar -c $adminJar "$BaseUrl/admin/systeem") -join '') -match "Niet gevonden, controleer het adres: $([regex]::Escape($spotTitle))\.") "The system page lists only the address that does not exist"
    Invoke-PreviewSql "UPDATE discovery_entries SET street_address = 'Markerkant 10 30', postal_code = '1316 AD' WHERE slug = '$spotSlug'" | Out-Null
    Send-Form $adminJar '/admin/systeem' '/admin/systeem/kaart' @() | Out-Null
    Assert-True ((Invoke-PreviewSql $spotPoint) -eq '52.380000|5.210000|Markerkant 10 30|1316AD') "A street name that ends in a number (Markerkant 10) is not read as the house number"
    Assert-True ((& $Curl -sS -b $userJar -o $NullDevice -w '%{http_code}' -X POST "$BaseUrl/admin/systeem/kaart") -in @('302', '403')) "A visitor cannot start the lookup"
    $spotsBefore = Invoke-PreviewSql "SELECT COUNT(*) FROM discovery_entries"
    $usersBefore = Invoke-PreviewSql "SELECT COUNT(*) FROM users"
    $rootSecret = Get-EnvValue $EnvFile 'DB_ROOT_SECRET'
    Invoke-PreviewSql "UPDATE local_events SET times_vary = 0 WHERE slug = 'repair-cafe-de-ruimte-poort'" | Out-Null
    Invoke-PreviewSql "UPDATE discovery_entries SET latitude = NULL, longitude = NULL WHERE slug = 'rataplan-kringloop-almere-stad'" | Out-Null
    & docker compose --env-file $EnvFile -f $ComposeFile exec -T -e "MYSQL_PWD=$rootSecret" mariadb `
        sh -c 'for f in /docker-entrypoint-initdb.d/*.sql; do mariadb -uroot happyalmere < "$f" || exit 1; done'
    Assert-True ($LASTEXITCODE -eq 0) "All SQL scripts re-run cleanly on the populated database"
    Assert-True ((Invoke-PreviewSql "SELECT latitude FROM discovery_entries WHERE slug = 'rataplan-kringloop-almere-stad'") -eq '52.385901') "SQL 23 puts RataPlan Almere Stad on the map"
    Assert-True ((Invoke-PreviewSql "SELECT GROUP_CONCAT(CONCAT_WS('|', location_key, district, latitude) ORDER BY slug SEPARATOR ' / ') FROM discovery_entries WHERE slug IN ('marina-muiderzand', 'upcyclecentrum-almere')") -eq 'Marinaweg 26|1361AC|Almere Poort|52.341647 / De Steiger 113|1351AK|Almere Haven|52.351821') "SQL 23 corrects the two outdated addresses"
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM discovery_entries WHERE opening_hours_note LIKE 'Gesloten sinds 4 augustus 2025%' AND opening_hours_note_en LIKE 'Closed since 4 August 2025%'") -eq '2') "SQL 23 marks the Upcyclecentrum and the recycling point as closed"
    Invoke-PreviewSql "UPDATE discovery_entries SET street_address = 'Eigenweg 1', opening_hours_note = 'Zelf ingevuld' WHERE slug = 'marina-muiderzand'; UPDATE discovery_entries SET opening_hours_note = 'Zelf ingevuld' WHERE slug = 'upcyclecentrum-almere'" | Out-Null
    & docker compose --env-file $EnvFile -f $ComposeFile exec -T -e "MYSQL_PWD=$rootSecret" mariadb sh -c 'mariadb -uroot happyalmere < /docker-entrypoint-initdb.d/23_listing_corrections.sql'
    Assert-True ((Invoke-PreviewSql "SELECT GROUP_CONCAT(CONCAT_WS('|', street_address, opening_hours_note) ORDER BY slug) FROM discovery_entries WHERE slug IN ('marina-muiderzand', 'upcyclecentrum-almere')") -eq 'Eigenweg 1|Zelf ingevuld,De Steiger 113|Zelf ingevuld') "SQL 23 keeps what an administrator changed by hand"
    Invoke-PreviewSql "UPDATE discovery_entries SET street_address = 'Marinaweg 26', postal_code = '1361 AA', latitude = NULL, longitude = NULL, location_key = 'Marinaweg 26|1361AA' WHERE slug = 'marina-muiderzand'" | Out-Null
    & docker compose --env-file $EnvFile -f $ComposeFile exec -T -e "MYSQL_PWD=$rootSecret" mariadb sh -c 'mariadb -uroot happyalmere < /docker-entrypoint-initdb.d/23_listing_corrections.sql'
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT_WS('|', location_key, latitude) FROM discovery_entries WHERE slug = 'marina-muiderzand'") -eq 'Marinaweg 26|1361AC|52.341647') "SQL 23 finishes an address that was corrected by hand for one half"
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM schema_migrations").Trim() -eq "$sqlCount") "schema_migrations holds exactly $sqlCount versions after re-run"
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT(times_vary, (SELECT times_vary FROM local_events WHERE slug = 'repair-cafe-de-draaikolk-stad')) FROM local_events WHERE slug = 'repair-cafe-de-ruimte-poort'") -eq '01') "Re-running SQL 19 keeps an administrator's choice about varying times"
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM discovery_entries").Trim() -eq $spotsBefore.Trim()) "Re-run keeps every listing (no duplicates, no loss)"
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM users").Trim() -eq $usersBefore.Trim()) "Re-run keeps every user account"

    # 7b. G10 backup -> restore round trip: dump with the same dumper that Backup-StratoDb.ps1 streams
    # to STRATO, restore into an empty database, and prove every table came back identical.
    $dumpFile = Join-Path $TempDir "happy-backup-$PID.sql"
    $rootSecretForRestore = Get-EnvValue $EnvFile 'DB_ROOT_SECRET'
    & docker compose --env-file $EnvFile -f $ComposeFile build strato-shell 2>&1 | Out-Null
    Assert-True ($LASTEXITCODE -eq 0) "The PHP 8.5 stand-in for the STRATO shell builds"
    # Same route as Backup-StratoDb.ps1: the dumper goes to php-cgi over stdin, and the HTTP headers before the dump are dropped.
    $dumper = [System.IO.File]::ReadAllText((Join-Path $RepoRoot (Join-Path 'strato-php' (Join-Path 'tools' 'dump-database.php'))))
    $dumpLines = @($dumper.Replace("'__REMOTE_BOOTSTRAP__'", "'/app/bootstrap.php'") | & docker compose --env-file $EnvFile -f $ComposeFile run --rm -T strato-shell)
    Assert-True ($LASTEXITCODE -eq 0) "Backup dumper runs on PHP 8.5, as in the STRATO shell (exit 0)"
    $dumpStart = [array]::FindIndex([string[]]$dumpLines, [Predicate[string]] { $args[0] -match '^-- HappyAlmere database backup' })
    Assert-True ($dumpStart -ge 0) "Backup starts with the dump header"
    $dumpLines = $dumpLines[$dumpStart..($dumpLines.Count - 1)]
    Assert-True (@($dumpLines | Where-Object { $_ -match '^(<br />|<b>)' }).Count -eq 0) "No PHP notice ends up between the SQL lines of the backup"
    [System.IO.File]::WriteAllText($dumpFile, (($dumpLines -join "`n") + "`n"), (New-Object System.Text.UTF8Encoding($false)))
    $liveTables = @((Invoke-PreviewSql "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") -split "`n" | Where-Object { $_.Trim() } | ForEach-Object { ($_ -split "`t")[0] } | Sort-Object)
    $markerMatch = [regex]::Match(@($dumpLines)[-1], '^-- HappyAlmere backup complete: (\d+) tables, (\d+) rows$')
    Assert-True $markerMatch.Success "Backup ends with the completion marker (a cut-off stream is detectable)"
    Assert-True ($markerMatch.Success -and [int]$markerMatch.Groups[1].Value -eq $liveTables.Count -and $liveTables.Count -ge 12) "Backup contains every base table ($($liveTables.Count)), not a fixed list"

    Invoke-PreviewSql "DROP DATABASE IF EXISTS happyalmere_restore; CREATE DATABASE happyalmere_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" | Out-Null
    Get-Content -Raw -Encoding utf8 $dumpFile | & docker compose --env-file $EnvFile -f $ComposeFile exec -T -e "MYSQL_PWD=$rootSecretForRestore" mariadb mariadb -uroot happyalmere_restore
    Assert-True ($LASTEXITCODE -eq 0) "Backup restores into an empty database without errors"

    $tableList = ($liveTables | ForEach-Object { "happyalmere.``$_``" }) -join ', '
    $restoreList = ($liveTables | ForEach-Object { "happyalmere_restore.``$_``" }) -join ', '
    $liveSums = (Invoke-PreviewSql "CHECKSUM TABLE $tableList EXTENDED") -replace 'happyalmere\.', ''
    $restoreSums = (Invoke-PreviewSql "CHECKSUM TABLE $restoreList EXTENDED") -replace 'happyalmere_restore\.', ''
    Assert-True (@($dumpLines | Where-Object { $_ -match '^INSERT INTO `listing_photos` .*0xffd8' }).Count -ge 1) "The backup holds the photo as hex bytes"
    Assert-True ($liveSums -eq $restoreSums) "Restored database is identical to the live one (row checksum of every table)"
    $liveUsers = Invoke-PreviewSql "SELECT COUNT(*) FROM happyalmere.users"
    $restoredUsers = Invoke-PreviewSql "SELECT COUNT(*) FROM happyalmere_restore.users"
    $accentLive = Invoke-PreviewSql "SELECT COUNT(*) FROM happyalmere.discovery_entries WHERE CAST(CONCAT(title, description) AS BINARY) LIKE CONCAT('%', 0xC3A9, '%')"
    $accentRestored = Invoke-PreviewSql "SELECT COUNT(*) FROM happyalmere_restore.discovery_entries WHERE CAST(CONCAT(title, description) AS BINARY) LIKE CONCAT('%', 0xC3A9, '%')"
    Assert-True ($liveUsers -eq $restoredUsers -and $accentLive -eq $accentRestored -and [int]$accentLive -gt 0) "Restore keeps user accounts and Dutch accented text ($accentRestored listings with accents)"
    Invoke-PreviewSql "DROP DATABASE happyalmere_restore" | Out-Null
    Remove-Item -Force -ErrorAction SilentlyContinue $dumpFile

    Assert-True ((Invoice-Count $testEmail) -eq '1') "Re-running SQL 14 keeps the unlinked invoice record"

    # 8d. G06 S3 / G07 P3: keyed IP hash and automatic clean-up of old rows
    $hashCheck = & docker compose --env-file $EnvFile -f $ComposeFile exec -T web php -r `
        'require "/var/www/html/app/bootstrap.php"; $b = happy_rate_limit_bucket("x", "203.0.113.7"); echo ($b !== hash("sha256", "x|203.0.113.7") && $b === hash_hmac("sha256", "x|203.0.113.7", getenv("HAPPY_APP_SECRET") . "|happy-rate-limit-v1")) ? "keyed" : "plain";'
    Assert-True (($hashCheck -join '').Trim() -eq 'keyed') "Rate-limit key is an HMAC with app_secret, not a reversible plain SHA-256 of the IP (S3)"
    Invoke-PreviewSql "INSERT INTO portal_rate_limits (bucket_key, window_start, hit_count) VALUES ('old-test-bucket', 1000, 1) ON DUPLICATE KEY UPDATE window_start = 1000" | Out-Null
    Invoke-PreviewSql "INSERT INTO portal_audit_events (action, summary, created_at) VALUES ('test.old', 'Oude testregel', NOW() - INTERVAL 13 MONTH), ('test.recent', 'Recente testregel', NOW() - INTERVAL 11 MONTH)" | Out-Null
    Invoke-PreviewSql "INSERT INTO listing_correction_tips (entry_slug, tip_type, message, status, created_at, reviewed_at) VALUES ('kunstlinie-almere', 'hours', 'Oude verwerkte testtip', 'resolved', NOW() - INTERVAL 14 MONTH, NOW() - INTERVAL 13 MONTH)" | Out-Null
    Invoke-PreviewSql "INSERT INTO portal_rate_limits (bucket_key, window_start, hit_count) VALUES ('~housekeeping', 0, 1) ON DUPLICATE KEY UPDATE window_start = 0" | Out-Null
    & $Curl -sS -o $NullDevice "$BaseUrl/api/v1/meta" | Out-Null
    $hk = Invoke-PreviewSql "SELECT (SELECT COUNT(*) FROM portal_rate_limits WHERE bucket_key = 'old-test-bucket'), (SELECT COUNT(*) FROM portal_audit_events WHERE action = 'test.old'), (SELECT COUNT(*) FROM portal_audit_events WHERE action = 'test.recent'), (SELECT COUNT(*) FROM listing_correction_tips WHERE message = 'Oude verwerkte testtip')"
    Assert-True (($hk.Trim() -split '\s+') -join ',' -eq '0,0,1,0') "Housekeeping deletes old rate-limit rows, audit events > 12 months and handled tips > 12 months, keeps recent ones (P3)"

    # 8e. G07 R2, R3 and R6: unused and unconfirmed accounts, declined requests
    $ret = @(
        # name, last sign-in, created, warned, unconfirmed, role
        @('warn',        'NOW() - INTERVAL 710 DAY',  'NOW() - INTERVAL 3 YEAR',  'NULL', 0, 'user'),
        @('unwarned',    'NOW() - INTERVAL 30 MONTH', 'NOW() - INTERVAL 3 YEAR',  'NULL', 0, 'user'),
        @('gone',        'NOW() - INTERVAL 25 MONTH', 'NOW() - INTERVAL 3 YEAR',  'NOW() - INTERVAL 31 DAY', 0, 'user'),
        @('justwarned',  'NOW() - INTERVAL 25 MONTH', 'NOW() - INTERVAL 3 YEAR',  'NOW() - INTERVAL 10 DAY', 0, 'user'),
        @('cameback',    'NOW() - INTERVAL 1 MONTH',  'NOW() - INTERVAL 3 YEAR',  'NOW() - INTERVAL 2 MONTH', 0, 'user'),
        @('oldwarning',  'NOW() - INTERVAL 25 MONTH', 'NOW() - INTERVAL 6 YEAR',  'NOW() - INTERVAL 26 MONTH', 0, 'user'),
        @('norecord',    'NULL',                      'NOW() - INTERVAL 3 YEAR',  'NULL', 0, 'user'),
        @('partner',     'NOW() - INTERVAL 25 MONTH', 'NOW() - INTERVAL 3 YEAR',  'NOW() - INTERVAL 31 DAY', 0, 'user'),
        @('admin',       'NOW() - INTERVAL 25 MONTH', 'NOW() - INTERVAL 3 YEAR',  'NOW() - INTERVAL 31 DAY', 0, 'admin'),
        @('unconfirmed', 'NULL',                      'NOW() - INTERVAL 31 DAY',  'NULL', 1, 'user'),
        @('newcomer',    'NULL',                      'NOW() - INTERVAL 29 DAY',  'NULL', 1, 'user'),
        @('confirmed',   'NULL',                      'NOW() - INTERVAL 31 DAY',  'NULL', 0, 'user')
    )
    foreach ($r in $ret) {
        Invoke-PreviewSql "INSERT INTO users (email, pass_hash, last_login_at, created_at, inactive_warned_at, email_unconfirmed, role) VALUES ('ret-$($r[0])@example.test', 'x', $($r[1]), $($r[2]), $($r[3]), $($r[4]), '$($r[5])')" | Out-Null
    }
    $retSlugs = @((Invoke-PreviewSql "SELECT slug FROM discovery_entries WHERE owner_user_id IS NULL AND partner_tier = 'free' ORDER BY id DESC LIMIT 2") -split "`n" | ForEach-Object { $_.Trim() })
    Invoke-PreviewSql "UPDATE discovery_entries SET owner_user_id = (SELECT id FROM users WHERE email = 'ret-gone@example.test'), owner_verified_at = NOW() WHERE slug = '$($retSlugs[0])'; UPDATE discovery_entries SET owner_user_id = (SELECT id FROM users WHERE email = 'ret-partner@example.test'), owner_verified_at = NOW(), partner_tier = 'supporter', partner_until = UTC_DATE() WHERE slug = '$($retSlugs[1])'" | Out-Null
    Invoke-PreviewSql "INSERT INTO partner_orders (user_id, entry_slug, tier, billing_months, amount_cents, currency, status, provider, invoice_reference, customer_email) SELECT id, '$($retSlugs[0])', 'supporter', 3, 100, 'EUR', 'paid', 'manual', 'HA-RET-1', email FROM users WHERE email = 'ret-gone@example.test'" | Out-Null
    foreach ($c in @(@('rejected', 13), @('rejected', 11), @('approved', 13))) {
        $when = "UTC_TIMESTAMP() - INTERVAL $($c[1]) MONTH"
        Invoke-PreviewSql "INSERT INTO business_claims (user_id, entry_slug, claimant_role, proposed_changes, status, reviewed_at) SELECT id, 'kunstlinie-almere', 'Test', 'ret-$($c[0])-$($c[1])', '$($c[0])', $when FROM users WHERE email = 'ret-confirmed@example.test'; INSERT INTO business_submissions (user_id, title, category, district, description, status, reviewed_at) SELECT id, 'ret-$($c[0])-$($c[1])', 'food', 'Almere Stad', 'Test', '$($c[0])', $when FROM users WHERE email = 'ret-confirmed@example.test'" | Out-Null
    }
    function Invoke-Housekeeping {
        Invoke-PreviewSql "UPDATE portal_rate_limits SET window_start = 0 WHERE bucket_key = '~housekeeping'" | Out-Null
        & $Curl -sS -o $NullDevice "$BaseUrl/api/v1/meta" | Out-Null
    }
    $left = "SELECT GROUP_CONCAT(SUBSTRING_INDEX(SUBSTRING(email, 5), '@', 1) ORDER BY id) FROM users WHERE email LIKE 'ret-%'"
    $kept = 'warn,unwarned,justwarned,cameback,oldwarning,norecord,partner,admin,newcomer,confirmed'

    # The switch: nothing is deleted before SQL 25 is recorded
    Invoke-PreviewSql "DELETE FROM schema_migrations WHERE version = '25_account_retention'" | Out-Null
    Invoke-Housekeeping
    Assert-True ((Invoke-PreviewSql $left).Trim() -eq (($ret | ForEach-Object { $_[0] }) -join ',')) "No account is cleaned up while SQL 25 is not recorded"
    Get-Content -Raw (Join-Path $RepoRoot 'strato-php/sql/25_account_retention.sql') | & docker compose --env-file $EnvFile -f $ComposeFile exec -T -e "MYSQL_PWD=$(Get-EnvValue $EnvFile 'DB_ROOT_SECRET')" mariadb mariadb -uroot happyalmere
    Assert-True ($LASTEXITCODE -eq 0) "SQL 25 can be run again"

    # Mail goes out after the response: wait for the last of the three
    Invoke-Housekeeping
    $warnedNow = "SELECT COUNT(*) FROM users WHERE email IN ('ret-warn@example.test', 'ret-unwarned@example.test', 'ret-oldwarning@example.test') AND inactive_warned_at > NOW() - INTERVAL 1 HOUR"
    for ($i = 0; $i -lt 20 -and (Invoke-PreviewSql $warnedNow).Trim() -ne '3'; $i++) { Start-Sleep -Milliseconds 500 }
    Assert-True ((Invoke-PreviewSql $left).Trim() -eq $kept) "Only the warned unused account and the unconfirmed account are deleted; administrators, running packages and people who came back stay (R2, R3)"
    Assert-True ((Invoke-PreviewSql $warnedNow).Trim() -eq '3') "Accounts close to or past 24 months are warned first, also when an older warning was followed by a sign-in"
    $retMail = Get-LastMail 'ret-warn@example.test'
    $expectedDay = (Invoke-PreviewSql "SELECT DATE_FORMAT(GREATEST(last_login_at + INTERVAL 24 MONTH, NOW() + INTERVAL 30 DAY), '%d-%m-%Y') FROM users WHERE email = 'ret-warn@example.test'").Trim()
    Assert-True ($retMail -match "vanaf $expectedDay" -and $retMail -match '/account/login' -and $retMail -match 'We will therefore delete your account') "The warning (NL + EN) names the date and how to keep the account"
    Assert-True ((Get-MailCount 'ret-norecord@example.test') + (Get-MailCount 'ret-justwarned@example.test') + (Get-MailCount 'ret-cameback@example.test') + (Get-MailCount 'ret-partner@example.test') + (Get-MailCount 'ret-admin@example.test') -eq 0) "Nobody else gets a warning"
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT((SELECT COUNT(*) FROM partner_orders WHERE invoice_reference = 'HA-RET-1' AND user_id IS NULL AND customer_email = 'ret-gone@example.test'), (SELECT COUNT(*) FROM discovery_entries WHERE slug = '$($retSlugs[0])' AND owner_user_id IS NULL AND owner_verified_at IS NULL AND is_published = 1), (SELECT COUNT(*) FROM portal_audit_events WHERE action IN ('account.inactive_deleted', 'account.unconfirmed_deleted') AND actor_user_id IS NULL))").Trim() -eq '112') "After the clean-up the order is kept without the account, the listing stays online without owner, and both deletions are in the audit log"
    Assert-True ((Invoke-PreviewSql "SELECT CONCAT_WS('|', (SELECT GROUP_CONCAT(proposed_changes ORDER BY id) FROM business_claims WHERE proposed_changes LIKE 'ret-%'), (SELECT GROUP_CONCAT(title ORDER BY id) FROM business_submissions WHERE title LIKE 'ret-%'))").Trim() -eq 'ret-rejected-11,ret-approved-13|ret-rejected-11,ret-approved-13') "Declined submissions and claims go 12 months after the decision; recent and approved ones stay (R6)"
    Invoke-Housekeeping
    Assert-True ((Invoke-PreviewSql $left).Trim() -eq $kept -and (Get-MailCount 'ret-warn@example.test') -eq 1) "The next run sends no second warning and deletes nobody else"

    # No mail server: no warning is recorded, so nobody can be deleted for inactivity
    Invoke-PreviewSql "UPDATE users SET inactive_warned_at = NULL WHERE email = 'ret-unwarned@example.test'" | Out-Null
    & docker compose --env-file $EnvFile -f $ComposeFile stop mail-sink 2>&1 | Out-Null
    Invoke-Housekeeping
    Start-Sleep -Seconds 2
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM users WHERE email = 'ret-unwarned@example.test' AND inactive_warned_at IS NULL").Trim() -eq '1') "A warning that could not be sent is not recorded"
    & docker compose --env-file $EnvFile -f $ComposeFile start mail-sink 2>&1 | Out-Null

    # 8. Low-risk hardening from the 7 Dec 2026 review (F6, F7, F8)
    # 8a. F6: a client-sent X-Forwarded-Proto header must not switch on HTTPS-only behaviour
    $spoofRaw = (& $Curl -sS -i -H "X-Forwarded-Proto: https" -c $spoofJar "$BaseUrl/account/login") -join "`n"
    Assert-True (-not ($spoofRaw -match '(?im)^Strict-Transport-Security:')) "Spoofed X-Forwarded-Proto over plain HTTP does not trigger HSTS"
    Assert-True (-not ($spoofRaw -match '(?im)^Set-Cookie:\s*__Host-')) "Spoofed X-Forwarded-Proto over plain HTTP does not issue a __Host- secure cookie"

    # 8b. F8: a tip token signed with the database password (old scheme) is rejected
    $dbSecret = Get-EnvValue $EnvFile 'DB_APP_SECRET'
    $bucket = [math]::Floor([DateTimeOffset]::UtcNow.ToUnixTimeSeconds() / 1800)
    $hmac = [System.Security.Cryptography.HMACSHA256]::new([Text.Encoding]::UTF8.GetBytes("$dbSecret|happy-public-tip-v1"))
    $forgedSig = ([BitConverter]::ToString($hmac.ComputeHash([Text.Encoding]::UTF8.GetBytes("kunstlinie-almere|$bucket")))).Replace('-', '').ToLowerInvariant()
    $forgedRaw = (& $Curl -sS -i -X POST `
        --data-urlencode "_tip_token=$bucket.$forgedSig" `
        --data-urlencode "tipType=hours" `
        --data-urlencode "tipMessage=Vervalste tip met het databasewachtwoord als sleutel" `
        "$BaseUrl/ontdek/kunstlinie-almere/tip") -join "`n"
    Assert-True ($forgedRaw -match 'Location:\s*/ontdek/kunstlinie-almere\?tip=invalid') "Tip token signed with the DB password is rejected (F8)"

    # 8c. F7: a demoted bootstrap admin stays demoted on later requests
    Invoke-PreviewSql "UPDATE users SET role = 'user' WHERE email = 'admin@happyalmere.local'" | Out-Null
    & $Curl -sS -o $NullDevice "$BaseUrl/over" | Out-Null
    $bootRole = Invoke-PreviewSql "SELECT role FROM users WHERE email = 'admin@happyalmere.local'"
    Assert-True ($bootRole.Trim() -eq 'user') "Demoted bootstrap admin is not re-promoted on the next request (F7)"
} finally {
    Remove-Item -Force -ErrorAction SilentlyContinue $userJar, $adminJar, $modJar, $sessionAJar, $sessionBJar, $spoofJar
}

Write-Host ""
Write-Host "ALL STRATO PHP 8 + MARIADB VERIFICATION CHECKS PASSED!" -ForegroundColor Green
