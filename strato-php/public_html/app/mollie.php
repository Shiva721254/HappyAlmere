<?php
declare(strict_types=1);

/**
 * R4 partner billing through Mollie (iDEAL and the other methods enabled in the Mollie dashboard).
 *
 * Flow: the verified owner requests a partner package -> we create a Mollie payment for the
 * VAT-inclusive amount and send the owner to Mollie's checkout -> Mollie calls /webhooks/mollie
 * with only the payment id -> we fetch the payment from Mollie with our own key and activate the
 * order only if status, amount, currency and order id all match. Nothing in the webhook body is
 * trusted except the id.
 *
 * Without 'mollie_api_key' the module is off and partner orders stay manual invoices.
 */

function happy_mollie_api_key(): string
{
    $key = trim((string) (happy_load_config()['mollie_api_key'] ?? ''));
    return preg_match('/^(test|live)_[A-Za-z0-9]{20,}$/', $key) ? $key : '';
}

function happy_mollie_enabled(): bool
{
    if (happy_mollie_api_key() === '') {
        return false;
    }
    // Online payments need the columns from sql/12; stay on manual invoices until it has run.
    if (!happy_schema_has(happy_pdo(), '12_mollie_partner_payments')) {
        static $warned = false;
        if (!$warned) {
            $warned = true;
            error_log('[happyalmere] mollie_api_key is set but sql/12_mollie_partner_payments.sql has not been applied: online payments disabled');
        }
        return false;
    }
    return true;
}

/**
 * Sends the browser to Mollie's hosted checkout. Only Mollie's own https hosts are allowed
 * (plus one explicitly configured test host), so this can never become an open redirect.
 */
function happy_redirect_to_checkout(string $url): never
{
    $parts = parse_url($url);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $testHost = strtolower(trim((string) (happy_load_config()['mollie_checkout_host'] ?? '')));
    $isMollie = ($parts['scheme'] ?? '') === 'https' && ($host === 'mollie.com' || str_ends_with($host, '.mollie.com'));
    $isTestHost = $testHost !== '' && $host === $testHost;
    if (!$isMollie && !$isTestHost) {
        error_log('[happyalmere] refused non-Mollie checkout URL host ' . $host);
        happy_flash_set('status', 'De online betaling kon niet worden gestart. Probeer het later opnieuw.');
        happy_redirect('/portal');
    }
    header('Location: ' . $url, true, 303);
    exit;
}

/** VAT rate in percent applied on top of the catalogue prices (which are excl. VAT). */
function happy_vat_rate_percent(): int
{
    $rate = (int) (happy_load_config()['vat_rate_percent'] ?? 21);
    return max(0, min(50, $rate));
}

function happy_partner_gross_cents(int $netCents): int
{
    return (int) round($netCents * (100 + happy_vat_rate_percent()) / 100);
}

/** Mollie expects amounts as strings with exactly two decimals, e.g. "119.79". */
function happy_mollie_amount(int $cents): string
{
    return number_format($cents / 100, 2, '.', '');
}

/**
 * Calls the Mollie API. Returns ['status' => HTTP status, 'body' => decoded JSON or null],
 * or null when the request could not be made at all. Never throws for HTTP errors.
 */
function happy_mollie_request(string $method, string $path, ?array $body = null): ?array
{
    $key = happy_mollie_api_key();
    if ($key === '') {
        return null;
    }
    $base = rtrim((string) (happy_load_config()['mollie_api_base'] ?? 'https://api.mollie.com/v2'), '/');
    $headers = "Authorization: Bearer {$key}\r\nAccept: application/json\r\n";
    $http = ['method' => $method, 'timeout' => 8, 'ignore_errors' => true, 'header' => $headers];
    if ($body !== null) {
        $http['header'] .= "Content-Type: application/json\r\n";
        $http['content'] = json_encode($body, JSON_UNESCAPED_SLASHES);
    }
    $raw = @file_get_contents($base . $path, false, stream_context_create(['http' => $http]));
    $statusLine = $http_response_header[0] ?? '';
    if ($raw === false || !preg_match('#^HTTP/\S+\s+(\d{3})#', $statusLine, $m)) {
        error_log('[happyalmere] Mollie ' . $method . ' ' . $path . ' failed: no response');
        return null;
    }
    $decoded = json_decode($raw, true);
    return ['status' => (int) $m[1], 'body' => is_array($decoded) ? $decoded : null];
}

/**
 * Creates a Mollie payment for a partner order and stores its id. Returns the checkout URL,
 * or null when Mollie is off or the call failed (the order then stays a manual invoice).
 */
