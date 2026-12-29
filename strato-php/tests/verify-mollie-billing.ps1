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
    # These checks place more orders than the limit of 6 in 10 minutes allows.
    Invoke-PreviewSql "DELETE FROM portal_rate_limits" | Out-Null
    $form = (& $Curl -sS -b $Jar -c $Jar "$BaseUrl/portal/partner") -join "`n"
    return (& $Curl -sS -i -b $Jar -c $Jar -X POST `
        --data-urlencode "_csrf=$(Extract-Csrf $form)" --data-urlencode "entrySlug=$Slug" `
        --data-urlencode "tier=$Tier" --data-urlencode "billingMonths=$Months" `
        --data-urlencode "billingName=Strandpaviljoen Test" --data-urlencode "billingStreet=Strandweg 1" `
        --data-urlencode "billingCity=1361 AA Almere" --data-urlencode "acceptTerms=1.0" `
        "$BaseUrl/portal/partner") -join "`n"
}
function Start-Order([string]$Tier, [int]$Months) {
    $answer = Request-Partner $ownerJar $slug $Tier $Months
    return ([regex]::Match($answer, '(?im)^Refresh: 0; url=\S+/checkout/(tr_[a-f0-9]+)')).Groups[1].Value
}
function Get-Alerts([string]$PaymentId) {
    return Invoke-PreviewSql "SELECT GROUP_CONCAT(summary) FROM portal_audit_events WHERE action = 'partner.payment_alert' AND summary LIKE '%$PaymentId%'"
}
function Get-Package { return Invoke-PreviewSql "SELECT CONCAT_WS('|', partner_tier, partner_until) FROM discovery_entries WHERE slug = '$slug'" }
function Send-Webhook([string]$PaymentId) {
    return & $Curl -sS -o $NullDevice -w '%{http_code}' -X POST --data-urlencode "id=$PaymentId" "$BaseUrl/webhooks/mollie"
}
function Get-Reference([string]$OrderId) {
    return Invoke-PreviewSql "SELECT invoice_reference FROM partner_orders WHERE id = $OrderId"
}
function Open-Payment([string]$Jar, [string]$OrderId) {
    $portal = (& $Curl -sS -b $Jar -c $Jar "$BaseUrl/portal") -join "`n"
    return (& $Curl -sS -i -b $Jar -c $Jar -X POST --data-urlencode "_csrf=$(Extract-Csrf $portal)" "$BaseUrl/portal/partner/$OrderId/betalen") -join "`n"
}
function Set-MockPayment([string]$PaymentId, [string]$Status = '', [string]$Value = '', [int]$Http = -1, [string]$Refunded = '') {
    $args2 = @('-sS', '-o', $NullDevice, '-X', 'POST')
    if ($Status) { $args2 += @('--data-urlencode', "status=$Status") }
    if ($Value) { $args2 += @('--data-urlencode', "value=$Value") }
    if ($Refunded) { $args2 += @('--data-urlencode', "amountRefunded=$Refunded") }
    if ($Http -ge 0) { $args2 += @('--data-urlencode', "http=$Http") }
    & $Curl @args2 "$MockUrl/_test/payments/$PaymentId" | Out-Null
}

