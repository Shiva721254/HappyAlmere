<?php
declare(strict_types=1);

/**
 * Outgoing service e-mail over SMTP (password reset, moderation decisions, security notices).
 *
 * Off until 'smtp_host' and 'mail_from' are configured. The connection uses TLS with certificate
 * verification. 'smtp_security' => 'none' exists for the local test mailbox only, and is refused
 * together with a password so credentials never travel unencrypted.
 * A mail failure is logged without addresses or content and never breaks the visitor's action.
 */
function happy_mail_enabled(): bool
{
    $cfg = happy_load_config();
    return trim((string) ($cfg['smtp_host'] ?? '')) !== ''
        && filter_var((string) ($cfg['mail_from'] ?? ''), FILTER_VALIDATE_EMAIL) !== false;
}

/** Header-safe single line: no CR, LF or other control characters. */
function happy_mail_line(string $value): string
{
    return trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '');
}

/** RFC 2047 encoded header text, split so that no encoded word exceeds 75 characters. */
function happy_mail_header_text(string $value): string
{
    $value = happy_mail_line($value);
    if (preg_match('/^[\x20-\x7E]*$/', $value) && strlen($value) <= 60) {
        return $value;
    }
    $words = [];
    foreach (mb_str_split($value, 11, 'UTF-8') as $chunk) {
        $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
    }
    return implode("\r\n ", $words);
}

function happy_mail_message(string $to, string $subject, string $body): string
{
    $cfg = happy_load_config();
    $from = (string) $cfg['mail_from'];
    $domain = substr((string) strrchr($from, '@'), 1);
    $headers = [
        'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
        'From: HappyAlmere <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: ' . happy_mail_header_text($subject),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
        'Auto-Submitted: auto-generated',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    $text = str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $body));
    // Base64 lines never start with a dot, so SMTP dot-stuffing is not needed.
    return implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($text), 76, "\r\n");
}

/** @param resource $conn */
function happy_smtp_command($conn, ?string $command, array $expected, string $step): void
{
    if ($command !== null) {
        $data = $command . "\r\n";
        for ($sent = 0, $len = strlen($data); $sent < $len; $sent += $n) {
            $n = fwrite($conn, substr($data, $sent));
            if ($n === false || $n === 0) {
                throw new RuntimeException('SMTP write failed at ' . $step);
            }
        }
    }
    $code = 0;
    do {
        $line = fgets($conn, 1024);
        if ($line === false) {
            throw new RuntimeException('SMTP connection lost at ' . $step);
        }
        $code = (int) substr($line, 0, 3);
    } while (isset($line[3]) && $line[3] === '-');
    if (!in_array($code, $expected, true)) {
        // Only the step and code: server replies can repeat the recipient's address.
        throw new RuntimeException('SMTP answered ' . $code . ' at ' . $step);
    }
}

/** Sends one message now. Returns false (and logs why) when it could not be handed over. */
function happy_mail_send(string $to, string $subject, string $body): bool
{
    if (!happy_mail_enabled() || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $cfg = happy_load_config();
    $host = trim((string) $cfg['smtp_host']);
    $user = (string) ($cfg['smtp_user'] ?? '');
    $password = (string) ($cfg['smtp_password'] ?? '');
    $plain = ($cfg['smtp_security'] ?? 'ssl') === 'none';
    $conn = null;
    try {
        if ($plain && $user !== '') {
            throw new RuntimeException('refusing to send SMTP credentials without TLS');
        }
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ]]);
        $conn = @stream_socket_client(
            ($plain ? 'tcp://' : 'ssl://') . $host . ':' . (int) ($cfg['smtp_port'] ?? 465),
            $errno,
            $errstr,
            8,
            STREAM_CLIENT_CONNECT,
            $context
        );
        if ($conn === false) {
            $conn = null;
            throw new RuntimeException('SMTP connection failed (' . (int) $errno . ')');
        }
        stream_set_timeout($conn, 8);
        $from = (string) $cfg['mail_from'];
        happy_smtp_command($conn, null, [220], 'greeting');
        happy_smtp_command($conn, 'EHLO ' . substr((string) strrchr($from, '@'), 1), [250], 'EHLO');
        if ($user !== '') {
            happy_smtp_command($conn, 'AUTH LOGIN', [334], 'AUTH');
            happy_smtp_command($conn, base64_encode($user), [334], 'AUTH user');
            happy_smtp_command($conn, base64_encode($password), [235], 'AUTH password');
        }
        happy_smtp_command($conn, 'MAIL FROM:<' . $from . '>', [250], 'MAIL FROM');
        happy_smtp_command($conn, 'RCPT TO:<' . $to . '>', [250, 251], 'RCPT TO');
        happy_smtp_command($conn, 'DATA', [354], 'DATA');
        happy_smtp_command($conn, happy_mail_message($to, $subject, $body) . '.', [250], 'message');
        @fwrite($conn, "QUIT\r\n");
        return true;
    } catch (Throwable $e) {
        error_log('[happyalmere] mail not sent: ' . $e->getMessage());
        return false;
    } finally {
        if (is_resource($conn)) {
            fclose($conn);
        }
    }
}