function happy_mollie_start_partner_payment(PDO $pdo, array $order): ?string
{
    if (!happy_mollie_enabled()) {
        return null;
    }
    $gross = happy_partner_gross_cents((int) $order['amount_cents']);
    $siteUrl = (string) happy_load_config()['site_url'];
    $res = happy_mollie_request('POST', '/payments', [
        'amount' => ['currency' => 'EUR', 'value' => happy_mollie_amount($gross)],
        'description' => 'HappyAlmere partnerpakket ' . $order['invoice_reference'],
        'redirectUrl' => $siteUrl . '/portal?betaling=' . rawurlencode((string) $order['invoice_reference']),
        'webhookUrl' => $siteUrl . '/webhooks/mollie',
        'metadata' => ['order_id' => (int) $order['id'], 'invoice_reference' => (string) $order['invoice_reference']],
    ]);
    $paymentId = (string) ($res['body']['id'] ?? '');
    $checkout = (string) ($res['body']['_links']['checkout']['href'] ?? '');
    if ($res === null || $res['status'] !== 201 || !preg_match('/^tr_[A-Za-z0-9]{6,40}$/', $paymentId) || $checkout === '') {
        error_log('[happyalmere] Mollie payment creation failed for order ' . (int) $order['id'] . ' (HTTP ' . ($res['status'] ?? 0) . ')');
        return null;
    }
    repo_attach_mollie_payment($pdo, (int) $order['id'], $paymentId, $gross);
    return $checkout;
}

/**
 * Returns the checkout URL of the order's open Mollie payment, creating a new payment when the
 * previous one is missing, expired, cancelled or failed. Null when nothing can be paid now.
 */
function happy_mollie_resume_partner_payment(PDO $pdo, array $order): ?string
{
    if (!happy_mollie_enabled() || ($order['status'] ?? '') !== 'requested') {
        return null;
    }
    $existing = (string) ($order['provider_payment_id'] ?? '');
    if ($existing !== '') {
        $res = happy_mollie_request('GET', '/payments/' . rawurlencode($existing));
        $status = (string) ($res['body']['status'] ?? '');
        $checkout = (string) ($res['body']['_links']['checkout']['href'] ?? '');
        if ($status === 'open' && $checkout !== '') {
            return $checkout;
        }
        if (in_array($status, ['paid', 'pending', 'authorized'], true) || $res === null) {
            return null; // already paid or being processed: never start a second charge
        }
    }
    return happy_mollie_start_partner_payment($pdo, $order);
}

/**
 * Webhook handler body: fetch the payment from Mollie and activate the order only when the
 * verified payment matches it exactly. Returns a short status for the JSON response.
 */
function happy_mollie_handle_webhook(PDO $pdo, string $paymentId): string
{
    $order = repo_find_partner_order_by_payment_id($pdo, $paymentId);
    if ($order === null) {
        return 'ignored';
    }
    if (($order['status'] ?? '') !== 'requested') {
        // Already paid (Mollie repeats webhooks) or cancelled by an admin: never (re)activate here.
        if (($order['status'] ?? '') === 'cancelled') {
            error_log('[happyalmere] Mollie webhook for cancelled partner order ' . (int) $order['id'] . '; check for a refund');
        }
        return 'not_open';
    }
    $res = happy_mollie_request('GET', '/payments/' . rawurlencode($paymentId));
    if ($res === null || $res['status'] !== 200 || $res['body'] === null) {
        // Non-200 makes Mollie retry the webhook later.
        throw new RuntimeException('Mollie payment lookup failed for ' . $paymentId);
    }
    $p = $res['body'];
    if (($p['status'] ?? '') !== 'paid') {
        return 'not_paid';
    }
    $expectedGross = (int) ($order['amount_gross_cents'] ?? 0);
    $matches = ($p['id'] ?? '') === $paymentId
        && ($p['amount']['currency'] ?? '') === 'EUR'
        && ($p['amount']['value'] ?? '') === happy_mollie_amount($expectedGross)
        && $expectedGross > 0
        && (int) ($p['metadata']['order_id'] ?? 0) === (int) $order['id'];
    if (!$matches) {
        error_log('[happyalmere] Mollie payment ' . $paymentId . ' does not match order ' . (int) $order['id'] . '; not activated');
        return 'mismatch';
    }
    if (repo_admin_activate_partner_order($pdo, (int) $order['id'], null, $paymentId)) {
        happy_issue_invoice_safely($pdo, (int) $order['id'], 'invoice');
    }
    return 'activated';
}
