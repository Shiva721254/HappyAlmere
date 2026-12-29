<?php
declare(strict_types=1);

/**
 * Invoices and credit notes for partner packages, as a PDF made on our own server.
 *
 * On when SQL 18 is applied and the seller's name, address, KvK and VAT number are configured.
 * An invoice is issued when a package is paid, or earlier by an administrator when the customer
 * pays by bank transfer. Cancelling an invoiced order issues a credit note; an issued invoice is
 * never changed or deleted.
 */
function happy_invoices_enabled(PDO $pdo): bool
{
    $cfg = happy_load_config();
    foreach (['controller_name', 'controller_address', 'controller_kvk', 'company_vat_id'] as $key) {
        if (trim((string) ($cfg[$key] ?? '')) === '') {
            return false;
        }
    }
    return happy_schema_has($pdo, '18_partner_invoices');
}

/** Billing details from the order form. Returns [values, error]. */
function happy_billing_input(array $post): array
{
    $text = static fn(string $k): string => happy_mail_line(is_string($post[$k] ?? null) ? $post[$k] : '');
    $v = [
        'billingName' => $text('billingName'),
        'billingStreet' => $text('billingStreet'),
        'billingCity' => $text('billingCity'),
        'billingVatId' => strtoupper(preg_replace('/[\s.]/', '', $text('billingVatId')) ?? ''),
    ];
    $err = null;
    foreach (['billingName' => 'de naam van je bedrijf', 'billingStreet' => 'je straat en huisnummer', 'billingCity' => 'je postcode en plaats'] as $k => $what) {
        $len = mb_strlen($v[$k], 'UTF-8');
        if ($len < 3 || $len > 120) {
            $err ??= 'Vul ' . $what . ' in voor de factuur (3 tot 120 tekens).';
        }
    }
    if ($v['billingVatId'] !== '' && !preg_match('/^[A-Z]{2}[A-Z0-9]{2,13}$/', $v['billingVatId'])) {
        $err ??= 'Vul een geldig btw-nummer in, bijvoorbeeld NL123456789B01, of laat het leeg.';
    }
    return [$v, $err];
}

function repo_set_order_billing(PDO $pdo, int $orderId, array $billing): void
{
    $pdo->prepare('UPDATE partner_orders SET billing_name = ?, billing_street = ?, billing_city = ?, billing_vat_id = ? WHERE id = ?')
        ->execute([$billing['billingName'], $billing['billingStreet'], $billing['billingCity'], $billing['billingVatId'] ?: null, $orderId]);
}

/** Next number of a series. Must run inside the transaction that stores the invoice. */
function happy_next_invoice_number(PDO $pdo, string $series, string $year): string
{
    $pdo->prepare(
        'INSERT INTO invoice_counters (series, invoice_year, last_number) VALUES (?, ?, 1) '
        . 'ON DUPLICATE KEY UPDATE last_number = last_number + 1'
    )->execute([$series, $year]);
    $stmt = $pdo->prepare('SELECT last_number FROM invoice_counters WHERE series = ? AND invoice_year = ?');
    $stmt->execute([$series, $year]);
    return sprintf('%s-%s-%04d', $series, $year, (int) $stmt->fetchColumn());
}

/**
 * Issues the invoice ('invoice') or credit note ('credit') of an order once. Returns its number,
 * the existing number when there already is one, or null when it cannot be issued.
 */