/**
 * Sends after the response, so a slow mail server does not hold up the page and (where PHP runs as
 * FastCGI) the response time does not reveal whether an address has an account.
 * $onSent runs only when the mail server accepted the message.
 */
function happy_mail_later(string $to, string $subject, string $body, ?Closure $onSent = null): void
{
    if (!happy_mail_enabled()) {
        return;
    }
    static $queue = null;
    if ($queue === null) {
        $queue = new ArrayObject();
        register_shutdown_function(static function () use ($queue): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            foreach ($queue as [$to, $subject, $body, $onSent]) {
                if (happy_mail_send($to, $subject, $body) && $onSent !== null) {
                    $onSent();
                }
            }
        });
    }
    $queue->append([$to, $subject, $body, $onSent]);
}

// --- Password reset ---

const HAPPY_RESET_MINUTES = 60;

function happy_password_reset_available(PDO $pdo): bool
{
    return happy_mail_enabled() && happy_schema_has($pdo, '15_password_reset');
}

/** Mails a single-use link when the account exists. The caller shows the same answer either way. */
function happy_password_reset_request(PDO $pdo, string $email): void
{
    $stmt = $pdo->prepare('SELECT id, email FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user) {
        return;
    }
    // At most 3 links an hour per account, whatever IP address asks: nobody can flood a mailbox.
    $recent = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL 1 HOUR)');
    $recent->execute([$user['id']]);
    if ((int) $recent->fetchColumn() >= 3) {
        return;
    }
    $token = bin2hex(random_bytes(32));
    $pdo->prepare(
        'INSERT INTO password_reset_tokens (user_id, token_hash, created_at, expires_at) '
        . 'VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL ' . HAPPY_RESET_MINUTES . ' MINUTE)'
    )->execute([$user['id'], hash('sha256', $token)]);

    // site_url comes from the configuration, never from the Host header, so a forged request
    // cannot put another domain in the link.
    $link = happy_load_config()['site_url'] . '/account/wachtwoord-herstellen?token=' . $token;
    happy_mail_later((string) $user['email'], t('reset_mail_subject'), t('reset_mail_body', [
        'link' => $link,
        'minutes' => (string) HAPPY_RESET_MINUTES,
    ]));
}

