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
 * Sends the browser to Mollie's hosted checkout, through a page of our own. A direct redirect does
 * not work: Chrome, Edge and Safari apply "form-action 'self'" of our security policy to the
 * redirect after a form as well, and then silently stay on the form. Only Mollie's own https hosts are allowed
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
    header('Refresh: 0; url=' . $url);
    render_layout('Naar de betaling', view_checkout_handoff($url), ['noindex' => true]);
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
 * Call happy_mollie_checkout_url() instead: it guards against a second payment for the same order.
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
 * The checkout URL for an open order: that of its running Mollie payment, or of a new one when there
 * is none or the previous one has ended. Null when nothing can be paid now.
 *
 * An order must never have two payments that can both be paid, because only the last one is linked
 * to it. So a new payment starts only when Mollie says that the previous one has ended; when the
 * answer is unclear (an error, no answer) the owner has to try again later. The lock keeps two
 * clicks at the same moment from both creating one.
 */
function happy_mollie_checkout_url(PDO $pdo, int $orderId): ?string
{
    if (!happy_mollie_enabled()) {
        return null;
    }
    $lock = 'happy-pay-' . substr(hash('sha256', (string) happy_load_config()['db_name']), 0, 12) . '-' . $orderId;
    $stmt = $pdo->prepare('SELECT GET_LOCK(?, 20)');
    $stmt->execute([$lock]);
    if ((int) $stmt->fetchColumn() !== 1) {
        return null;
    }
    try {
        $stmt = $pdo->prepare("SELECT * FROM partner_orders WHERE id = ? AND status = 'requested'");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }
        $existing = (string) ($order['provider_payment_id'] ?? '');
        if ($existing !== '') {
            $res = happy_mollie_request('GET', '/payments/' . rawurlencode($existing));
            $status = $res !== null && $res['status'] === 200 ? (string) ($res['body']['status'] ?? '') : '';
            $checkout = (string) ($res['body']['_links']['checkout']['href'] ?? '');
            if ($status === 'open' && $checkout !== '') {
                return $checkout;
            }
            // 404: made with another key, for example the test key before the switch to live.
            if (!in_array($status, ['expired', 'canceled', 'failed'], true) && ($res['status'] ?? 0) !== 404) {
                return null;
            }
        }
        return happy_mollie_start_partner_payment($pdo, $order);
    } finally {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

/**
 * What to tell an owner who comes back from the checkout. Asks Mollie itself, so the package is
 * active at once and also when the webhook is late. Null when the order is not theirs.
 */
function happy_mollie_return_message(PDO $pdo, int $userId, string $reference): ?string
{
    $find = $pdo->prepare('SELECT status, provider_payment_id, activated_until FROM partner_orders WHERE invoice_reference = ? AND user_id = ?');
    $find->execute([$reference, $userId]);
    $order = $find->fetch();
    if (!$order) {
        return null;
    }
    $result = '';
    if ($order['status'] === 'requested' && !empty($order['provider_payment_id']) && happy_mollie_enabled()) {
        try {
            $result = happy_mollie_handle_webhook($pdo, (string) $order['provider_payment_id']);
        } catch (Throwable $e) {
            error_log('[happyalmere] payment check on return: ' . $e->getMessage());
        }
        $find->execute([$reference, $userId]);
        $order = $find->fetch();
    }
    return match (true) {
        $order['status'] === 'paid' => 'Bedankt! Je betaling is ontvangen en je partnerpakket is actief t/m ' . $order['activated_until'] . '.',
        $order['status'] === 'cancelled' => null,
        $result === 'mismatch', $result === 'needs_attention' => 'Je betaling is ontvangen, maar je pakket kon niet vanzelf starten. We hebben een melding gekregen en kijken ernaar.',
        $result === 'returned' => 'Je betaling is (deels) teruggestort. Je partnerpakket is niet gestart.',
        $result === 'failed' => 'De betaling is niet gelukt of afgebroken. Er is niets betaald. Met "Nu betalen" kun je het opnieuw proberen.',
        default => 'We hebben nog geen bevestiging van je betaling. Heb je betaald, dan wordt je partnerpakket vanzelf actief zodra Mollie dat doorgeeft. Heb je de betaling afgebroken, kies dan "Nu betalen" om het opnieuw te proberen.',
    };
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
    $res = happy_mollie_request('GET', '/payments/' . rawurlencode($paymentId));
    if ($res === null || $res['status'] !== 200 || $res['body'] === null) {
        // Non-200 makes Mollie retry the webhook later.
        throw new RuntimeException('Mollie payment lookup failed for ' . $paymentId);
    }
    $p = $res['body'];
    $cents = static fn(string $field): int => (int) round((float) ($p[$field]['value'] ?? 0) * 100);
    $returned = $cents('amountRefunded') + $cents('amountChargedBack');
    if (($order['status'] ?? '') !== 'requested') {
        // Already paid (Mollie repeats webhooks) or cancelled by an admin: never (re)activate here.
        if ($order['status'] === 'paid' && $returned > 0) {
            happy_partner_payment_alert($pdo, $order, $paymentId, 'Mollie heeft (een deel van) het geld teruggegeven aan de klant, maar het pakket is nog actief. Annuleer de bestelling als het pakket moet stoppen.');
        } elseif ($order['status'] === 'cancelled' && $order['paid_at'] === null && ($p['status'] ?? '') === 'paid' && $returned < $cents('amount')) {
            happy_partner_payment_alert($pdo, $order, $paymentId, 'De klant heeft betaald nadat de bestelling was geannuleerd. Betaal het bedrag terug in Mollie.');
        }
        return 'not_open';
    }
    if (($p['status'] ?? '') !== 'paid') {
        return in_array($p['status'] ?? '', ['expired', 'canceled', 'failed'], true) ? 'failed' : 'not_paid';
    }
    // Mollie keeps the status "paid" after a refund or chargeback, so look at the money as well.
    if ($returned > 0) {
        happy_partner_payment_alert($pdo, $order, $paymentId, 'Mollie heeft (een deel van) het geld teruggegeven voordat het pakket was gestart. Het pakket start niet vanzelf. Annuleer de bestelling.');
        return 'returned';
    }
    $expectedGross = (int) ($order['amount_gross_cents'] ?? 0);
    $matches = ($p['id'] ?? '') === $paymentId
        && ($p['amount']['currency'] ?? '') === 'EUR'
        && ($p['amount']['value'] ?? '') === happy_mollie_amount($expectedGross)
        && $expectedGross > 0
        && (int) ($p['metadata']['order_id'] ?? 0) === (int) $order['id'];
    if (!$matches) {
        error_log('[happyalmere] Mollie payment ' . $paymentId . ' does not match order ' . (int) $order['id'] . '; not activated');
        happy_partner_payment_alert($pdo, $order, $paymentId, 'Het betaalde bedrag of het ordernummer klopt niet met de bestelling. Het pakket is niet geactiveerd. Controleer de betaling in Mollie.');
        return 'mismatch';
    }
    if (repo_admin_activate_partner_order($pdo, (int) $order['id'], null, $paymentId)) {
        happy_issue_invoice_safely($pdo, (int) $order['id'], 'invoice');
        return 'activated';
    }
    // Not activated: another webhook was first, or the money is in but the package cannot start.
    $order = repo_find_partner_order_by_payment_id($pdo, $paymentId) ?? $order;
    if ($order['status'] !== 'paid') {
        happy_partner_payment_alert($pdo, $order, $paymentId, 'De klant heeft betaald, maar het pakket is niet geactiveerd: ' . (repo_partner_activation_problem($pdo, $order) ?? 'onbekende oorzaak.') . ' Activeer het na controle zelf of betaal het bedrag terug in Mollie.');
        return 'needs_attention';
    }
    return 'activated';
}

/**
 * Tells the administrators, once per payment and reason, about money that needs a decision: by
 * e-mail and on /admin/partners. The audit log keeps it.
 */
function happy_partner_payment_alert(PDO $pdo, array $order, string $paymentId, string $what): void
{
    $summary = mb_substr($order['invoice_reference'] . ' (' . $paymentId . '): ' . $what, 0, 300, 'UTF-8');
    $stmt = $pdo->prepare("SELECT 1 FROM portal_audit_events WHERE action = 'partner.payment_alert' AND summary = ? LIMIT 1");
    $stmt->execute([$summary]);
    if ($stmt->fetchColumn()) {
        return;
    }
    repo_record_audit($pdo, null, 'partner.payment_alert', $summary);
    foreach ($pdo->query("SELECT email FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN) as $email) {
        happy_mail_later((string) $email, 'Betaling vraagt aandacht: ' . $order['invoice_reference'], "Hallo,\n\n" . $summary . "\n\n" . happy_load_config()['site_url'] . "/admin/partners\n\nHappyAlmere\n");
    }
}

/** Alerts of the last 30 days, newest first. */
function repo_partner_payment_alerts(PDO $pdo): array
{
    return $pdo->query("SELECT summary, created_at FROM portal_audit_events WHERE action = 'partner.payment_alert' AND created_at > (NOW() - INTERVAL 30 DAY) ORDER BY id DESC LIMIT 20")->fetchAll();
}
