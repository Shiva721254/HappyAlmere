<?php
declare(strict_types=1);

/**
 * "Download my data" (AVG/GDPR art. 15 and 20): everything stored about one account, as JSON.
 * Password hash, two-step key and recovery codes are left out: they are security keys, and a copy
 * in a download folder would only help an attacker. The file says that they exist.
 */
function happy_data_export(PDO $pdo, int $userId): array
{
    $rows = static function (string $sql) use ($pdo, $userId): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        return array_map(static function (array $row): array {
            unset($row['user_id'], $row['submitted_by_user_id']);
            return $row;
        }, $stmt->fetchAll());
    };
    $has = static fn(string $version): bool => happy_schema_has($pdo, $version);

    $account = $rows(
        'SELECT email, role, created_at, failed_attempts, locked_until'
        . ($has('14_privacy_retention') ? ', last_login_at' : '')
        . ($has('16_admin_two_factor') ? ', totp_secret IS NOT NULL AS two_step_login' : '')
        . ($has('21_email_confirmation') ? ', email_unconfirmed, confirm_mail_sent_at' : '')
        . ($has('25_account_retention') ? ', inactive_warned_at' : '')
        . ' FROM users WHERE id = ?'
    )[0];

    // SELECT * on purpose: a column added later is then part of the download as well.
    $edits = $has('17_listing_edits') ? $rows('SELECT * FROM listing_edits WHERE user_id = ? ORDER BY id') : [];
    foreach ($edits as &$edit) {
        $edit['changes'] = json_decode((string) $edit['changes'], true, 8, JSON_THROW_ON_ERROR);
    }
    unset($edit);
    $photos = $has('22_listing_photos') ? $rows('SELECT * FROM listing_photos WHERE user_id = ? ORDER BY id') : [];
    foreach ($photos as &$photo) {
        $photo['image'] = $photo['image'] === null ? null : 'data:image/jpeg;base64,' . base64_encode($photo['image']);
    }
    unset($photo);
    $invoices = $has('18_partner_invoices')
        ? $rows('SELECT i.invoice_number, i.kind, i.issued_on, i.data FROM partner_invoices i JOIN partner_orders o ON o.id = i.order_id WHERE o.user_id = ? ORDER BY i.id')
        : [];
    foreach ($invoices as &$invoice) {
        $invoice['data'] = json_decode((string) $invoice['data'], true, 8, JSON_THROW_ON_ERROR);
    }
    unset($invoice);

    return [
        'about' => [
            'nl' => 'Alle gegevens die HappyAlmere bij je account bewaart. Je wachtwoord is alleen als onomkeerbare code opgeslagen en staat, net als de sleutels voor tweestapslogin, niet in dit bestand. Doel en bewaartermijn per soort gegevens staan op ' . happy_load_config()['site_url'] . '/privacy.',
            'en' => 'All data HappyAlmere stores with your account. Your password is only stored as an irreversible code and, like the keys for two-step login, is not in this file. The purpose and retention of each kind of data are on ' . happy_load_config()['site_url'] . '/privacy.',
            'created_at_utc' => gmdate('Y-m-d H:i:s'),
        ],
        'account' => $account,
        'favourites' => $rows('SELECT * FROM user_favorites WHERE user_id = ?'),
        'owned_listings' => $rows('SELECT slug, title, owner_verified_at FROM discovery_entries WHERE owner_user_id = ? ORDER BY id'),
        'submitted_places' => $rows('SELECT * FROM business_submissions WHERE user_id = ? ORDER BY id'),
        'claims' => $rows('SELECT * FROM business_claims WHERE user_id = ? ORDER BY id'),
        'listing_changes' => $edits,
        'photos' => $photos,
        'submitted_events' => $rows('SELECT * FROM local_events WHERE submitted_by_user_id = ? ORDER BY id'),
        'partner_orders' => $rows('SELECT * FROM partner_orders WHERE user_id = ? ORDER BY id'),
        'invoices' => $invoices,
        'security_log' => $rows('SELECT action, summary, created_at FROM portal_audit_events WHERE actor_user_id = ? ORDER BY id'),
    ];
}

function happy_send_data_export(PDO $pdo, int $userId): never
{
    $json = json_encode(happy_data_export($pdo, $userId), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    repo_record_audit($pdo, $userId, 'account.exported', 'Eigen gegevens gedownload (AVG/GDPR).');
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="happyalmere-mijn-gegevens-' . gmdate('Y-m-d') . '.json"');
    header('Content-Length: ' . strlen($json));
    echo $json;
    exit;
}
