<#
.SYNOPSIS
    End-to-end checks for R4 partner billing through Mollie, against the local Mollie API test
    double (never api.mollie.com). Start the preview first with:
        pwsh scripts/Start-StratoPhpPreview.ps1 -WithMollieTestDouble
#>
[CmdletBinding()]
param(
    [string]$BaseUrl = 'http://127.0.0.1:8089',
    [string]$MockUrl = 'http://127.0.0.1:8090',
    [string]$EnvFile = '',
    [string]$ComposeFile = ''
)

$ErrorActionPreference = 'Stop'
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot (Join-Path '..' '..'))
if (-not $EnvFile) { $EnvFile = Join-Path $RepoRoot (Join-Path 'artifacts' (Join-Path 'strato-php-preview' 'preview.env')) }
if (-not $ComposeFile) { $ComposeFile = Join-Path $RepoRoot (Join-Path 'strato-php' (Join-Path 'docker' 'compose.local.yaml')) }
$OnWindows = ($PSVersionTable.PSEdition -eq 'Desktop') -or $IsWindows
$Curl = if ($OnWindows) { 'curl.exe' } else { 'curl' }
$NullDevice = if ($OnWindows) { 'NUL' } else { '/dev/null' }
$TempDir = [System.IO.Path]::GetTempPath()