Write-Host "=== Verifying R4 Mollie partner billing at $BaseUrl (test double $MockUrl) ===" -ForegroundColor Cyan
$ownerJar = Join-Path $TempDir ("ha_mollie_owner_" + [guid]::NewGuid().ToString('N') + ".txt")
$otherJar = Join-Path $TempDir ("ha_mollie_other_" + [guid]::NewGuid().ToString('N') + ".txt")
$phoneJar = Join-Path $TempDir ("ha_mollie_phone_" + [guid]::NewGuid().ToString('N') + ".txt")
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
    $loc = [regex]::Match($reqRaw, '(?im)^Refresh: 0; url=(\S+)')
    Assert-True ($reqRaw -match 'HTTP/1\.[01] 200' -and -not ($reqRaw -match '(?im)^Location:')) "Partner request answers with a page, not a redirect that form-action blocks"
    Assert-True ($reqRaw.Contains("href=`"$($loc.Groups[1].Value)`"") -and $loc.Groups[1].Value -match '^http://127\.0\.0\.1:8090/checkout/tr_[a-f0-9]+$') "Owner is sent to the Mollie checkout"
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

    Assert-True ((Get-Alerts $paymentId) -match 'klopt niet met de bestelling') "Administrators are told about a payment that does not match"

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

    # 4b. A renewal adds to the time already paid for; another package is refused while this one runs
    $until1 = Invoke-PreviewSql "SELECT activated_until FROM partner_orders WHERE id = $orderId"
    $renewal = Start-Order 'featured' 3
    Assert-True ((Invoke-PreviewSql "SELECT partner_tagline IS NULL FROM discovery_entries WHERE slug = '$slug'") -eq '1') "The listing has no slogan yet"
    Set-MockPayment $renewal -Status 'paid'
    Send-Webhook $renewal | Out-Null
    $until2 = Invoke-PreviewSql "SELECT activated_until FROM partner_orders WHERE provider_payment_id = '$renewal'"
    Assert-True ($until2 -eq (Invoke-PreviewSql "SELECT DATE('$until1') + INTERVAL 3 MONTH") -and (Get-Package) -eq "featured|$until2") "A renewal of 3 months starts when the running year ends"
    $renewalInvoice = Invoke-PreviewSql "SELECT i.id FROM partner_invoices i JOIN partner_orders o ON o.id = i.order_id WHERE o.provider_payment_id = '$renewal'"
    Assert-True (((& $Curl -sS -b $ownerJar "$BaseUrl/portal/factuur/$renewalInvoice.pdf") -join "`n") -match 'Verlenging met 3 maanden, t/m') "The invoice calls it a renewal"
    Assert-True ((Request-Partner $ownerJar $slug 'supporter' 3) -match 'Kies hetzelfde pakket om te verlengen') "A cheaper package cannot replace a running one by accident"
    $form = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal/partner") -join "`n"
    & $Curl -sS -b $ownerJar -c $ownerJar -o $NullDevice --data-urlencode "_csrf=$(Extract-Csrf $form)" -d "entrySlug=$slug&tier=featured&billingMonths=3&billingName=Test&billingStreet=Weg 1&billingCity=Almere&acceptTerms=1.0&taglineNl=Ongekeurde tekst" "$BaseUrl/portal/partner"
    Assert-True ((Invoke-PreviewSql "SELECT partner_tagline IS NULL FROM discovery_entries WHERE slug = '$slug'") -eq '1' -and (Invoke-PreviewSql "SELECT COUNT(*) FROM partner_orders WHERE notes LIKE '%Ongekeurde tekst%'") -eq '1') "An unpaid request does not put new text on an active listing"

    # 4c. Money that goes back, or that comes in while the package cannot start, is reported once
    Set-MockPayment $renewal -Refunded '68.97'
    Send-Webhook $renewal | Out-Null
    Send-Webhook $renewal | Out-Null
    Assert-True ((Get-Alerts $renewal) -match 'teruggegeven aan de klant' -and -not ((Get-Alerts $renewal) -match 'teruggegeven.*teruggegeven')) "A refund made in Mollie is reported once"
    $lost = Start-Order 'featured' 3
    Invoke-PreviewSql "UPDATE discovery_entries SET owner_verified_at = NULL WHERE slug = '$slug'" | Out-Null
    Set-MockPayment $lost -Status 'paid'
    $back = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal?betaling=$(Invoke-PreviewSql "SELECT invoice_reference FROM partner_orders WHERE provider_payment_id = '$lost'")") -join "`n"
    Assert-True ($back -match 'kon niet vanzelf starten' -and (Get-Alerts $lost) -match 'geen geverifieerde eigenaar meer') "A payment without a package is reported, to the customer too"
    Invoke-PreviewSql "UPDATE discovery_entries SET owner_verified_at = UTC_TIMESTAMP(), partner_tier = 'free', partner_until = NULL WHERE slug = '$slug'" | Out-Null

    # The order could start now, but the money went back in the meantime
    Set-MockPayment $lost -Refunded '68.97'
    Send-Webhook $lost | Out-Null
    $back = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal?betaling=$(Invoke-PreviewSql "SELECT invoice_reference FROM partner_orders WHERE provider_payment_id = '$lost'")") -join "`n"
    Assert-True ($back -match 'teruggestort' -and (Invoke-PreviewSql "SELECT status FROM partner_orders WHERE provider_payment_id = '$lost'") -eq 'requested') "A refunded payment never starts a package"
    Assert-True ((Get-Alerts $lost) -match 'voordat het pakket was gestart') "Administrators are told to cancel the refunded order"

    # 5. Unknown and malformed payment ids
    Assert-True ((Send-Webhook 'tr_unknown123456') -eq '200') "Unknown payment id is ignored (200)"
    Assert-True ((Send-Webhook 'not-a-payment') -eq '400') "Malformed payment id is rejected (400)"

    # 6. 'Nu betalen' resumes the open payment; other users cannot use someone else's order
    $req2 = Request-Partner $ownerJar $slug 'supporter' 3
    $pay2 = ([regex]::Match($req2, '(?im)^Refresh: 0; url=\S+/checkout/(tr_[a-f0-9]+)')).Groups[1].Value
    Assert-True ($pay2 -ne '') "Second order also starts a Mollie payment"
    $order2 = Invoke-PreviewSql "SELECT id FROM partner_orders WHERE provider_payment_id = '$pay2'"
    $portal = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal") -join "`n"
    Assert-True ($portal -match "action=`"/portal/partner/$order2/betalen`"") "Portal offers 'Nu betalen' for the open order"
    $resume = (& $Curl -sS -i -b $ownerJar -c $ownerJar -X POST --data-urlencode "_csrf=$(Extract-Csrf $portal)" "$BaseUrl/portal/partner/$order2/betalen") -join "`n"
    Assert-True ($resume -match "(?im)^Refresh: 0; url=http://127\.0\.0\.1:8090/checkout/$pay2") "'Nu betalen' returns to the same open checkout"
    # When Mollie gives no clear answer, no second payment may start: the first could still be paid.
    foreach ($errorCode in @(500, 429, 401)) {
        Set-MockPayment $pay2 -Http $errorCode
        Open-Payment $ownerJar $order2 | Out-Null
        Assert-True ((Invoke-PreviewSql "SELECT provider_payment_id FROM partner_orders WHERE id = $order2") -eq $pay2) "No second payment while Mollie answers $errorCode"
    }
    Set-MockPayment $pay2 -Http 0
    $back = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal?betaling=$(Get-Reference $order2)") -join "`n"
    Assert-True ($back -match 'nog geen bevestiging') "Coming back without paying does not say thank you"
    Set-MockPayment $pay2 -Status 'expired'
    $back = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal?betaling=$(Get-Reference $order2)") -join "`n"
    Assert-True ($back -match 'niet gelukt of afgebroken') "Coming back from a failed payment says so"
    $portal = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal") -join "`n"
    $resume2 = (& $Curl -sS -i -b $ownerJar -c $ownerJar -X POST --data-urlencode "_csrf=$(Extract-Csrf $portal)" "$BaseUrl/portal/partner/$order2/betalen") -join "`n"
    $pay3 = ([regex]::Match($resume2, '(?im)^Refresh: 0; url=\S+/checkout/(tr_[a-f0-9]+)')).Groups[1].Value
    Assert-True ($pay3 -ne '' -and $pay3 -ne $pay2) "Expired payment is replaced by a new one"

    # Two clicks at the same moment after an expired payment lead to one new payment
    Set-MockPayment $pay3 -Status 'expired'
    $before = Invoke-PreviewSql "SELECT COUNT(*) FROM portal_audit_events WHERE action = 'partner.payment_created'"
    # From two devices: PHP already handles requests of one session one after the other.
    $login = (& $Curl -sS -c $phoneJar "$BaseUrl/account/login") -join "`n"
    & $Curl -sS -b $phoneJar -c $phoneJar -o $NullDevice --data-urlencode "_csrf=$(Extract-Csrf $login)" --data-urlencode "email=$ownerEmail" --data-urlencode "passphrase=AlmereBetaal2026Test!" "$BaseUrl/account/login"
    $click = foreach ($jar in @($ownerJar, $phoneJar)) {
        $csrf = Extract-Csrf ((& $Curl -sS -b $jar -c $jar "$BaseUrl/portal") -join "`n")
        , @('-sS', '-b', $jar, '-o', $NullDevice, '--data-urlencode', "_csrf=$csrf", "$BaseUrl/portal/partner/$order2/betalen")
    }
    $first = $click[0]; $second = $click[1]
    & $Curl --parallel --parallel-immediate @first --next @second
    Assert-True ([int](Invoke-PreviewSql "SELECT COUNT(*) FROM portal_audit_events WHERE action = 'partner.payment_created'") -eq [int]$before + 1) "Paying from two devices at once starts one payment"
    $pay3 = Invoke-PreviewSql "SELECT provider_payment_id FROM partner_orders WHERE id = $order2"

    # Coming back after paying activates the package, also when the webhook has not arrived yet
    $req5 = Request-Partner $ownerJar $slug 'supporter' 3
    $pay5 = ([regex]::Match($req5, '(?im)^Refresh: 0; url=\S+/checkout/(tr_[a-f0-9]+)')).Groups[1].Value
    Set-MockPayment $pay5 -Status 'paid'
    $order5 = Invoke-PreviewSql "SELECT id FROM partner_orders WHERE provider_payment_id = '$pay5'"
    $back = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal?betaling=$(Get-Reference $order5)") -join "`n"
    Assert-True ($back -match 'betaling is ontvangen' -and (Invoke-PreviewSql "SELECT CONCAT(status, (SELECT COUNT(*) FROM partner_invoices i WHERE i.order_id = o.id)) FROM partner_orders o WHERE id = $order5") -eq 'paid1') "Coming back after paying activates the package and makes the invoice"
    Assert-True ((Send-Webhook $pay5) -eq '200' -and (Invoke-PreviewSql "SELECT COUNT(*) FROM partner_invoices WHERE order_id = $order5") -eq '1') "The webhook that follows changes nothing"

    Register $otherJar ("ander-" + [guid]::NewGuid().ToString('N').Substring(0, 8) + "@almere.test")
    $otherPortal = (& $Curl -sS -b $otherJar -c $otherJar "$BaseUrl/portal/partner") -join "`n"
    $idor = & $Curl -sS -o $NullDevice -w '%{http_code}' -b $otherJar -c $otherJar -X POST --data-urlencode "_csrf=$(Extract-Csrf $otherPortal)" "$BaseUrl/portal/partner/$order2/betalen"
    Assert-True ($idor -eq '404') "Another user cannot pay or inspect someone else's order (404)"

    # 7. A cancelled order is never activated by a late webhook
    Invoke-PreviewSql "UPDATE partner_orders SET status = 'cancelled' WHERE id = $order2" | Out-Null
    Set-MockPayment $pay3 -Status 'paid'
    Assert-True ((Send-Webhook $pay3) -eq '200') "Webhook for a cancelled order answers 200"
    Assert-True ((Invoke-PreviewSql "SELECT status FROM partner_orders WHERE id = $order2") -eq 'cancelled') "Cancelled order stays cancelled after a paid webhook"
    Assert-True ((Get-Alerts $pay3) -match 'nadat de bestelling was geannuleerd') "A payment for a cancelled order is reported"

    Assert-True ((Invoke-PreviewSql "SELECT COUNT(*) FROM partner_invoices WHERE order_id = $order2") -eq '0') "Order that was never paid has no invoice"

    # 7b. Without sql/18 a paid order still activates, only without an invoice
    Invoke-PreviewSql "DELETE FROM schema_migrations WHERE version = '18_partner_invoices'" | Out-Null
    $req4 = Request-Partner $ownerJar $slug 'supporter' 3
    $pay4 = ([regex]::Match($req4, '(?im)^Refresh: 0; url=\S+/checkout/(tr_[a-f0-9]+)')).Groups[1].Value
    Set-MockPayment $pay4 -Status 'paid'
    Assert-True ((Send-Webhook $pay4) -eq '200' -and (Invoke-PreviewSql "SELECT CONCAT(status, (SELECT COUNT(*) FROM partner_invoices i WHERE i.order_id = o.id)) FROM partner_orders o WHERE provider_payment_id = '$pay4'") -eq 'paid0') "Without sql/18 payment works as before, without an invoice"
    Invoke-PreviewSql "INSERT INTO schema_migrations (version) VALUES ('18_partner_invoices')" | Out-Null

    # 8. Without sql/12 applied, online payment stays off even with a key (manual invoices)
    Invoke-PreviewSql "DELETE FROM schema_migrations WHERE version = '12_mollie_partner_payments'" | Out-Null
    $formNo12 = (& $Curl -sS -b $ownerJar -c $ownerJar "$BaseUrl/portal/partner") -join "`n"
    Assert-True (-not ($formNo12 -match 'incl\. 21% btw')) "Online payment is switched off while sql/12 is not recorded"
    Invoke-PreviewSql "INSERT INTO schema_migrations (version) VALUES ('12_mollie_partner_payments')" | Out-Null
} finally {
    Remove-Item -Force -ErrorAction SilentlyContinue $ownerJar, $otherJar, $phoneJar
}

Write-Host ""
Write-Host "ALL MOLLIE PARTNER BILLING CHECKS PASSED!" -ForegroundColor Green
