<?php
declare(strict_types=1);

/**
 * Two-step login for administrators (G06 finding S1): a 6-digit code from an authenticator app
 * (TOTP, RFC 6238: SHA-1, 30 seconds) after the password, with single-use recovery codes.
 *
 * Once SQL 16 is applied, every /admin page sends an administrator without it to the set-up page.
 * A signed-in session of an account with two-step login has always passed both steps: the session
 * fingerprint covers the stored secret, so switching it on or off ends all other sessions.
 */
const HAPPY_TOTP_PERIOD = 30;
const HAPPY_BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function happy_two_factor_available(PDO $pdo): bool
{
    return strlen((string) (happy_load_config()['app_secret'] ?? '')) >= 32
        && function_exists('openssl_encrypt')
        && happy_schema_has($pdo, '16_admin_two_factor');
}

function happy_totp_new_secret(): string
{
    $out = '';
    foreach (str_split(random_bytes(32)) as $byte) {
        $out .= HAPPY_BASE32[ord($byte) & 31]; // 32 characters of 5 bits = 160 bits
    }
    return $out;
}

function happy_totp_code(string $secret, int $step): string
{
    $bits = '';
    foreach (str_split($secret) as $char) {
        $bits .= sprintf('%05b', (int) strpos(HAPPY_BASE32, $char));
    }
    $key = '';
    foreach (str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8) as $byte) {
        $key .= chr((int) bindec($byte));
    }
    $hash = hash_hmac('sha1', pack('J', $step), $key, true);
    $number = unpack('N', substr($hash, ord($hash[19]) & 15, 4))[1] & 0x7FFFFFFF;
    return sprintf('%06d', $number % 1000000);
}