function happy_issue_invoice(PDO $pdo, int $orderId, string $kind): ?string
{
    if (!happy_invoices_enabled($pdo)) {
        return null;
    }
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT o.*, COALESCE(d.title, o.entry_slug) AS entry_title FROM partner_orders o LEFT JOIN discovery_entries d ON d.slug = o.entry_slug WHERE o.id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        $stmt = $pdo->prepare('SELECT kind, invoice_number, data FROM partner_invoices WHERE order_id = ?');
        $stmt->execute([$orderId]);
        $existing = array_column($stmt->fetchAll(), null, 'kind');
        if (isset($existing[$kind])) {
            $pdo->rollBack();
            return (string) $existing[$kind]['invoice_number'];
        }
        $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d');
        if ($kind === 'credit') {
            if (!isset($existing['invoice'])) {
                $pdo->rollBack();
                return null;
            }
            $original = $existing['invoice'];
            $data = json_decode((string) $original['data'], true, 8, JSON_THROW_ON_ERROR);
            $data['credits'] = (string) $original['invoice_number'];
            $data['net'] = -$data['net'];
            $data['vat'] = -$data['vat'];
            $series = $data['series'];
        } else {
            if (!$order || $order['status'] === 'cancelled' || trim((string) $order['billing_name']) === '') {
                $pdo->rollBack();
                return null;
            }
            $cfg = happy_load_config();
            $net = (int) $order['amount_cents'];
            $gross = (int) ($order['amount_gross_cents'] ?? 0) ?: happy_partner_gross_cents($net);
            $paid = $order['status'] === 'paid';
            $series = $order['provider'] === 'mollie' && str_starts_with(happy_mollie_api_key(), 'test_') ? 'TEST' : 'F';
            $data = [
                'series' => $series,
                'seller' => [
                    'name' => (string) $cfg['controller_name'],
                    'address' => (string) $cfg['controller_address'],
                    'kvk' => (string) $cfg['controller_kvk'],
                    'vat_id' => (string) $cfg['company_vat_id'],
                    'iban' => trim((string) ($cfg['company_iban'] ?? '')),
                ],
                'buyer' => [
                    'name' => (string) $order['billing_name'],
                    'street' => (string) $order['billing_street'],
                    'city' => (string) $order['billing_city'],
                    'vat_id' => (string) ($order['billing_vat_id'] ?? ''),
                ],
                'reference' => (string) $order['invoice_reference'],
                'description' => 'Partnerpakket ' . (happy_partner_catalog()[$order['tier']]['name_nl'] ?? (string) $order['tier']) . ' voor ' . $order['entry_title'],
                'months' => (int) $order['billing_months'],
                'net' => $net,
                'vat' => $gross - $net,
                'vat_rate' => $net > 0 ? (int) round(($gross - $net) * 100 / $net) : 0,
                'vat_note' => trim((string) ($cfg['invoice_vat_note'] ?? '')),
                'paid_on' => $paid ? (new DateTimeImmutable((string) $order['paid_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('Y-m-d') : null,
                'until' => $paid ? (string) $order['activated_until'] : null,
            ];
        }
        $data['kind'] = $kind;
        $data['issued_on'] = $today;
        $data['number'] = $number = happy_next_invoice_number($pdo, $series, substr($today, 0, 4));
        $pdo->prepare('INSERT INTO partner_invoices (order_id, kind, invoice_number, net_cents, vat_cents, data, issued_on) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$orderId, $kind, $number, $data['net'], $data['vat'], json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $today]);
        repo_record_audit($pdo, null, 'invoice.' . $kind, ($kind === 'credit' ? 'Creditfactuur ' : 'Factuur ') . $number . ' gemaakt voor partnerorder #' . $orderId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $email = (string) ($order['customer_email'] ?? '');
    if ($order['user_id'] !== null && $email !== '') {
        $what = $kind === 'credit' ? 'creditfactuur' : 'factuur';
        happy_mail_later($email, ucfirst($what) . ' ' . $number . ' van HappyAlmere', "Hallo,\n\nJe " . $what . ' ' . $number . " staat klaar in je ondernemersportaal:\n"
            . happy_load_config()['site_url'] . "/portal\n\nHappyAlmere\n");
    }
    return $number;
}

/** For use after a payment or cancellation is saved: a failure is logged and can be retried by an administrator. */
function happy_issue_invoice_safely(PDO $pdo, int $orderId, string $kind): void
{
    try {
        happy_issue_invoice($pdo, $orderId, $kind);
    } catch (Throwable $e) {
        error_log('[happyalmere] invoice for partner order ' . $orderId . ' not issued: ' . get_class($e) . ': ' . $e->getMessage());
    }
}

/** Invoices by order id: [orderId => [['id' => .., 'kind' => .., 'invoice_number' => ..], ..]]. */
function repo_invoices_by_order(PDO $pdo, array $orders): array
{
    if ($orders === [] || !happy_schema_has($pdo, '18_partner_invoices')) {
        return [];
    }
    $ids = array_map(static fn(array $o): int => (int) $o['id'], $orders);
    $stmt = $pdo->prepare('SELECT id, order_id, kind, invoice_number FROM partner_invoices WHERE order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
    $stmt->execute($ids);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(int) $row['order_id']][] = $row;
    }
    return $out;
}

/** Frozen invoice data; with a user id only when that user placed the order. */
function repo_invoice_data(PDO $pdo, int $invoiceId, ?int $userId): ?array
{
    if (!happy_schema_has($pdo, '18_partner_invoices')) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT i.data, o.user_id FROM partner_invoices i JOIN partner_orders o ON o.id = i.order_id WHERE i.id = ?');
    $stmt->execute([$invoiceId]);
    $row = $stmt->fetch();
    if (!$row || ($userId !== null && ($row['user_id'] === null || (int) $row['user_id'] !== $userId))) {
        return null;
    }
    return json_decode((string) $row['data'], true, 8, JSON_THROW_ON_ERROR);
}

function happy_send_invoice_pdf(array $data): never
{
    $pdf = happy_invoice_pdf($data);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="HappyAlmere-' . preg_replace('/[^A-Z0-9-]/', '', $data['number']) . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

function happy_invoice_pdf(array $d): string
{
    $euro = static fn(int $cents): string => ($cents < 0 ? '-' : '') . '€ ' . number_format(abs($cents) / 100, 2, ',', '.');
    $date = static fn(string $ymd): string => implode('-', array_reverse(explode('-', $ymd)));
    $credit = $d['kind'] === 'credit';
    $lines = []; // [x, y, size, bold, text, right-aligned]
    $lines[] = [50, 780, 20, true, 'HappyAlmere', false];
    $lines[] = [545, 780, 20, true, $credit ? 'CREDITFACTUUR' : 'FACTUUR', true];
    if ($d['series'] === 'TEST') {
        $lines[] = [50, 755, 11, true, 'TESTFACTUUR: betaling in testmodus, geen geldige factuur.', false];
    }

    $block = static function (float $x, float $y, array $rows) use (&$lines): void {
        foreach ($rows as $i => $row) {
            foreach (happy_pdf_wrap($row, 44) as $part) {
                $lines[] = [$x, $y, 10, $i === 0, $part, false];
                $y -= 14;
            }
        }
    };
    $block(50, 720, array_filter([
        $d['seller']['name'], $d['seller']['address'], 'KvK ' . $d['seller']['kvk'], 'Btw-nummer ' . $d['seller']['vat_id'],
    ]));
    $block(320, 720, array_filter([
        'Aan: ' . $d['buyer']['name'], $d['buyer']['street'], $d['buyer']['city'],
        $d['buyer']['vat_id'] !== '' ? 'Btw-nummer ' . $d['buyer']['vat_id'] : '',
    ]));
    $block(50, 610, array_filter([
        ($credit ? 'Creditfactuurnummer: ' : 'Factuurnummer: ') . $d['number'],
        'Factuurdatum: ' . $date($d['issued_on']),
        'Referentie: ' . $d['reference'],
        $credit ? 'Correctie op factuur: ' . $d['credits'] : '',
    ]));

    $y = 520;
    $lines[] = [50, $y, 10, true, 'Omschrijving', false];
    $lines[] = [420, $y, 10, true, 'Aantal', true];
    $lines[] = [545, $y, 10, true, 'Bedrag excl. btw', true];
    $rules = [$y - 6];
    $y -= 24;
    $lines[] = [420, $y, 10, false, '1', true];
    $lines[] = [545, $y, 10, false, $euro($d['net']), true];
    $period = $d['paid_on'] !== null
        ? ($d['until'] > happy_partner_period_end($d['paid_on'], $d['months'])
            ? 'Verlenging met ' . $d['months'] . ' maanden, t/m ' . $date($d['until'])
            : 'Looptijd ' . $d['months'] . ' maanden: ' . $date($d['paid_on']) . ' t/m ' . $date($d['until']))
        : 'Looptijd ' . $d['months'] . ' maanden vanaf ontvangst van de betaling';
    foreach ([...happy_pdf_wrap($d['description'], 58), $period] as $part) {
        $lines[] = [50, $y, 10, false, $part, false];
        $y -= 14;
    }
    $rules[] = $y;
    foreach ([
        ['Subtotaal', $d['net'], false],
        ['Btw ' . $d['vat_rate'] . '%', $d['vat'], false],
        ['Totaal incl. btw', $d['net'] + $d['vat'], true],
    ] as [$label, $cents, $bold]) {
        $y -= 20;
        $lines[] = [420, $y, 10, $bold, $label, true];
        $lines[] = [545, $y, 10, $bold, $euro($cents), true];
    }
    $y -= 45;
    $closing = $credit
        ? ['Met deze creditfactuur vervalt factuur ' . $d['credits'] . '.']
        : ($d['paid_on'] !== null
            ? ['Betaald op ' . $date($d['paid_on']) . '. Je hoeft niets meer te doen.']
            : ['Betaal het totaalbedrag binnen 14 dagen' . ($d['seller']['iban'] !== '' ? ' op ' . $d['seller']['iban'] . ' t.n.v. ' . $d['seller']['name'] : '') . ' en vermeld factuurnummer ' . $d['number'] . '.']);
    if ($d['vat_note'] !== '') {
        $closing[] = $d['vat_note'];
    }
    foreach ($closing as $text) {
        foreach (happy_pdf_wrap($text, 95) as $part) {
            $lines[] = [50, $y, 10, false, $part, false];
            $y -= 14;
        }
        $y -= 6;
    }
    return happy_pdf_document([[$lines, $rules]], ($credit ? 'Creditfactuur ' : 'Factuur ') . $d['number']);
}

/** @return list<string> */
function happy_pdf_wrap(string $text, int $width): array
{
    $out = [''];
    foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
        foreach (mb_str_split($word, $width, 'UTF-8') as $part) {
            $last = array_key_last($out);
            $joined = $out[$last] === '' ? $part : $out[$last] . ' ' . $part;
            if (mb_strlen($joined, 'UTF-8') <= $width) {
                $out[$last] = $joined;
            } else {
                $out[] = $part;
            }
        }
    }
    return $out;
}

/** A4 pages, each [lines, rules], with the standard Helvetica fonts, which every PDF reader has built in. */
function happy_pdf_document(array $pages, string $title): string
{
    $encode = static function (string $s): string {
        $ansi = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return $ansi === false ? mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : $ansi;
    };
    $escape = static fn(string $s): string => strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
    $regular = happy_pdf_widths(false);
    $bold = happy_pdf_widths(true);
    $font = '<< /Type /Font /Subtype /Type1 /BaseFont /%s /Encoding /WinAnsiEncoding >>';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R /Lang (nl-NL) >>',
        '', // The list of pages, filled in below.
        sprintf($font, 'Helvetica'),
        sprintf($font, 'Helvetica-Bold'),
        '<< /Title (' . $escape($encode($title)) . ') /Producer (HappyAlmere) >>',
    ];
    $kids = [];
    foreach ($pages as [$lines, $rules]) {
        $stream = "0.5 w\n";
        foreach ($rules as $y) {
            $stream .= sprintf("50 %.1F m 545 %.1F l S\n", $y, $y);
        }
        foreach ($lines as [$x, $y, $size, $isBold, $text, $right]) {
            $ansi = $encode($text);
            if ($right) {
                $width = 0;
                foreach (str_split($ansi) as $char) {
                    $width += ($isBold ? $bold : $regular)[ord($char)] ?? 556;
                }
                $x -= $width * $size / 1000;
            }
            $stream .= sprintf("BT /F%d %d Tf %.2F %.2F Td (%s) Tj ET\n", $isBold ? 2 : 1, $size, $x, $y, $escape($ansi));
        }
        $kids[] = (count($objects) + 1) . ' 0 R';
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ' . (count($objects) + 2) . ' 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> >>';
        $objects[] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
    }
    $objects[1] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($pages) . ' >>';
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objects as $i => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }
    $start = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    return $pdf . 'trailer << /Size ' . (count($objects) + 1) . ' /Root 1 0 R /Info 5 0 R >>' . "\nstartxref\n" . $start . "\n%%EOF\n";
}

/** Helvetica character widths (1/1000 em) for the characters used in right-aligned text. */
function happy_pdf_widths(bool $bold): array
{
    $groups = $bold
        ? [278 => ' .,ilI', 333 => '-(tf)', 389 => 'r', 500 => 'z', 556 => '0123456789aceksvxyJ', 611 => 'bdghnopquFTZL', 667 => 'ESVXYP', 722 => 'ABCDHKNRU', 778 => 'GOQw', 889 => 'm%', 833 => 'M']
        : [278 => ' .,tfI', 222 => 'ilj', 333 => '-(r)', 556 => '0123456789abdeghnopquL', 500 => 'ckvsxyzJ', 611 => 'FTZ', 667 => 'ABEKPSVXY', 722 => 'CDHNRUw', 778 => 'GOQ', 833 => 'mM', 889 => '%'];
    $out = [0x80 => 556];
    foreach ($groups as $width => $chars) {
        foreach (str_split($chars) as $char) {
            $out[ord($char)] ??= $width;
        }
    }
    return $out;
}