function happy_password_reset_valid(PDO $pdo, string $token): bool
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM password_reset_tokens WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP()');
    $stmt->execute([hash('sha256', $token)]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Uses the token and sets the new password. All sessions of the account end, because their
 * fingerprint of the password no longer matches. False when the token is unknown, used or expired.
 */
function happy_password_reset_complete(PDO $pdo, string $token, string $newPassphrase): bool
{
    if (!happy_password_reset_valid($pdo, $token)) {
        return false;
    }
    $newHash = happy_hash_passphrase($newPassphrase);
    $pdo->beginTransaction();
    try {
        // FOR UPDATE: two simultaneous requests cannot both use the same link.
        $stmt = $pdo->prepare(
            'SELECT u.id, u.email FROM password_reset_tokens r JOIN users u ON u.id = r.user_id '
            . 'WHERE r.token_hash = ? AND r.expires_at > UTC_TIMESTAMP() FOR UPDATE'
        );
        $stmt->execute([hash('sha256', $token)]);
        $user = $stmt->fetch();
        if (!$user) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('UPDATE users SET pass_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?')
            ->execute([$newHash, $user['id']]);
        $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = ?')->execute([$user['id']]);
        // Opening the reset link proves the same as the confirmation link: the mailbox is theirs.
        happy_email_mark_confirmed($pdo, (int) $user['id']);
        repo_record_audit($pdo, (int) $user['id'], 'account.password_reset', 'Wachtwoord hersteld via e-maillink.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    happy_mail_password_changed((string) $user['email']);
    return true;
}

// --- E-mail confirmation at sign-up ---

const HAPPY_CONFIRM_HOURS = 48;

/** Only when we can really send the link; otherwise new accounts work without confirmation. */
function happy_email_confirmation_available(PDO $pdo): bool
{
    return happy_mail_enabled() && happy_tip_key() !== null && happy_schema_has($pdo, '21_email_confirmation');
}

/** True when this account must confirm its address before it can send something to the editors. */
function happy_must_confirm_email(PDO $pdo, array $user): bool
{
    return (int) ($user['email_unconfirmed'] ?? 0) === 1 && happy_email_confirmation_available($pdo);
}

function happy_email_confirm_signature(int $userId, string $email, int $expires): string
{
    return hash_hmac('sha256', 'confirm-email|' . $userId . '|' . $email . '|' . $expires, (string) happy_tip_key());
}

/** Mails the link, at most once every 5 minutes per account. False when it was sent too recently. */
function happy_email_confirm_send(PDO $pdo, int $userId, string $email): bool
{
    $stmt = $pdo->prepare(
        'UPDATE users SET confirm_mail_sent_at = UTC_TIMESTAMP() WHERE id = ? AND email_unconfirmed = 1 '
        . 'AND (confirm_mail_sent_at IS NULL OR confirm_mail_sent_at < UTC_TIMESTAMP() - INTERVAL 5 MINUTE)'
    );
    $stmt->execute([$userId]);
    if ($stmt->rowCount() === 0) {
        return false;
    }
    $expires = time() + HAPPY_CONFIRM_HOURS * 3600;
    $token = $userId . '.' . $expires . '.' . happy_email_confirm_signature($userId, $email, $expires);
    // site_url comes from the configuration, never from the Host header (see the password reset).
    happy_mail_later($email, t('confirm_mail_subject'), t('confirm_mail_body', [
        'link' => happy_load_config()['site_url'] . '/account/email-bevestigen?token=' . $token,
        'hours' => (string) HAPPY_CONFIRM_HOURS,
        'days' => (string) HAPPY_UNCONFIRMED_DAYS,
    ]));
    return true;
}

/** The account a link belongs to, or null when the link is changed, expired or for an old address. */
function happy_email_confirm_user(PDO $pdo, string $token): ?array
{
    if (happy_tip_key() === null || !preg_match('/^(\d{1,10})\.(\d{10})\.([a-f0-9]{64})$/', $token, $m) || (int) $m[2] < time()) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, email, email_unconfirmed FROM users WHERE id = ?');
    $stmt->execute([(int) $m[1]]);
    $user = $stmt->fetch();
    return $user && hash_equals(happy_email_confirm_signature((int) $user['id'], (string) $user['email'], (int) $m[2]), $m[3]) ? $user : null;
}

function happy_email_mark_confirmed(PDO $pdo, int $userId): void
{
    if (!happy_schema_has($pdo, '21_email_confirmation')) {
        return;
    }
    $stmt = $pdo->prepare('UPDATE users SET email_unconfirmed = 0 WHERE id = ? AND email_unconfirmed = 1');
    $stmt->execute([$userId]);
    if ($stmt->rowCount() > 0) {
        repo_record_audit($pdo, $userId, 'account.email_confirmed', 'E-mailadres bevestigd.');
    }
}

function happy_mail_password_changed(string $email): void
{
    happy_mail_later($email, t('pw_changed_mail_subject'), t('pw_changed_mail_body'));
}

// --- Moderation decisions ---

/**
 * Tells the submitter about a decision on a submission, claim, listing change or event. Dutch and English in one
 * message, because the account does not record a language.
 */
function happy_mail_decision(PDO $pdo, string $kind, int $id, bool $approved): void
{
    if (!happy_mail_enabled()) {
        return;
    }
    $sql = match ($kind) {
        'submission' => 'SELECT u.email, s.title, s.moderator_note AS note, s.published_slug AS slug FROM business_submissions s JOIN users u ON u.id = s.user_id WHERE s.id = ?',
        'claim' => 'SELECT u.email, COALESCE(d.title, c.entry_slug) AS title, c.moderator_note AS note, c.entry_slug AS slug FROM business_claims c JOIN users u ON u.id = c.user_id LEFT JOIN discovery_entries d ON d.slug = c.entry_slug WHERE c.id = ?',
        'edit' => 'SELECT u.email, COALESCE(d.title, l.entry_slug) AS title, l.moderator_note AS note, l.entry_slug AS slug FROM listing_edits l JOIN users u ON u.id = l.user_id LEFT JOIN discovery_entries d ON d.slug = l.entry_slug WHERE l.id = ?',
        'photo' => 'SELECT u.email, COALESCE(d.title, p.entry_slug) AS title, p.moderator_note AS note, p.entry_slug AS slug FROM listing_photos p JOIN users u ON u.id = p.user_id LEFT JOIN discovery_entries d ON d.slug = p.entry_slug WHERE p.id = ?',
        'event' => 'SELECT u.email, l.title, ' . (happy_schema_has($pdo, '19_event_times_and_details') ? 'l.moderator_note' : 'NULL') . " AS note, l.slug FROM local_events l JOIN users u ON u.id = l.submitted_by_user_id WHERE l.id = ? AND u.role <> 'admin'",
    };
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        // The decision itself is already saved; a missing notice must not look like a failure.
        error_log('[happyalmere] decision mail skipped: ' . get_class($e));
        return;
    }
    if (!$row) {
        return;
    }
    $cfg = happy_load_config();
    $baseNl = rtrim((string) ($cfg['alternate_urls']['nl'] ?? $cfg['site_url']), '/');
    $baseEn = rtrim((string) ($cfg['alternate_urls']['en'] ?? $cfg['site_url']), '/');
    [$whatNl, $whatEn] = match ($kind) {
        'submission' => ['aanmelding', 'submission'],
        'claim' => ['claim of wijzigingsverzoek', 'claim or change request'],
        'edit' => ['wijziging van', 'change to'],
        'photo' => ['foto voor', 'photo for'],
        'event' => ['activiteit', 'event'],
    };
    $title = happy_mail_line((string) $row['title']);
    $path = $approved && !empty($row['slug']) ? rawurlencode((string) $row['slug']) : null;
    $build = static function (string $hello, string $verdict, ?string $url, string $noteLabel, string $portal) use ($row): string {
        $out = $hello . "\n\n" . $verdict . "\n";
        if ($url !== null) {
            $out .= $url . "\n";
        }
        if (!empty($row['note'])) {
            $out .= "\n" . $noteLabel . ' ' . $row['note'] . "\n";
        }
        return $out . "\n" . $portal . "\n";
    };
    $body = $build(
        'Hallo,',
        'Je ' . $whatNl . ' "' . $title . '" is ' . ($approved ? 'goedgekeurd.' : 'afgewezen.'),
        $path === null ? null : $baseNl . ($kind === 'event' ? '/agenda/' : '/ontdek/') . $path,
        'Opmerking van de redactie:',
        ($approved ? '' : "Niet eens met dit besluit? Mail naar info@happyalmere.nl waarom, dan bekijken we het opnieuw.\n") . 'Alle aanvragen staan in je portaal: ' . $baseNl . '/portal'
    ) . "\n---\n\n" . $build(
        'Hello,',
        'Your ' . $whatEn . ' "' . $title . '" has been ' . ($approved ? 'approved.' : 'declined.'),
        $path === null ? null : $baseEn . ($kind === 'event' ? '/events/' : '/ontdek/') . $path,
        'Note from the editors:',
        ($approved ? '' : "Do you disagree? E-mail info@happyalmere.nl and explain why, and we will look at it again.\n") . 'Your requests are listed in your portal: ' . $baseEn . '/portal'
    ) . "\nHappyAlmere\n";
    happy_mail_later((string) $row['email'], ($approved ? 'Goedgekeurd: ' : 'Afgewezen: ') . $title, $body);
}
