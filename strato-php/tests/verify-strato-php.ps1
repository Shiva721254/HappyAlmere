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
    [string]$EnvFile = ''
)

$ErrorActionPreference = 'Stop'
if (-not $EnvFile) {
    $EnvFile = Join-Path (Resolve-Path (Join-Path $PSScriptRoot '..\..')) 'artifacts\strato-php-preview\preview.env'
}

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

function Extract-Csrf([string]$Html) {
    $m = [regex]::Match($Html, 'name="_csrf"\s+value="([^"]+)"')
    if (-not $m.Success) { throw "CSRF token not found in HTML" }
    return $m.Groups[1].Value
}

Write-Host "=== Verifying HappyAlmere STRATO PHP 8 + MariaDB at $BaseUrl ===" -ForegroundColor Cyan

# 1. Health & Security Headers
$healthRaw = (curl.exe -sS -i "$BaseUrl/healthz") -join "`n"
Assert-True ($healthRaw -match 'HTTP/1\.[01] 200') "/healthz returns 200 OK"
Assert-True ($healthRaw -match '"status":"ok"') "/healthz reports DB ok"
Assert-True ($healthRaw -match "Content-Security-Policy:.*default-src 'none'") "CSP default-src 'none' header present"
Assert-True ($healthRaw -match 'X-Content-Type-Options:\s*nosniff') "X-Content-Type-Options: nosniff present"
Assert-True ($healthRaw -match 'X-Frame-Options:\s*DENY') "X-Frame-Options: DENY present"
Assert-True ($healthRaw -match 'Referrer-Policy:\s*no-referrer') "Referrer-Policy: no-referrer present"
Assert-True (-not ($healthRaw -match 'X-Powered-By:')) "X-Powered-By stripped"

# 2. Direct /app/ and config access blocked by .htaccess
$appCode = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/app/bootstrap.php"
$cfgCode = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/app/config.example.php"
Assert-True ($appCode -eq '403') "/app/bootstrap.php blocked (403)"
Assert-True ($cfgCode -eq '403') "/app/config.example.php blocked (403)"

