<?php
declare(strict_types=1);

/**
 * Retention of accounts and declined requests (G07, owner decisions R2, R3 and R6 of 28 December 2026).
 * Called by happy_housekeeping(), so at most once an hour. The privacy page shows the same constants.
 */
const HAPPY_INACTIVE_MONTHS = 24;
const HAPPY_INACTIVE_WARNING_DAYS = 30;
const HAPPY_UNCONFIRMED_DAYS = 30;
const HAPPY_DECLINED_MONTHS = 12;

function happy_retention_run(PDO $pdo): void
{
    if (!happy_schema_has($pdo, '25_account_retention')) {
        return;
    }
    foreach (['business_submissions', 'business_claims'] as $table) {
        $pdo->exec("DELETE FROM {$table} WHERE status = 'rejected' AND reviewed_at < (UTC_TIMESTAMP() - INTERVAL " . HAPPY_DECLINED_MONTHS . ' MONTH)');
    }

    // Never an administrator, and never the owner of a listing with a running partner package.
    $mayGo = "u.role <> 'admin' AND NOT EXISTS (SELECT 1 FROM discovery_entries d WHERE d.owner_user_id = u.id "
        . "AND d.partner_tier <> 'free' AND (d.partner_until IS NULL OR d.partner_until >= UTC_DATE()))";

    // Without outgoing mail nobody can confirm, so nobody is removed for not confirming either.
    if (happy_email_confirmation_available($pdo)) {
        happy_retention_delete_accounts(
            $pdo,
            $mayGo . ' AND u.email_unconfirmed = 1 AND u.created_at < (NOW() - INTERVAL ' . HAPPY_UNCONFIRMED_DAYS . ' DAY)',
            'account.unconfirmed_deleted',
            'Account verwijderd: e-mailadres niet bevestigd binnen ' . HAPPY_UNCONFIRMED_DAYS . ' dagen.'
        );
    }

    // Sign-ins are recorded since SQL 14. Without a recorded one, count from that script at the earliest.
    $lastSeen = "COALESCE(u.last_login_at, GREATEST(u.created_at, COALESCE((SELECT m.applied_at FROM schema_migrations m WHERE m.version = '14_privacy_retention'), u.created_at)))";
    $deleteFrom = $lastSeen . ' + INTERVAL ' . HAPPY_INACTIVE_MONTHS . ' MONTH';
    $warningDays = 'INTERVAL ' . HAPPY_INACTIVE_WARNING_DAYS . ' DAY';

    // A warning from before the last sign-in does not count: signing in starts a new period.
    happy_retention_delete_accounts(
        $pdo,
        "{$mayGo} AND {$deleteFrom} < NOW() AND u.inactive_warned_at > {$lastSeen} AND u.inactive_warned_at < (NOW() - {$warningDays})",
        'account.inactive_deleted',
        'Account verwijderd: ' . HAPPY_INACTIVE_MONTHS . ' maanden niet ingelogd en vooraf gewaarschuwd.'
    );

    if (!happy_mail_enabled()) {
        return;
    }
    $due = $pdo->query(
        "SELECT u.id, u.email, DATE(GREATEST({$deleteFrom}, NOW() + {$warningDays})) AS delete_on FROM users u "
        . "WHERE {$mayGo} AND {$deleteFrom} < (NOW() + {$warningDays}) "
        . "AND (u.inactive_warned_at IS NULL OR u.inactive_warned_at <= {$lastSeen}) ORDER BY RAND() LIMIT 10"
    )->fetchAll();
    foreach ($due as $user) {
        happy_mail_inactive_warning($pdo, (int) $user['id'], (string) $user['email'], (string) $user['delete_on']);
    }
}

/** Deletes at most 50 accounts per run; the rest follows an hour later. $condition is fixed SQL about users u. */
function happy_retention_delete_accounts(PDO $pdo, string $condition, string $action, string $summary): void
{
    $ids = $pdo->query("SELECT u.id FROM users u WHERE {$condition} ORDER BY u.id LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        $pdo->beginTransaction();
        try {
            // Check again under a lock: the person may have signed in or confirmed a moment ago.
            $stmt = $pdo->prepare("SELECT u.id FROM users u WHERE u.id = ? AND {$condition} FOR UPDATE");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() !== false) {
                repo_delete_account($pdo, (int) $id, $action, $summary);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}

/** Dutch and English in one message, because the account does not record a language. */
function happy_mail_inactive_warning(PDO $pdo, int $userId, string $email, string $deleteOn): void
{
    $cfg = happy_load_config();
    $baseNl = rtrim((string) ($cfg['alternate_urls']['nl'] ?? $cfg['site_url']), '/');
    $baseEn = rtrim((string) ($cfg['alternate_urls']['en'] ?? $cfg['site_url']), '/');
    $date = new DateTimeImmutable($deleteOn);
    $body = "Hallo,\n\nJe hebt bijna " . HAPPY_INACTIVE_MONTHS . ' maanden niet ingelogd op HappyAlmere. We bewaren gegevens niet langer dan nodig. '
        . 'Daarom verwijderen we je account vanaf ' . $date->format('d-m-Y') . ", met je favorieten, aanmeldingen en foto's.\n\n"
        . "Wil je je account houden? Log dan voor die datum een keer in:\n" . $baseNl . "/account/login\n\n"
        . "Wil je het niet houden? Dan hoef je niets te doen. Facturen bewaren we zo lang de belastingwet dat vraagt.\n"
        . "\n---\n\n"
        . "Hello,\n\nYou have not signed in to HappyAlmere for almost " . HAPPY_INACTIVE_MONTHS . ' months. We do not keep data longer than needed. '
        . 'We will therefore delete your account from ' . $date->format('j F Y') . ", with your favourites, submissions and photos.\n\n"
        . "Do you want to keep your account? Sign in once before that date:\n" . $baseEn . "/account/login\n\n"
        . "If you do not want to keep it, you do not need to do anything. We keep invoices for as long as tax law requires.\n\nHappyAlmere\n";
    // Recorded only once the mail server has accepted the message, so a failed one is tried again.
    happy_mail_later($email, 'Je HappyAlmere-account wordt verwijderd / Your account will be deleted', $body, static function () use ($pdo, $userId): void {
        $pdo->prepare('UPDATE users SET inactive_warned_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$userId]);
    });
}