function Assert-True([bool]$Cond, [string]$Message) {
    if (-not $Cond) { throw "ASSERTION FAILED: $Message" }
    Write-Host "  [PASS] $Message" -ForegroundColor Green
}
function Get-EnvValue([string]$Name) {
    $line = Get-Content $EnvFile | Where-Object { $_ -like "$Name=*" } | Select-Object -First 1
    if (-not $line) { throw "$Name not found in $EnvFile" }
    return $line.Substring($Name.Length + 1).Trim()
}
function Invoke-PreviewSql([string]$Sql) {
    $out = & docker compose --env-file $EnvFile -f $ComposeFile exec -T -e "MYSQL_PWD=$(Get-EnvValue 'DB_ROOT_SECRET')" mariadb `
        mariadb -uroot happyalmere -N -e $Sql
    if ($LASTEXITCODE -ne 0) { throw "SQL failed: $Sql" }
    return ($out -join "`n").Trim()
}
function Extract-Csrf([string]$Html) {
    $m = [regex]::Match($Html, 'name="_csrf"\s+value="([^"]+)"')
    if (-not $m.Success) { throw 'CSRF token not found' }
    return $m.Groups[1].Value
}
function Register([string]$Jar, [string]$Email) {
    $html = (& $Curl -sS -c $Jar "$BaseUrl/account/register") -join "`n"
    $code = & $Curl -sS -b $Jar -c $Jar -o $NullDevice -w '%{http_code}' -X POST `
        --data-urlencode "_csrf=$(Extract-Csrf $html)" --data-urlencode "email=$Email" `
        --data-urlencode "passphrase=AlmereBetaal2026Test!" --data-urlencode "confirmPassphrase=AlmereBetaal2026Test!" `
        "$BaseUrl/account/register"
    if ($code -ne '302') { throw "Registration failed for $Email ($code)" }
    # The confirmation mail itself is tested in verify-strato-php.ps1.
    Invoke-PreviewSql "UPDATE users SET email_unconfirmed = 0 WHERE email = '$Email'" | Out-Null
}
function Request-Partner([string]$Jar, [string]$Slug, [string]$Tier, [int]$Months) {
    $form = (& $Curl -sS -b $Jar -c $Jar "$BaseUrl/portal/partner") -join "`n"
    return (& $Curl -sS -i -b $Jar -c $Jar -X POST `
        --data-urlencode "_csrf=$(Extract-Csrf $form)" --data-urlencode "entrySlug=$Slug" `
        --data-urlencode "tier=$Tier" --data-urlencode "billingMonths=$Months" `
        --data-urlencode "billingName=Strandpaviljoen Test" --data-urlencode "billingStreet=Strandweg 1" `
        --data-urlencode "billingCity=1361 AA Almere" `
        "$BaseUrl/portal/partner") -join "`n"
}
function Send-Webhook([string]$PaymentId) {
    return & $Curl -sS -o $NullDevice -w '%{http_code}' -X POST --data-urlencode "id=$PaymentId" "$BaseUrl/webhooks/mollie"
}
function Set-MockPayment([string]$PaymentId, [string]$Status = '', [string]$Value = '') {
    $args2 = @('-sS', '-o', $NullDevice, '-X', 'POST')
    if ($Status) { $args2 += @('--data-urlencode', "status=$Status") }
    if ($Value) { $args2 += @('--data-urlencode', "value=$Value") }
    & $Curl @args2 "$MockUrl/_test/payments/$PaymentId" | Out-Null
}

Write-Host "=== Verifying R4 Mollie partner billing at $BaseUrl (test double $MockUrl) ===" -ForegroundColor Cyan
$ownerJar = Join-Path $TempDir ("ha_mollie_owner_" + [guid]::NewGuid().ToString('N') + ".txt")
$otherJar = Join-Path $TempDir ("ha_mollie_other_" + [guid]::NewGuid().ToString('N') + ".txt")
$slug = 'almeerderstrand'

try {
    $ownerEmail = "betaler-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test"
    Register $ownerJar $ownerEmail
    # Test setup: make this user the verified owner of the listing (the claim flow is covered by the main harness).
    Invoke-PreviewSql "UPDATE discovery_entries SET owner_user_id = (SELECT id FROM users WHERE email = '$ownerEmail'), owner_verified_at = UTC_TIMESTAMP(), partner_tier = 'free', partner_until = NULL WHERE slug = '$slug'" | Out-Null

    # 1. Requesting a package creates a Mollie payment for the VAT-inclusive amount and redirects to checkout
    $partnerForm = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal/partner") -join "`n"
    Assert-True ($partnerForm -match 'incl\. 21% btw') "Partner form explains online payment incl. 21% VAT"
    $reqRaw = Request-Partner $ownerJar $slug 'featured' 12
    $loc = [regex]::Match($reqRaw, '(?im)^Location:\s*(\S+)')
    Assert-True ($reqRaw -match 'HTTP/1\.[01] 303') "Partner request answers 303 See Other"
    Assert-True ($loc.Success -and $loc.Groups[1].Value -match '^http://127\.0\.0\.1:8090/checkout/tr_[a-f0-9]+$') "Owner is sent to the Mollie checkout"
    $paymentId = ($loc.Groups[1].Value -split '/')[-1]
    $orderRow = Invoke-PreviewSql "SELECT CONCAT_WS('|', id, status, provider, amount_cents, amount_gross_cents) FROM partner_orders WHERE provider_payment_id = '$paymentId'"
    $orderParts = $orderRow -split '\|'
    $orderId = $orderParts[0]
    Assert-True ($orderParts[1] -eq 'requested' -and $orderParts[2] -eq 'mollie') "Order is stored as requested with provider mollie"
    Assert-True ($orderParts[3] -eq '19900' -and $orderParts[4] -eq '24079') "Gross amount = 199.00 + 21% VAT = 240.79"
    $mockPayment = (& $Curl -sS -H "Authorization: Bearer test_localTestDoubleKey000000000000" "$MockUrl/v2/payments/$paymentId") | ConvertFrom-Json
    Assert-True ($mockPayment.amount.value -eq '240.79' -and $mockPayment.amount.currency -eq 'EUR') "Mollie payment amount is EUR 240.79"
    Assert-True ([int]$mockPayment.metadata.order_id -eq [int]$orderId) "Mollie payment metadata carries the order id"
    Assert-True ($mockPayment.webhookUrl -like '*/webhooks/mollie') "Mollie payment has the webhook URL"

    # 2. Webhook while the payment is still open: nothing is activated
    Assert-True ((Send-Webhook $paymentId) -eq '200') "Webhook for an open payment answers 200"
    Assert-True ((Invoke-PreviewSql "SELECT status FROM partner_orders WHERE id = $orderId") -eq 'requested') "Open payment does not activate the order"

    # 3. A 'paid' payment with the wrong amount is refused
    Set-MockPayment $paymentId -Status 'paid' -Value '1.00'
    Assert-True ((Send-Webhook $paymentId) -eq '200') "Webhook for a tampered amount answers 200"
    Assert-True ((Invoke-PreviewSql "SELECT status FROM partner_orders WHERE id = $orderId") -eq 'requested') "Paid payment with the wrong amount does not activate the order"

    # 4. The correct paid payment activates the package
    Set-MockPayment $paymentId -Value '240.79'
    Assert-True ((Send-Webhook $paymentId) -eq '200') "Webhook for the correct paid payment answers 200"
    Assert-True ((Invoke-PreviewSql "SELECT status FROM partner_orders WHERE id = $orderId") -eq 'paid') "Order is marked paid"
    Assert-True ((Invoke-PreviewSql "SELECT partner_tier FROM discovery_entries WHERE slug = '$slug'") -eq 'featured') "Listing gets the featured partner tier"
    $detail = (& $Curl -sS -H "Host: happyalmere.nl" "$BaseUrl/ontdek/$slug") -join "`n"
    Assert-True ($detail -match 'Lokale partner') "Detail page shows the Local Partner badge"
    Assert-True ((Send-Webhook $paymentId) -eq '200') "Repeated webhook is accepted (idempotent)"
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM portal_audit_events WHERE action = 'partner.activated' AND summary LIKE '%$((Invoke-PreviewSql "SELECT invoice_reference FROM partner_orders WHERE id = $orderId"))%'") -eq '1') "Repeated webhook does not activate twice"
    $year = Invoke-PreviewSql "SELECT YEAR(issued_on) FROM partner_invoices WHERE order_id = $orderId"
    Assert-True ((Invoke-PreviewSql "SELECT GROUP_CONCAT(CONCAT_WS('|', invoice_number, net_cents, vat_cents)) FROM partner_invoices WHERE order_id = $orderId") -match "^TEST-$year-\d{4}\|19900\|4179$") "Paid order has one invoice, in the TEST series because of the test key"
    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM invoice_counters WHERE series = 'F'") -eq '0') "A test payment uses no real invoice number"
    $invId = Invoke-PreviewSql "SELECT id FROM partner_invoices WHERE order_id = $orderId"
    $invPdf = (& $Curl -sS -b $ownerJar "$BaseUrl/portal/factuur/$invId.pdf") -join "`n"
    Assert-True ($invPdf -match 'TESTFACTUUR' -and $invPdf -match 'Betaald op \d{2}-\d{2}-\d{4}') "Invoice PDF is marked as a test and shows the payment date"

    # 5. Unknown and malformed payment ids
    Assert-True ((Send-Webhook 'tr_unknown123456') -eq '200') "Unknown payment id is ignored (200)"
    Assert-True ((Send-Webhook 'not-a-payment') -eq '400') "Malformed payment id is rejected (400)"

    # 6. 'Nu betalen' resumes the open payment; other users cannot use someone else's order
    $req2 = Request-Partner $ownerJar $slug 'supporter' 3
    $pay2 = ([regex]::Match($req2, '(?im)^Location:\s*\S+/checkout/(tr_[a-f0-9]+)')).Groups[1].Value
    Assert-True ($pay2 -ne '') "Second order also starts a Mollie payment"
    $order2 = Invoke-PreviewSql "SELECT id FROM partner_orders WHERE provider_payment_id = '$pay2'"
    $portal = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal") -join "`n"
    Assert-True ($portal -match "action=`"/portal/partner/$order2/betalen`"") "Portal offers 'Nu betalen' for the open order"
    $resume = (& $Curl -sS -i -b $ownerJar -c $ownerJar -X POST --data-urlencode "_csrf=$(Extract-Csrf $portal)" "$BaseUrl/portal/partner/$order2/betalen") -join "`n"
    Assert-True ($resume -match "(?im)^Location:\s*http://127\.0\.0\.1:8090/checkout/$pay2") "'Nu betalen' returns to the same open checkout"
    Set-MockPayment $pay2 -Status 'expired'
    $portal = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal") -join "`n"
    $resume2 = (& $Curl -sS -i -b $ownerJar -c $ownerJar -X POST --data-urlencode "_csrf=$(Extract-Csrf $portal)" "$BaseUrl/portal/partner/$order2/betalen") -join "`n"
    $pay3 = ([regex]::Match($resume2, '(?im)^Location:\s*\S+/checkout/(tr_[a-f0-9]+)')).Groups[1].Value
    Assert-True ($pay3 -ne '' -and $pay3 -ne $pay2) "Expired payment is replaced by a new one"

    Register $otherJar ("ander-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test")
    $otherPortal = (& $Curl -sS -b $otherJar -c $otherJar "$BaseUrl/portal/partner") -join "`n"
    $idor = & $Curl -sS -o $NullDevice -w '%{http_code}' -b $otherJar -c $otherJar -X POST --data-urlencode "_csrf=$(Extract-Csrf $otherPortal)" "$BaseUrl/portal/partner/$order2/betalen"
    Assert-True ($idor -eq '404') "Another user cannot pay or inspect someone else's order (404)"

    # 7. A cancelled order is never activated by a late webhook
    Invoke-PreviewSql "UPDATE partner_orders SET status = 'cancelled' WHERE id = $order2" | Out-Null
    Set-MockPayment $pay3 -Status 'paid'
    Assert-True ((Send-Webhook $pay3) -eq '200') "Webhook for a cancelled order answers 200"
    Assert-True ((Invoke-PreviewSql "SELECT status FROM partner_orders WHERE id = $order2") -eq 'cancelled') "Cancelled order stays cancelled after a paid webhook"

    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM partner_invoices WHERE order_id = $order2") -eq '0') "Order that was never paid has no invoice"

    # 7b. Without sql/18 a paid order still activates, only without an invoice
    Invoke-PreviewSql "DELETE FROM schema_migrations WHERE version = '18_partner_invoices'" | Out-Null
    $req4 = Request-Partner $ownerJar $slug 'supporter' 3
    $pay4 = ([regex]::Match($req4, '(?im)^Location:\s*\S+/checkout/(tr_[a-f0-9]+)')).Groups[1].Value
    Set-MockPayment $pay4 -Status 'paid'
    Assert-True ((Send-Webhook $pay4) -eq '200' -and (Invoke-PreviewSql "SELECT CONCAT(status, (SELECT COUNT(*) FROM partner_invoices i WHERE i.order_id = o.id)) FROM partner_orders o WHERE provider_payment_id = '$pay4'") -eq 'paid0') "Without sql/18 payment works as before, without an invoice"
    Invoke-PreviewSql "INSERT INTO schema_migrations (version) VALUES ('18_partner_invoices')" | Out-Null

    # 8. Without sql/12 applied, online payment stays off even with a key (manual invoices)
    Invoke-PreviewSql "DELETE FROM schema_migrations WHERE version = '12_mollie_partner_payments'" | Out-Null
    $formNo12 = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal/partner") -join "`n"
    Assert-True (-not ($formNo12 -match 'incl\. 21% btw')) "Online payment is switched off while sql/12 is not recorded"
    Invoke-PreviewSql "INSERT INTO schema_migrations (version) VALUES ('12_mollie_partner_payments')" | Out-Null
} finally {
    Remove-Item -Force -ErrorAction SilentlyContinue $ownerJar, $otherJar
}

Write-Host ""
Write-Host "ALL MOLLIE PARTNER BILLING CHECKS PASSED!" -ForegroundColor Green