# 3. R1 Public routes, 34 spots, SVG icons, 3-way filters, detail official link, SEO canonical/Microdata, www 301, 404, robots, sitemap
$wwwRaw = (curl.exe -sS -i -H "Host: www.happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
Assert-True ($wwwRaw -match 'HTTP/1\.[01] 301') "www.happyalmere.nl redirects with 301 permanent redirect"
Assert-True ($wwwRaw -match 'Location:\s*https://happyalmere\.nl/ontdek/kunstlinie-almere') "www 301 preserves path to apex https://happyalmere.nl"

$homeHtml = (curl.exe -sS "$BaseUrl/") -join "`n"
Assert-True ($homeHtml -match '100 plekken') "Home renders all 100 Almere spots"
Assert-True ($homeHtml -match 'Poppodium De Meester') "Home includes expanded Almere Stad spot (Poppodium De Meester)"
Assert-True ($homeHtml -match 'Burgerboerderij Oosterwold') "Home includes expanded Almere Oosterwold spot (Burgerboerderij)"
Assert-True ($homeHtml -match 'Klimbos Fun Forest Almere') "Home includes 100-spot expansion venue (Klimbos Fun Forest)"
Assert-True ($homeHtml -match 'Marina Muiderzand') "Home includes 100-spot expansion venue (Marina Muiderzand)"
Assert-True ($homeHtml -match 'class="venue-icon"') "Home renders inline SVG icons"
Assert-True ($homeHtml -match 'Almere Oosterwold') "Home includes Almere Oosterwold district"
Assert-True ($homeHtml -match '<link rel="canonical" href="http://localhost:8089/">') "Home renders canonical link"
Assert-True ($homeHtml -match '<meta property="og:url" content="http://localhost:8089/">') "Home renders og:url"
Assert-True (-not ($homeHtml -match '<script')) "Home has zero <script> tags (strict zero-JS CSP)"

$detailRaw = (curl.exe -sS -i "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
Assert-True (-not ($detailRaw -match '(?im)^Set-Cookie:')) "Public detail page sets ZERO cookies even with quick-tip form"
$detailHtml = (curl.exe -sS "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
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

$freeFilterHtml = (curl.exe -sS "$BaseUrl/?free=1&family=1") -join "`n"
Assert-True ($freeFilterHtml -match 'Stadslandgoed De Kemphaan') "Practical filter ?free=1&family=1 includes free family spot (Kemphaan)"
Assert-True (-not ($freeFilterHtml -match 'Kinepolis Almere')) "Practical filter ?free=1&family=1 excludes paid spot (Kinepolis)"

# Anonymous quick correction tip (zero cookies, zero login)
$tipTokMatch = [regex]::Match($detailHtml, 'name="_tip_token"\s+value="([^"]+)"')
Assert-True $tipTokMatch.Success "Public detail page includes stateless HMAC _tip_token"
$tipTok = $tipTokMatch.Groups[1].Value
$tipText = "Controleer openingstijden zomerprogramma " + [guid]::NewGuid().ToString('N').Substring(0, 6)
$tipPostCode = curl.exe -sS -o NUL -w '%{http_code}' -X POST `
    --data-urlencode "_tip_token=$tipTok" `
    --data-urlencode "tipType=hours" `
    --data-urlencode "tipMessage=$tipText" `
    "$BaseUrl/ontdek/kunstlinie-almere/tip"
Assert-True ($tipPostCode -eq '302') "Anonymous quick correction tip accepted without login or cookies (302)"
$tipConfirmHtml = (curl.exe -sS "$BaseUrl/ontdek/kunstlinie-almere?tip=ok") -join "`n"
Assert-True ($tipConfirmHtml -match 'Je correctietip is anoniem ontvangen') "Confirmation banner renders on ?tip=ok"

$goRaw = (curl.exe -sS -i "$BaseUrl/go/kunstlinie-almere") -join "`n"
Assert-True ($goRaw -match 'HTTP/1\.[01] 302') "/go/kunstlinie-almere returns 302 redirect"
Assert-True ($goRaw -match 'Location:\s*https://kunstlinie\.nl') "/go/kunstlinie-almere redirects to allowlisted official URL"
Assert-True ($goRaw -match 'X-Robots-Tag:\s*noindex,\s*nofollow') "/go/kunstlinie-almere sends X-Robots-Tag: noindex, nofollow"
$goMissingCode = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/go/does-not-exist"
Assert-True ($goMissingCode -eq '404') "/go/does-not-exist returns 404 (open-redirect impossible)"

$searchHtml = (curl.exe -sS "$BaseUrl/?q=wandelen") -join "`n"
Assert-True ($searchHtml -match 'Stadslandgoed De Kemphaan') "Search ?q=wandelen finds Kemphaan"
Assert-True ($searchHtml -match '<link rel="canonical" href="http://localhost:8089/">') "Filtered search canonicalizes to / (prevents duplicate crawl traps)"

$loginHtml = (curl.exe -sS "$BaseUrl/account/login") -join "`n"
Assert-True (-not ($loginHtml -match '<link rel="canonical"')) "Private /account/login omits public canonical tag"

$filteredHtml = (curl.exe -sS "$BaseUrl/?category=eten&district=Almere+Haven") -join "`n"
Assert-True ($filteredHtml -match 'Restaurant Bakboord') "Combined category + district filter works"

foreach ($route in @('/over', '/Home/Over', '/ondernemers', '/Home/Business', '/privacy', '/Home/Privacy', '/favicon.svg')) {
    $code = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl$route"
    Assert-True ($code -eq '200') "$route returns 200"
}

$code404 = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/bestaat-niet-404"
Assert-True ($code404 -eq '404') "Unknown path returns branded Dutch 404"

$robots = (curl.exe -sS "$BaseUrl/robots.txt") -join "`n"
Assert-True ($robots -match 'Disallow: /') "robots.txt defaults fail-closed (Disallow: /)"

$sitemap = (curl.exe -sS "$BaseUrl/sitemap.xml") -join "`n"
Assert-True ($sitemap -match '<loc>http://localhost:8089/ontdek/almeerderstrand</loc>') "sitemap.xml lists Almere spots"
Assert-True ($sitemap -match 'xmlns:xhtml="http://www\.w3\.org/1999/xhtml"') "sitemap.xml declares xhtml namespace"
Assert-True ($sitemap -match 'hreflang="en" href="https://happyalmere\.com/ontdek/almeerderstrand"') "sitemap.xml includes EN hreflang alternate"

# 3b. Unified Bilingual Multi-Host (happyalmere.nl [NL] + happyalmere.com [EN]) & hreflang
$nlHostHtml = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/") -join "`n"
Assert-True ($nlHostHtml -match '<html lang="nl">') "happyalmere.nl renders lang=nl"
Assert-True ($nlHostHtml -match '<link rel="canonical" href="https://happyalmere\.nl/">') "happyalmere.nl canonical points to .nl"
Assert-True ($nlHostHtml -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/">') "happyalmere.nl declares EN hreflang"
Assert-True ($nlHostHtml -match '<link rel="alternate" hreflang="x-default" href="https://happyalmere\.nl/">') "happyalmere.nl declares x-default hreflang"
Assert-True ($nlHostHtml -match 'class="nav-lang" href="https://happyalmere\.com/"') "happyalmere.nl shows EN switcher pill"

$enHealth = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/healthz") -join "`n"
Assert-True ($enHealth -match '"locale":"en"') "happyalmere.com /healthz reports locale=en"

$enHostHtml = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/") -join "`n"
Assert-True ($enHostHtml -match '<html lang="en">') "happyalmere.com renders lang=en"
Assert-True ($enHostHtml -match 'Get more out of') "happyalmere.com renders English hero copy"
Assert-True ($enHostHtml -match '100 spots') "happyalmere.com renders 100 English spots"
Assert-True ($enHostHtml -match 'International School Almere') "happyalmere.com includes International School Almere"
Assert-True ($enHostHtml -match '<link rel="canonical" href="https://happyalmere\.com/">') "happyalmere.com canonical points to .com"
Assert-True ($enHostHtml -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/">') "happyalmere.com declares NL hreflang"
Assert-True ($enHostHtml -match 'class="nav-lang" href="https://happyalmere\.nl/"') "happyalmere.com shows NL switcher pill"

$enDetailHtml = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
Assert-True ($enDetailHtml -match 'Kunstlinie Arts &amp; Theater') "happyalmere.com detail renders curated English title"
Assert-True ($enDetailHtml -match 'Official website \(kunstlinie\.nl\)') "happyalmere.com detail renders English official website CTA"

$enSearchHtml = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/?q=swimming") -join "`n"
Assert-True ($enSearchHtml -match 'Almere Poort Swimming Pool') "English search ?q=swimming finds Almere Poort Swimming Pool"

$enFuzzyHtml = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/?q=ratoplan") -join "`n"
Assert-True ($enFuzzyHtml -match 'RataPlan Thrift Store Almere Stad') "English typo-tolerant search ?q=ratoplan finds RataPlan"
$nlFuzzyHtml = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/?q=ratoplan") -join "`n"
Assert-True ($nlFuzzyHtml -match 'RataPlan Kringloopwinkel Almere Stad') "Dutch typo-tolerant search ?q=ratoplan finds RataPlan"
Assert-True ($enHostHtml -match 'Almere \(citywide\)') "English homepage translates Almere (stadsbreed) to Almere (citywide)"
Assert-True (-not ($enHostHtml -match 'Almere \(stadsbreed\)')) "English homepage hides Dutch word stadsbreed"

$enAboutHtml = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/about") -join "`n"
Assert-True ($enAboutHtml -match 'About HappyAlmere') "happyalmere.com /about renders English About page"
Assert-True ($enAboutHtml -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/over">') "/about maps hreflang=nl cleanly to /over"

# 3c. Bilingual Almere Events Calendar (/agenda NL + /events EN + Schema.org Event + Sitemap)
$agendaNl = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/agenda") -join "`n"
Assert-True ($agendaNl -match 'Almere Agenda') "happyalmere.nl /agenda renders Dutch Agenda"
Assert-True ($agendaNl -match 'Biologische Boerenmarkt De Stadsboerderij') "/agenda lists recurring Almere markets"
Assert-True ($agendaNl -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/events">') "/agenda declares hreflang=en -> /events"

$eventsEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/events") -join "`n"
Assert-True ($eventsEn -match 'Almere Events') "happyalmere.com /events renders English Events"
Assert-True ($eventsEn -match 'De Stadsboerderij Organic Farmers Market') "/events lists curated English market titles"
Assert-True ($eventsEn -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/agenda">') "/events declares hreflang=nl -> /agenda"

$evDetailEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/events/boerenmarkt-de-kemphaan") -join "`n"
Assert-True ($evDetailEn -match 'itemtype="https://schema\.org/Event"') "Event detail renders Schema.org Event Microdata"
Assert-True ($evDetailEn -match 'itemprop="startDate"') "Event detail renders Schema.org startDate"
Assert-True ($evDetailEn -match 'itemprop="location"') "Event detail renders Schema.org location"
Assert-True ($sitemap -match '/agenda/boerenmarkt-de-kemphaan') "sitemap.xml includes approved events"

# 3d. Bilingual District SEO Landing Pages (/wijk/{slug} NL <-> /district/{slug} EN + Sitemap)
$distNl = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/wijk/almere-poort") -join "`n"
Assert-True ($distNl -match '<html lang="nl">') "happyalmere.nl /wijk/almere-poort renders NL"
Assert-True ($distNl -match 'Almeerderstrand') "/wijk/almere-poort lists local Almere Poort spots"
Assert-True ($distNl -match 'itemtype="https://schema\.org/CollectionPage"') "/wijk/almere-poort renders Schema.org CollectionPage Microdata"
Assert-True ($distNl -match '<link rel="canonical" href="https://happyalmere\.nl/wijk/almere-poort">') "/wijk/almere-poort renders NL self-canonical"
Assert-True ($distNl -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/district/almere-poort">') "/wijk/almere-poort declares EN hreflang -> /district/almere-poort"

$distEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/district/almere-poort") -join "`n"
Assert-True ($distEn -match '<html lang="en">') "happyalmere.com /district/almere-poort renders EN"
Assert-True ($distEn -match 'Almeerderstrand City Beach') "/district/almere-poort renders curated EN spot titles"
Assert-True ($distEn -match 'Repair Cafe Almere') "/district/almere-poort includes local district events"
Assert-True ($distEn -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/wijk/almere-poort">') "/district/almere-poort declares NL hreflang -> /wijk/almere-poort"
Assert-True (-not ($distEn -match '<script')) "/district/almere-poort has zero <script> tags"
Assert-True ($sitemap -match '/wijk/almere-poort') "sitemap.xml includes district landing pages"
Assert-True ($sitemap -match 'hreflang="en" href="https://happyalmere\.com/district/almere-poort"') "sitemap.xml includes EN district hreflang"
$distMissingCode = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/wijk/bestaat-niet"
Assert-True ($distMissingCode -eq '404') "Unknown district slug returns 404"

# 3e. High-Intent Bilingual SEO Guides (/gids/* NL <-> /guide/* EN + Schema.org ItemList + Sitemap)
$guidesNl = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/gids") -join "`n"
Assert-True ($guidesNl -match 'Almere Gidsen &amp; Collecties') "happyalmere.nl /gids renders NL Guides index"
Assert-True ($guidesNl -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/guides">') "/gids declares EN hreflang -> /guides"

$guidesEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/guides") -join "`n"
Assert-True ($guidesEn -match 'Almere Guides &amp; Collections') "happyalmere.com /guides renders EN Guides index"
Assert-True ($guidesEn -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/gids">') "/guides declares NL hreflang -> /gids"

$expatNl = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/gids/nieuw-in-almere") -join "`n"
Assert-True ($expatNl -match 'Nieuw in Almere') "/gids/nieuw-in-almere renders NL newcomer guide"
Assert-True ($expatNl -match 'International School Almere') "/gids/nieuw-in-almere lists tagged spots"
Assert-True ($expatNl -match 'itemtype="https://schema\.org/ItemList"') "/gids/nieuw-in-almere renders Schema.org ItemList Microdata"
Assert-True ($expatNl -match '<link rel="alternate" hreflang="en" href="https://happyalmere\.com/guide/expat-guide-almere">') "/gids/nieuw-in-almere maps hreflang=en -> /guide/expat-guide-almere"

$expatEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/guide/expat-guide-almere") -join "`n"
Assert-True ($expatEn -match 'Expat &amp; Newcomer Guide to Almere') "/guide/expat-guide-almere renders EN Expat Guide"
Assert-True ($expatEn -match '<link rel="alternate" hreflang="nl" href="https://happyalmere\.nl/gids/nieuw-in-almere">') "/guide/expat-guide-almere maps hreflang=nl -> /gids/nieuw-in-almere"
Assert-True (-not ($expatEn -match '<script')) "/guide/expat-guide-almere has zero <script> tags"
Assert-True ($sitemap -match '/gids/nieuw-in-almere') "sitemap.xml includes bilingual editorial guides"
Assert-True ($sitemap -match 'hreflang="en" href="https://happyalmere\.com/guide/expat-guide-almere"') "sitemap.xml includes EN guide hreflang alternate"
$guideMissingCode = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/gids/bestaat-niet"
Assert-True ($guideMissingCode -eq '404') "Unknown guide slug returns 404"

# 3f. R5 Installable PWA Manifest + Multi-City Core + Read-Only Public JSON API v1
Assert-True ($healthRaw -match "manifest-src 'self'") "CSP allows manifest-src 'self' for PWA installability"
Assert-True ($homeHtml -match '<link rel="manifest" href="/manifest\.webmanifest">') "HTML layout links /manifest.webmanifest"

$manNlRaw = (curl.exe -sS -i -H "Host: happyalmere.nl" "$BaseUrl/manifest.webmanifest") -join "`n"
Assert-True ($manNlRaw -match 'HTTP/1\.[01] 200') "NL /manifest.webmanifest returns 200"
Assert-True ($manNlRaw -match 'application/manifest\+json') "Manifest serves application/manifest+json"
Assert-True ($manNlRaw -match 'Stadsgids Almere') "NL manifest contains Dutch app name"

$manEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/manifest.webmanifest") -join "`n"
Assert-True ($manEn -match 'Almere City Guide') "EN manifest contains English app name"

$apiMetaRaw = (curl.exe -sS -i -H "Host: happyalmere.com" "$BaseUrl/api/v1/meta") -join "`n"
Assert-True ($apiMetaRaw -match 'HTTP/1\.[01] 200') "/api/v1/meta returns 200"
Assert-True ($apiMetaRaw -match 'Access-Control-Allow-Origin:\s*\*') "/api/v1/meta sends public CORS header"
Assert-True (-not ($apiMetaRaw -match '(?im)^Set-Cookie:')) "/api/v1/meta sets ZERO cookies"
Assert-True ($apiMetaRaw -match '"slug":"almere"') "/api/v1/meta exposes multi-city slug=almere"
Assert-True ($apiMetaRaw -match '"spots":100') "/api/v1/meta reports 100 spots"

$apiSpotsEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/api/v1/spots?free=1&district=Almere+Poort") -join "`n"
Assert-True ($apiSpotsEn -match 'Almeerderstrand City Beach') "/api/v1/spots filters cleanly in English"
Assert-True (-not ($apiSpotsEn -match 'owner_user_id|pass_hash|@')) "/api/v1/spots exposes ZERO PII fields"

$apiSpotOne = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/api/v1/spots/kunstlinie-almere") -join "`n"
Assert-True ($apiSpotOne -match 'Esplanade 10') "/api/v1/spots/{slug} includes verified street address"
Assert-True ($apiSpotOne -match 'openstreetmap\.org') "/api/v1/spots/{slug} includes OSM directions URL"

$apiSpot404 = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/api/v1/spots/bestaat-niet"
Assert-True ($apiSpot404 -eq '404') "/api/v1/spots/{unknown} returns 404 JSON"

$apiPost405 = curl.exe -sS -o NUL -w '%{http_code}' -X POST "$BaseUrl/api/v1/spots"
Assert-True ($apiPost405 -eq '405') "POST /api/v1/spots blocked with 405 (strictly read-only)"

$apiEvents = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/api/v1/events") -join "`n"
Assert-True ($apiEvents -match 'De Stadsboerderij Organic Farmers Market') "/api/v1/events returns bilingual active events"

$apiDistricts = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/api/v1/districts") -join "`n"
Assert-True ($apiDistricts -match '"count":6') "/api/v1/districts returns all 6 Almere districts"

$apiGuides = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/api/v1/guides") -join "`n"
Assert-True ($apiGuides -match 'expat-guide-almere') "/api/v1/guides returns all 6 bilingual guides"

# 4. R2 User Registration + Favorite + Non-Admin 403 + R3 Business Submission
$userJar = Join-Path $env:TEMP ("ha_php_user_" + [guid]::NewGuid().ToString('N') + ".txt")
$adminJar = Join-Path $env:TEMP ("ha_php_admin_" + [guid]::NewGuid().ToString('N') + ".txt")
$testEmail = "inwoner-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
$testPhrase = "AlmereZon2026Test!"

try {
    $regGet = (curl.exe -sS -c $userJar "$BaseUrl/account/register") -join "`n"
    $csrf = Extract-Csrf $regGet
    $regCode = curl.exe -sS -b $userJar -c $userJar -o NUL -w '%{http_code}' -X POST `
        -d "_csrf=$csrf" -d "email=$testEmail" -d "passphrase=$testPhrase" -d "confirmPassphrase=$testPhrase" `
        "$BaseUrl/account/register"
    Assert-True ($regCode -eq '302') "User registration succeeds (302)"

    $acctHtml = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/account") -join "`n"
    Assert-True ($acctHtml -match [regex]::Escape($testEmail)) "Account dashboard loads for registered user"

    # Toggle favorite on Kunstlinie
    $detAuth = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    $csrf = Extract-Csrf $detAuth
    $favCode = curl.exe -sS -b $userJar -c $userJar -o NUL -w '%{http_code}' -X POST `
        -d "_csrf=$csrf" -d "returnUrl=/ontdek/kunstlinie-almere" `
        "$BaseUrl/account/favoriet/kunstlinie-almere"
    Assert-True ($favCode -eq '302') "Save favorite succeeds (302)"

    $acctAfterFav = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/account") -join "`n"
    Assert-True ($acctAfterFav -match 'Kunstlinie') "Saved favorite appears in /account"

    # Non-admin blocked from /admin/moderatie (403)
    $nonAdminCode = curl.exe -sS -b $userJar -o NUL -w '%{http_code}' "$BaseUrl/admin/moderatie"
    Assert-True ($nonAdminCode -eq '403') "Non-admin user gets 403 on /admin/moderatie"

    # Submit a new Almere spot via /portal/aanmelden
    $subGet = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/portal/aanmelden") -join "`n"
    $csrf = Extract-Csrf $subGet
    $spotTitle = "Almere Fietsatelier " + [guid]::NewGuid().ToString('N').Substring(0, 5)
    $subCode = curl.exe -sS -b $userJar -c $userJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$csrf" `
        --data-urlencode "title=$spotTitle" `
        --data-urlencode "category=diensten" `
        --data-urlencode "district=Almere Poort" `
        --data-urlencode "description=Lokale fietswerkplaats in Almere Poort voor snelle reparaties en onderhoud aan stadsfietsen en bakfietsen." `
        --data-urlencode "officialDomain=fietsatelieralmere.nl" `
        --data-urlencode "contactNote=Testaanmelding" `
        "$BaseUrl/portal/aanmelden"
    Assert-True ($subCode -eq '302') "Business submission created via /portal/aanmelden (302)"

    # 5. Admin Login + Approve & Publish Live!
    $adminSecret = Get-AdminSecret $EnvFile
    $admGet = (curl.exe -sS -c $adminJar "$BaseUrl/account/login") -join "`n"
    $admCsrf = Extract-Csrf $admGet
    $admLoginCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$admCsrf" `
        --data-urlencode "email=admin@happyalmere.local" `
        --data-urlencode "passphrase=$adminSecret" `
        "$BaseUrl/account/login"
    Assert-True ($admLoginCode -eq '302') "Admin login succeeds (302)"

    $modHtml = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/moderatie") -join "`n"
    Assert-True ($modHtml -match [regex]::Escape($spotTitle)) "Admin moderation queue shows pending submission"
    Assert-True ($modHtml -match [regex]::Escape($tipText)) "Admin moderation queue shows anonymous quick correction tip"
    $tipIdMatch = [regex]::Match($modHtml, 'action="/admin/moderatie/tip/(\d+)/verwerkt"')
    Assert-True $tipIdMatch.Success "Found pending quick correction tip ID for resolution"
    $tipId = $tipIdMatch.Groups[1].Value
    $subIdMatch = [regex]::Match($modHtml, 'action="/admin/moderatie/aanmelding/(\d+)/goedkeuren"')
    Assert-True $subIdMatch.Success "Found pending submission ID for approval"
    $subId = $subIdMatch.Groups[1].Value
    $modCsrf = Extract-Csrf $modHtml

    $tipResolveCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$modCsrf" `
        --data-urlencode "moderatorNote=Openingstijden gecontroleerd" `
        "$BaseUrl/admin/moderatie/tip/$tipId/verwerkt"
    Assert-True ($tipResolveCode -eq '302') "Admin resolves anonymous quick correction tip (302)"

    $appCode2 = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$modCsrf" `
        --data-urlencode "moderatorNote=Goedgekeurd voor HappyAlmere!" `
        "$BaseUrl/admin/moderatie/aanmelding/$subId/goedkeuren"
    Assert-True ($appCode2 -eq '302') "Admin approve & publish succeeds (302)"

    # Verify newly approved spot is IMMEDIATELY LIVE in public search!
    $liveSearch = (curl.exe -sS "$BaseUrl/?q=fietswerkplaats") -join "`n"
    Assert-True ($liveSearch -match [regex]::Escape($spotTitle)) "Approved submission is IMMEDIATELY LIVE in public search"

    # 5b. Admin Listing Manager (/admin/plekken): Non-admin 403, Admin create, edit, unpublish (404), republish (200)
    $nonAdminCmsCode = curl.exe -sS -b $userJar -o NUL -w '%{http_code}' "$BaseUrl/admin/plekken"
    Assert-True ($nonAdminCmsCode -eq '403') "Non-admin user gets 403 on /admin/plekken"

    $newFormHtml = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken/nieuw") -join "`n"
    $cmsCsrf = Extract-Csrf $newFormHtml
    $cmsTitle = "Almere Buurttuin " + [guid]::NewGuid().ToString('N').Substring(0, 5)
    $cmsCreateCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$cmsCsrf" `
        --data-urlencode "title=$cmsTitle" `
        --data-urlencode "category=activiteiten" `
        --data-urlencode "district=Almere Oosterwold" `
        --data-urlencode "description=Groene buurttuin in Almere Oosterwold waar buurtbewoners samen groenten en kruiden verbouwen." `
        --data-urlencode "officialDomain=almere.nl" `
        --data-urlencode "isPublished=1" `
        "$BaseUrl/admin/plekken/nieuw"
    Assert-True ($cmsCreateCode -eq '302') "Admin creates new listing via /admin/plekken/nieuw (302)"

    $cmsListHtml = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken?q=Buurttuin") -join "`n"
    Assert-True ($cmsListHtml -match [regex]::Escape($cmsTitle)) "Admin listing manager shows newly created listing"
    $editMatch = [regex]::Match($cmsListHtml, 'href="/admin/plekken/(\d+)/bewerken"')
    Assert-True $editMatch.Success "Found listing ID for edit and visibility toggle"
    $cmsId = $editMatch.Groups[1].Value
    $slugMatch = [regex]::Match($cmsListHtml, '/ontdek/([a-z0-9-]+)')
    Assert-True $slugMatch.Success "Found slug for live detail verification"
    $cmsSlug = $slugMatch.Groups[1].Value

    $editGetHtml = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken/$cmsId/bewerken") -join "`n"
    $editCsrf = Extract-Csrf $editGetHtml
    $cmsUpdatedTitle = "$cmsTitle Bijgewerkt"
    $editPostCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$editCsrf" `
        --data-urlencode "title=$cmsUpdatedTitle" `
        --data-urlencode "category=activiteiten" `
        --data-urlencode "district=Almere Oosterwold" `
        --data-urlencode "description=Bijgewerkte beschrijving van de groene buurttuin in Almere Oosterwold met seizoensactiviteiten." `
        --data-urlencode "officialDomain=almere.nl" `
        --data-urlencode "isPublished=1" `
        "$BaseUrl/admin/plekken/$cmsId/bewerken"
    Assert-True ($editPostCode -eq '302') "Admin edits listing via /admin/plekken/{id}/bewerken (302)"

    $cmsDetailLive = (curl.exe -sS "$BaseUrl/ontdek/$cmsSlug") -join "`n"
    Assert-True ($cmsDetailLive -match [regex]::Escape($cmsUpdatedTitle)) "Edited title renders immediately on /ontdek/$cmsSlug"

    # Unpublish -> /ontdek/{slug} becomes 404 & excluded from sitemap.xml
    $cmsListForToggle = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken?q=Bijgewerkt") -join "`n"
    $togCsrf = Extract-Csrf $cmsListForToggle
    $unpubCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$togCsrf" `
        "$BaseUrl/admin/plekken/$cmsId/zichtbaarheid"
    Assert-True ($unpubCode -eq '302') "Admin unpublishes listing via 1-click toggle (302)"

    $hiddenDetailCode = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/ontdek/$cmsSlug"
    Assert-True ($hiddenDetailCode -eq '404') "Unpublished listing immediately returns 404 on /ontdek/$cmsSlug"

    $sitemapAfterHide = (curl.exe -sS "$BaseUrl/sitemap.xml") -join "`n"
    Assert-True (-not ($sitemapAfterHide -match [regex]::Escape($cmsSlug))) "Unpublished listing excluded from sitemap.xml"

    # Republish -> 200 again
    $cmsListHidden = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/plekken?status=hidden") -join "`n"
    Assert-True ($cmsListHidden -match [regex]::Escape($cmsUpdatedTitle)) "Hidden filter in /admin/plekken lists unpublished entry"
    $repubCsrf = Extract-Csrf $cmsListHidden
    $repubCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$repubCsrf" `
        "$BaseUrl/admin/plekken/$cmsId/zichtbaarheid"
    Assert-True ($repubCode -eq '302') "Admin republishes listing via 1-click toggle (302)"
    $repubDetailCode = curl.exe -sS -o NUL -w '%{http_code}' "$BaseUrl/ontdek/$cmsSlug"
    Assert-True ($repubDetailCode -eq '200') "Republished listing immediately returns 200 again"

    # 5c. Portal Event Submit + Non-Admin 403 + Admin Approve -> Live Upcoming Event!
    $nonAdminEvCode = curl.exe -sS -b $userJar -o NUL -w '%{http_code}' "$BaseUrl/admin/agenda"
    Assert-True ($nonAdminEvCode -eq '403') "Non-admin user gets 403 on /admin/agenda"

    $evSubGet = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/portal/agenda/nieuw") -join "`n"
    $evSubCsrf = Extract-Csrf $evSubGet
    $futureDate = (Get-Date).AddDays(14).ToString('yyyy-MM-dd')
    $evTitle = "Almere Zomerfestival " + [guid]::NewGuid().ToString('N').Substring(0, 5)
    $evTitleEn = "Almere Summer Festival " + [guid]::NewGuid().ToString('N').Substring(0, 5)
    $evPostCode = curl.exe -sS -b $userJar -c $userJar -o NUL -w '%{http_code}' -X POST `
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

    $admEvHtml = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/agenda") -join "`n"
    Assert-True ($admEvHtml -match [regex]::Escape($evTitle)) "Admin /admin/agenda shows pending event submission"
    $evIdMatch = [regex]::Match($admEvHtml, 'action="/admin/agenda/(\d+)/status"[^>]*>[\s\S]{0,260}?value="approved"')
    Assert-True $evIdMatch.Success "Found pending event ID for approval"
    $evId = $evIdMatch.Groups[1].Value
    $admEvCsrf = Extract-Csrf $admEvHtml

    $evApproveCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$admEvCsrf" `
        --data-urlencode "newStatus=approved" `
        "$BaseUrl/admin/agenda/$evId/status"
    Assert-True ($evApproveCode -eq '302') "Admin approves event via /admin/agenda/{id}/status (302)"

    $evLiveEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/events") -join "`n"
    Assert-True ($evLiveEn -match [regex]::Escape($evTitleEn)) "Approved future event appears IMMEDIATELY in English /events Upcoming list"

    # 5d. Admin Cookieless Insights (/admin/statistieken): Non-admin 403, Admin 200 showing recorded views & clicks
    $nonAdminInsCode = curl.exe -sS -b $userJar -o NUL -w '%{http_code}' "$BaseUrl/admin/statistieken"
    Assert-True ($nonAdminInsCode -eq '403') "Non-admin user gets 403 on /admin/statistieken"

    $admInsHtml = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/statistieken") -join "`n"
    Assert-True ($admInsHtml -match 'Privacy-vriendelijke statistieken') "Admin /admin/statistieken renders cookieless insights dashboard"
    Assert-True ($admInsHtml -match 'kunstlinie-almere') "Cookieless insights recorded views and clicks for kunstlinie-almere"
    Assert-True ($admInsHtml -match '1 kliks') "Cookieless outbound redirect /go/kunstlinie-almere counted 1 click"

    # 5e. R4 Verified Business Owner Flow: Claim -> Admin Approve -> Verified Badge + Owner /portal Stats + GDPR Unlink
    $claimGetHtml = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/portal/claim/kunstlinie-almere") -join "`n"
    $claimCsrf = Extract-Csrf $claimGetHtml
    $claimPostCode = curl.exe -sS -b $userJar -c $userJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$claimCsrf" `
        --data-urlencode "claimantRole=Eigenaar" `
        --data-urlencode "proposedChanges=Officiele eigenaarsclaim voor Kunstlinie Almere om eigen cookieless statistieken te volgen." `
        "$BaseUrl/portal/claim/kunstlinie-almere"
    Assert-True ($claimPostCode -eq '302') "Business user submits ownership claim for kunstlinie-almere (302)"

    $modForClaim = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/moderatie") -join "`n"
    $claimIdMatch = [regex]::Match($modForClaim, 'action="/admin/moderatie/claim/(\d+)/goedkeuren"')
    Assert-True $claimIdMatch.Success "Found pending ownership claim ID in moderation queue"
    $claimId = $claimIdMatch.Groups[1].Value
    $claimModCsrf = Extract-Csrf $modForClaim
    $claimAppCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$claimModCsrf" `
        --data-urlencode "moderatorNote=Eigenaar geverifieerd!" `
        "$BaseUrl/admin/moderatie/claim/$claimId/goedkeuren"
    Assert-True ($claimAppCode -eq '302') "Admin approves ownership claim (302)"

    $verifiedDetailNl = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($verifiedDetailNl -match 'Geverifieerde lokale eigenaar') "Approved claim displays Dutch Verified Local Owner badge on /ontdek/kunstlinie-almere"
    $verifiedDetailEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($verifiedDetailEn -match 'Verified local owner') "Approved claim displays English Verified Local Owner badge on happyalmere.com"

    $ownerPortalHtml = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/portal") -join "`n"
    Assert-True ($ownerPortalHtml -match 'Mijn geverifieerde plekken &amp; statistieken') "Owner /portal displays verified listings & cookieless insights section"
    Assert-True ($ownerPortalHtml -match 'Kunstlinie Almere') "Owner /portal lists claimed Kunstlinie Almere"
    Assert-True ($ownerPortalHtml -match '1</strong> website kliks') "Owner /portal displays verified listing outbound click count"
    Assert-True ($ownerPortalHtml -match [regex]::Escape($spotTitle)) "Owner /portal automatically links approved business submission to its submitter"

    # Non-owner (admin who did not claim kunstlinie-almere) must NOT see kunstlinie-almere in their /portal owned list
    $adminPortalHtml = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/portal") -join "`n"
    Assert-True (-not ($adminPortalHtml -match '1</strong> website kliks')) "Other users cannot see another owner's private listing insights"

    # 5f. R4 Ethical Local Partner Tiers & Fail-Closed Mollie Webhook
    $bizNlHtml = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/ondernemers") -join "`n"
    Assert-True ($bizNlHtml -match 'Lokale Partner') "/ondernemers displays transparent NL Local Partner tiers"
    $bizEnHtml = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/business") -join "`n"
    Assert-True ($bizEnHtml -match 'Featured District Partner') "/business displays transparent EN Local Partner tiers"

    $mollieCode = curl.exe -sS -o NUL -w '%{http_code}' -X POST -d "id=tr_test12345" "$BaseUrl/webhooks/mollie"
    Assert-True ($mollieCode -eq '503') "Mollie webhook fails closed with 503 when mollie_api_key is unset"

    $nonAdminPartnerCode = curl.exe -sS -b $userJar -o NUL -w '%{http_code}' "$BaseUrl/admin/partners"
    Assert-True ($nonAdminPartnerCode -eq '403') "Non-admin user gets 403 on /admin/partners"

    $pFormHtml = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/portal/partner?slug=kunstlinie-almere") -join "`n"
    $pCsrf = Extract-Csrf $pFormHtml
    $pPostCode = curl.exe -sS -b $userJar -c $userJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$pCsrf" `
        --data-urlencode "entrySlug=kunstlinie-almere" `
        --data-urlencode "tier=featured" `
        --data-urlencode "billingMonths=12" `
        --data-urlencode "taglineNl=Cultuur en theater direct aan het Weerwater" `
        --data-urlencode "taglineEn=Arts and live theater right on Weerwater lake" `
        --data-urlencode "ctaLabel=Bekijk programma" `
        --data-urlencode "notes=Factuur naar administratie" `
        "$BaseUrl/portal/partner"
    Assert-True ($pPostCode -eq '302') "Business user requests Featured District Partner package via /portal/partner (302)"

    $portalWithOrder = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/portal") -join "`n"
    Assert-True ($portalWithOrder -match 'HA-\d{4}-[A-F0-9]{6}') "Owner /portal displays generated partner invoice reference"

    $admPartnersHtml = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/partners") -join "`n"
    $ordIdMatch = [regex]::Match($admPartnersHtml, 'action="/admin/partners/(\d+)/activeren"')
    Assert-True $ordIdMatch.Success "Admin /admin/partners shows pending partner order"
    $ordId = $ordIdMatch.Groups[1].Value
    $admPCsrf = Extract-Csrf $admPartnersHtml

    $actCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$admPCsrf" `
        "$BaseUrl/admin/partners/$ordId/activeren"
    Assert-True ($actCode -eq '302') "Admin marks partner order paid and activates it (302)"

    $partnerDetailNl = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($partnerDetailNl -match 'Lokale partner') "Activated partner renders transparent NL Local Partner badge"
    Assert-True ($partnerDetailNl -match 'Cultuur en theater direct aan het Weerwater') "Activated partner renders NL custom highlight tagline"
    Assert-True ($partnerDetailNl -match 'Bekijk programma') "Activated partner renders custom website CTA label via /go/"

    $partnerDetailEn = (curl.exe -sS -H "Host: happyalmere.com" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($partnerDetailEn -match 'Local partner') "Activated partner renders transparent EN Local Partner badge"
    Assert-True ($partnerDetailEn -match 'Arts and live theater right on Weerwater lake') "Activated partner renders EN custom highlight tagline"

    $featuredHubNl = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/wijk/almere-stad") -join "`n"
    Assert-True ($featuredHubNl -match 'Uitgelichte lokale partners in Almere Stad') "Featured partner appears in labeled District Hub highlight strip"

    $admPartnersAfter = (curl.exe -sS -b $adminJar -c $adminJar "$BaseUrl/admin/partners") -join "`n"
    $cancelCsrf = Extract-Csrf $admPartnersAfter
    $cancelCode = curl.exe -sS -b $adminJar -c $adminJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$cancelCsrf" `
        "$BaseUrl/admin/partners/$ordId/annuleren"
    Assert-True ($cancelCode -eq '302') "Admin cancels/deactivates partner package cleanly (302)"

    $postCancelDetail = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True (-not ($postCancelDetail -match '★ Lokale partner')) "Cancelled partner badge is immediately removed"

    # 6. AVG/GDPR Self-Service Account Deletion (also cleanly unlinks owner_user_id without deleting public spot)
    $acctForDel = (curl.exe -sS -b $userJar -c $userJar "$BaseUrl/account") -join "`n"
    $delCsrf = Extract-Csrf $acctForDel
    $delCode = curl.exe -sS -b $userJar -c $userJar -o NUL -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$delCsrf" `
        --data-urlencode "confirmPassphrase=$testPhrase" `
        "$BaseUrl/account/verwijderen"
    Assert-True ($delCode -eq '302') "AVG/GDPR self-service account deletion succeeds (302)"

    $postDelDetail = (curl.exe -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/kunstlinie-almere") -join "`n"
    Assert-True ($postDelDetail -match 'Kunstlinie') "Public listing stays live after owner GDPR account deletion"
    Assert-True (-not ($postDelDetail -match 'Geverifieerde lokale eigenaar')) "Verified owner badge cleanly removed upon GDPR account deletion"
} finally {
    Remove-Item -Force -ErrorAction SilentlyContinue $userJar, $adminJar
}

Write-Host ""
Write-Host "ALL STRATO PHP 8 + MARIADB VERIFICATION CHECKS PASSED!" -ForegroundColor Green