/** The time step a code belongs to, or null. One step of clock difference is accepted. */
function happy_totp_matching_step(string $secret, string $code): ?int
{
    $code = preg_replace('/\s+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/', $code)) {
        return null;
    }
    $now = intdiv(time(), HAPPY_TOTP_PERIOD);
    foreach ([$now, $now - 1, $now + 1] as $step) {
        if (hash_equals(happy_totp_code($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

function happy_totp_uri(string $secret, string $email): string
{
    // The label is shortened so the address always fits the QR code.
    $label = substr(preg_replace('/[^A-Za-z0-9@._-]/', '', $email) ?? '', 0, 48);
    return 'otpauth://totp/HappyAlmere:' . $label . '?secret=' . $secret . '&issuer=HappyAlmere';
}

function happy_totp_encryption_key(): string
{
    return hash_hmac('sha256', 'happy-totp-v1', (string) happy_load_config()['app_secret'], true);
}

function happy_totp_encrypt(string $secret, int $userId): string
{
    $iv = random_bytes(12);
    $cipher = openssl_encrypt($secret, 'aes-256-gcm', happy_totp_encryption_key(), OPENSSL_RAW_DATA, $iv, $tag, 'user:' . $userId);
    return 'v1:' . base64_encode($iv . $tag . $cipher);
}

/** Null when it cannot be decrypted, for example after app_secret was changed. */
function happy_totp_decrypt(string $stored, int $userId): ?string
{
    $raw = str_starts_with($stored, 'v1:') ? base64_decode(substr($stored, 3), true) : false;
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', happy_totp_encryption_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'user:' . $userId);
    if ($plain === false) {
        error_log('[happyalmere] two-step secret cannot be decrypted: was app_secret changed?');
        return null;
    }
    return $plain;
}

function happy_recovery_code_hash(string $code): string
{
    return hash('sha256', preg_replace('/[^a-z0-9]/', '', strtolower($code)) ?? '');
}

/** Replaces all recovery codes. The plain codes are returned once and never stored. */
function happy_recovery_codes_renew(PDO $pdo, int $userId): array
{
    $pdo->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$userId]);
    $insert = $pdo->prepare('INSERT INTO user_recovery_codes (user_id, code_hash) VALUES (?, ?)');
    $codes = [];
    for ($i = 0; $i < 8; $i++) {
        $code = implode('-', str_split(bin2hex(random_bytes(8)), 4));
        $insert->execute([$userId, happy_recovery_code_hash($code)]);
        $codes[] = $code;
    }
    return $codes;
}

function happy_recovery_codes_left(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ?');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/** Accepts an app code or a recovery code; each works only once. */
function happy_two_factor_verify(PDO $pdo, int $userId, string $storedSecret, string $code): bool
{
    $secret = happy_totp_decrypt($storedSecret, $userId);
    $step = $secret === null ? null : happy_totp_matching_step($secret, $code);
    if ($step !== null) {
        $stmt = $pdo->prepare('UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)');
        $stmt->execute([$step, $userId, $step]);
        return $stmt->rowCount() === 1;
    }
    $stmt = $pdo->prepare('DELETE FROM user_recovery_codes WHERE user_id = ? AND code_hash = ?');
    $stmt->execute([$userId, happy_recovery_code_hash($code)]);
    if ($stmt->rowCount() === 1) {
        repo_record_audit($pdo, $userId, 'account.recovery_code', 'Ingelogd of bevestigd met een herstelcode.');
        return true;
    }
    return false;
}

/** Stores the secret and returns new recovery codes. */
function happy_two_factor_enable(PDO $pdo, int $userId, string $secret, int $usedStep): array
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE users SET totp_secret = ?, totp_last_step = ? WHERE id = ?')
            ->execute([happy_totp_encrypt($secret, $userId), $usedStep, $userId]);
        $codes = happy_recovery_codes_renew($pdo, $userId);
        repo_record_audit($pdo, $userId, 'account.2fa_enabled', 'Tweestapslogin ingeschakeld.');
        $pdo->commit();
        return $codes;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function happy_two_factor_disable(PDO $pdo, int $userId): void
{
    $pdo->prepare('UPDATE users SET totp_secret = NULL, totp_last_step = NULL WHERE id = ?')->execute([$userId]);
    $pdo->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$userId]);
    repo_record_audit($pdo, $userId, 'account.2fa_disabled', 'Tweestapslogin uitgeschakeld.');
}

/** Counts a wrong password or code; the fifth in a row locks the account for 15 minutes. */
function happy_count_failed_login(PDO $pdo, int $userId): void
{
    // Single-table UPDATE assigns left to right, so locked_until sees the new counter.
    $pdo->prepare(
        'UPDATE users SET failed_attempts = LEAST(failed_attempts + 1, 1000), '
        . 'locked_until = IF(failed_attempts >= 5, UTC_TIMESTAMP() + INTERVAL 15 MINUTE, locked_until) WHERE id = ?'
    )->execute([$userId]);
    // Exactly at the fifth, so one series of guesses gives one message.
    $stmt = $pdo->prepare('SELECT failed_attempts FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    if ((int) $stmt->fetchColumn() === 5) {
        happy_admin_login_notice($pdo, $userId, false);
    }
}

/**
 * Tells an administrator by e-mail about a sign-in, or about an account locked by wrong attempts,
 * and keeps it in the security log. Other accounts get nothing. The message has no IP address,
 * because the site does not store those.
 */
function happy_admin_login_notice(PDO $pdo, int $userId, bool $signedIn): void
{
    $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ? AND role = 'admin'");
    $stmt->execute([$userId]);
    $email = $stmt->fetchColumn();
    if ($email === false) {
        return;
    }
    $when = (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))->format('d-m-Y H:i');
    repo_record_audit($pdo, $userId, $signedIn ? 'account.admin_login' : 'account.admin_locked',
        $signedIn ? 'Beheerder ingelogd.' : 'Beheerdersaccount 15 minuten vergrendeld na vijf mislukte pogingen.');
    happy_mail_later(
        (string) $email,
        $signedIn ? 'Er is ingelogd op je beheerdersaccount' : 'Mislukte inlogpogingen op je beheerdersaccount',
        "Hallo,\n\n"
        . ($signedIn
            ? "Op {$when} is er ingelogd op je beheerdersaccount van HappyAlmere.\n\nWas jij dit? Dan hoef je niets te doen."
            : "Op {$when} is je beheerdersaccount van HappyAlmere 15 minuten vergrendeld, na vijf mislukte pogingen.\n\nWas jij dit? Probeer het dan later opnieuw.")
        . "\n\nWas jij dit niet? Wijzig dan direct je wachtwoord via Mijn account. Alle andere sessies worden daarmee uitgelogd.\n\nHappyAlmere\n"
    );
}

/**
 * Lets one password or code check at a time run for an account, so that simultaneous requests cannot
 * all pass the lockout before the first wrong one is counted. Read locked_until after this call. The
 * database releases the lock when the request ends. False when it is busy: then refuse the attempt.
 */
function happy_login_one_at_a_time(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
    $stmt->execute(['happy-login-' . substr(hash('sha256', (string) happy_load_config()['db_name']), 0, 12) . '-' . $userId]);
    return (int) $stmt->fetchColumn() === 1;
}

function happy_login_locked(?string $lockedUntil): bool
{
    return $lockedUntil !== null && $lockedUntil !== ''
        && new DateTimeImmutable($lockedUntil, new DateTimeZone('UTC')) > new DateTimeImmutable('now');
}

/** Finishes a login after every required step has passed. */
function happy_complete_login(PDO $pdo, array $user): void
{
    $pdo->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?')->execute([$user['id']]);
    if (happy_schema_has($pdo, '14_privacy_retention')) {
        // P4 (G07): basis for a later clean-up of inactive accounts.
        $pdo->prepare('UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$user['id']]);
    }
    happy_sign_in((int) $user['id'], (string) $user['pass_hash'], $user['totp_secret'] ?? null);
    happy_admin_login_notice($pdo, (int) $user['id'], true);
}
