<?php
declare(strict_types=1);

/**
 * Core bootstrap, security headers, hardened sessions, CSRF, rate-limiting, and PDO factory.
 */

function happy_load_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $defaults = [
        'locale' => getenv('HAPPY_LOCALE') ?: 'nl',
        'site_url' => getenv('HAPPY_SITE_URL') ?: 'https://happyalmere.nl',
        'alternate_urls' => [
            'nl' => getenv('HAPPY_URL_NL') ?: 'https://happyalmere.nl',
            'en' => getenv('HAPPY_URL_EN') ?: 'https://happyalmere.com',
        ],
        'hosts' => [
            'happyalmere.nl' => ['locale' => 'nl', 'site_url' => 'https://happyalmere.nl'],
            'happyalmere.com' => ['locale' => 'en', 'site_url' => 'https://happyalmere.com'],
        ],
        'db_host' => getenv('HAPPY_DB_HOST') ?: '127.0.0.1',
        'db_port' => (int) (getenv('HAPPY_DB_PORT') ?: 3306),
        'db_name' => getenv('HAPPY_DB_NAME') ?: 'happyalmere',
        'db_user' => getenv('HAPPY_DB_USER') ?: 'happy_app',
        'db_secret' => getenv('HAPPY_DB_SECRET') ?: '',
        'portal_enabled' => filter_var(getenv('HAPPY_PORTAL_ENABLED') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'allow_indexing' => filter_var(getenv('HAPPY_ALLOW_INDEXING') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'bootstrap_admin_email' => getenv('HAPPY_BOOTSTRAP_ADMIN_EMAIL') ?: '',
        'bootstrap_admin_secret' => getenv('HAPPY_BOOTSTRAP_ADMIN_SECRET') ?: '',
        // F8: dedicated random key for stateless form tokens (at least 32 characters).
        'app_secret' => getenv('HAPPY_APP_SECRET') ?: '',
        // F6: honour X-Forwarded-Proto only behind a reverse proxy you control.
        'trust_forwarded_proto' => filter_var(getenv('HAPPY_TRUST_FORWARDED_PROTO') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        // R4 billing: Mollie API key (test_... or live_...). Empty = manual invoices only.
        'mollie_api_key' => getenv('HAPPY_MOLLIE_API_KEY') ?: '',
        'mollie_api_base' => getenv('HAPPY_MOLLIE_API_BASE') ?: 'https://api.mollie.com/v2',
        // Extra checkout host allowed besides mollie.com (only for the local test double).
        'mollie_checkout_host' => getenv('HAPPY_MOLLIE_CHECKOUT_HOST') ?: '',
        // Address lookup for the map: PDOK, the Dutch government's address register (free, no key).
        'geocoder_url' => getenv('HAPPY_GEOCODER_URL') ?: 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free',
        // Service e-mail over SMTP (password reset, moderation decisions). Empty host = no e-mail.
        'smtp_host' => getenv('HAPPY_SMTP_HOST') ?: '',
        'smtp_port' => (int) (getenv('HAPPY_SMTP_PORT') ?: 465),
        'smtp_security' => getenv('HAPPY_SMTP_SECURITY') ?: 'ssl',
        'smtp_user' => getenv('HAPPY_SMTP_USER') ?: '',
        'smtp_password' => getenv('HAPPY_SMTP_PASSWORD') ?: '',
        'mail_from' => getenv('HAPPY_MAIL_FROM') ?: '',
        'vat_rate_percent' => (int) (getenv('HAPPY_VAT_RATE_PERCENT') ?: 21),
        // S2 (G06): a signed-in session ends after this much inactivity, and in any case this long after sign-in.
        'session_idle_minutes' => (int) (getenv('HAPPY_SESSION_IDLE_MINUTES') ?: 30),
        'session_absolute_hours' => (int) (getenv('HAPPY_SESSION_ABSOLUTE_HOURS') ?: 12),
        // P3 (G07): storage limitation. Audit events and handled correction tips are deleted after
        // this many months; rate-limit rows after one day. Clean-up runs at most once an hour.
        'audit_retention_months' => (int) (getenv('HAPPY_AUDIT_RETENTION_MONTHS') ?: 12),
        'tip_retention_months' => (int) (getenv('HAPPY_TIP_RETENTION_MONTHS') ?: 12),
        // S4 (G06): contact published in /.well-known/security.txt (a mailto: or https: URI).
        'security_contact' => getenv('HAPPY_SECURITY_CONTACT') ?: 'mailto:privacy@happyalmere.nl',
        // P2 (G07): the controller named on the privacy page. Empty lines are left out.
        'controller_name' => getenv('HAPPY_CONTROLLER_NAME') ?: '',
        'controller_address' => getenv('HAPPY_CONTROLLER_ADDRESS') ?: '',
        'controller_kvk' => getenv('HAPPY_CONTROLLER_KVK') ?: '',
        // Invoices for partner packages (app/invoices.php): on when controller_* and company_vat_id are set.
        'company_vat_id' => getenv('HAPPY_COMPANY_VAT_ID') ?: '',
        'company_iban' => getenv('HAPPY_COMPANY_IBAN') ?: '',
        // Public phone number, shown in the terms, on the pages for businesses and on the privacy page when set.
        'company_phone' => getenv('HAPPY_COMPANY_PHONE') ?: '',
        'invoice_vat_note' => getenv('HAPPY_INVOICE_VAT_NOTE') ?: '',
    ];

    $localFile = __DIR__ . '/config.local.php';
    if (is_file($localFile)) {
        /** @var mixed $loaded */
        $loaded = require $localFile;
        if (is_array($loaded)) {
            $defaults = array_merge($defaults, $loaded);
        }
    }

    // Host-aware multi-domain resolution (one codebase serves both happyalmere.nl [NL] and happyalmere.com [EN])
    $rawHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $hostOnly = explode(':', $rawHost)[0];
    if (str_starts_with($hostOnly, 'www.')) {
        $hostOnly = substr($hostOnly, 4);
    }
    if (!empty($defaults['hosts'][$hostOnly]) && is_array($defaults['hosts'][$hostOnly])) {
        $hostCfg = $defaults['hosts'][$hostOnly];
        if (!empty($hostCfg['locale'])) {
            $defaults['locale'] = (string) $hostCfg['locale'];
        }
        if (!empty($hostCfg['site_url'])) {
            $defaults['site_url'] = (string) $hostCfg['site_url'];
        }
    }

    $defaults['site_url'] = rtrim((string) $defaults['site_url'], '/');
    $config = $defaults;
    return $config;
}

function happy_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    // F6: any client can send X-Forwarded-Proto, so it only counts when the operator has
    // declared that a trusted reverse proxy sets it (config 'trust_forwarded_proto').
    if (!empty(happy_load_config()['trust_forwarded_proto'])
        && !empty($_SERVER['HTTP_X_FORWARDED_PROTO'])
        && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return ((int) ($_SERVER['SERVER_PORT'] ?? 80)) === 443;
}

function happy_send_security_headers(bool $allowIndexing = false, bool $isPrivateOrError = false): void
{
    header_remove('X-Powered-By');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' data:; font-src 'self'; manifest-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()');

    $robotsValue = ($allowIndexing && !$isPrivateOrError) ? 'index, follow' : 'noindex, nofollow';
    header('X-Robots-Tag: ' . $robotsValue);

    if (happy_is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function happy_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = happy_load_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $cfg['db_host'],
        (int) $cfg['db_port'],
        $cfg['db_name']
    );

    $pdo = new PDO($dsn, (string) $cfg['db_user'], (string) $cfg['db_secret'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function happy_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = happy_is_https();
    $cookieName = $isHttps ? '__Host-HappyAlmereSession' : 'HappyAlmereSession';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name($cookieName);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function happy_has_session_cookie(): bool
{
    $isHttps = happy_is_https();
    $cookieName = $isHttps ? '__Host-HappyAlmereSession' : 'HappyAlmereSession';
    return isset($_COOKIE[$cookieName]) && is_string($_COOKIE[$cookieName]) && $_COOKIE[$cookieName] !== '';
}

function happy_current_user(): ?array
{
    $cfg = happy_load_config();
    if (!$cfg['portal_enabled']) {
        return null;
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (!happy_has_session_cookie()) {
            return null;
        }
        happy_start_session();
    }
    if (empty($_SESSION['uid']) || !is_int($_SESSION['uid'])) {
        return null;
    }

    // S2 (G06): idle and absolute time-outs, enforced by the application itself because PHP's
    // session garbage collection on shared hosting gives no guarantee when an old session goes.
    if (!happy_session_within_time_limits($cfg, time())) {
        happy_end_session();
        return null;
    }

    // Revalidate the session against the users table on every request (F1).
    // The session only proves *who* signed in; the current role and the
    // existence of the account always come from the database, so a demotion,
    // a deletion or a password change takes effect on the very next request.
    static $cache = null;
    if ($cache !== null && $cache['id'] === $_SESSION['uid']) {
        return $cache;
    }
    try {
        $totpColumn = happy_schema_has(happy_pdo(), '16_admin_two_factor') ? 'totp_secret' : 'NULL AS totp_secret';
        $confirmColumn = happy_schema_has(happy_pdo(), '21_email_confirmation') ? 'email_unconfirmed' : '0 AS email_unconfirmed';
        $stmt = happy_pdo()->prepare('SELECT id, email, role, pass_hash, ' . $totpColumn . ', ' . $confirmColumn . ' FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$_SESSION['uid']]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        // Fail closed: without the database we cannot confirm the account, so
        // treat the request as anonymous (the session itself is kept).
        error_log('[happyalmere] session revalidation unavailable: ' . get_class($e) . ': ' . $e->getMessage());
        return null;
    }
    $fingerprint = $row ? happy_session_fingerprint((string) $row['pass_hash'], $row['totp_secret']) : '';
    if (!$row || !is_string($_SESSION['auth_fp'] ?? null) || !hash_equals($fingerprint, $_SESSION['auth_fp'])) {
        happy_end_session();
        return null;
    }

    $cache = [
        'id' => (int) $row['id'],
        'email' => (string) $row['email'],
        'role' => (string) $row['role'],
        'totp_secret' => $row['totp_secret'],
        'email_unconfirmed' => (int) $row['email_unconfirmed'],
    ];
    return $cache;
}

/**
 * True while the signed-in session is inside its idle and absolute limits; also records activity.
 * A session without timestamps (created before this check existed) counts as expired.
 */
function happy_session_within_time_limits(array $cfg, int $now): bool
{
    $authAt = $_SESSION['auth_at'] ?? null;
    $seenAt = $_SESSION['seen_at'] ?? null;
    if (!is_int($authAt) || !is_int($seenAt)) {
        return false;
    }
    $idle = max(1, (int) ($cfg['session_idle_minutes'] ?? 30)) * 60;
    $absolute = max(1, (int) ($cfg['session_absolute_hours'] ?? 12)) * 3600;
    if ($now - $seenAt > $idle || $now - $authAt > $absolute) {
        return false;
    }
    $_SESSION['seen_at'] = $now;
    return true;
}

/**
 * Binds a session to the password hash (and two-step secret, if any) it was created with. When
 * either changes, every other session's fingerprint stops matching and is signed out.
 */
function happy_session_fingerprint(string $passHash, ?string $totpSecret = null): string
{
    return hash('sha256', 'happy-session-v1|' . $passHash . ($totpSecret === null ? '' : '|' . $totpSecret));
}

/** Stores the authenticated identity in a freshly regenerated session. */
function happy_sign_in(int $userId, string $passHash, ?string $totpSecret = null): void
{
    happy_start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
    unset($_SESSION['login_step2'], $_SESSION['totp_setup']);
    $_SESSION['auth_fp'] = happy_session_fingerprint($passHash, $totpSecret);
    $_SESSION['auth_at'] = time();
    $_SESSION['seen_at'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/** Clears the session data and expires the session cookie. */
function happy_end_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function happy_csrf_token(): string
{
    happy_start_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function happy_verify_csrf(): bool
{
    happy_start_session();
    $expected = $_SESSION['csrf_token'] ?? '';
    $provided = $_POST['_csrf'] ?? '';
    return is_string($expected) && $expected !== '' && is_string($provided) && hash_equals($expected, $provided);
}

/**
 * F8: the HMAC key for public tip tokens comes from a dedicated 'app_secret', never from the
 * database password. Without a usable secret the tip form is switched off (fail closed).
 */
function happy_tip_key(): ?string
{
    $secret = (string) (happy_load_config()['app_secret'] ?? '');
    if (strlen($secret) < 32) {
        static $warned = false;
        if (!$warned) {
            $warned = true;
            error_log('[happyalmere] app_secret missing or shorter than 32 characters: anonymous tip form disabled');
        }
        return null;
    }
    return $secret . '|happy-public-tip-v2';
}

function happy_public_tip_token(string $slug): string
{
    $key = happy_tip_key();
    if ($key === null) {
        return '';
    }
    $bucket = (int) floor(time() / 1800);
    return $bucket . '.' . hash_hmac('sha256', $slug . '|' . $bucket, $key);
}

function happy_verify_public_tip_token(string $slug, string $provided): bool
{
    $parts = explode('.', $provided, 2);
    if (count($parts) !== 2 || !ctype_digit($parts[0])) {
        return false;
    }
    $bucket = (int) $parts[0];
    $nowBucket = (int) floor(time() / 1800);
    if ($bucket < $nowBucket - 1 || $bucket > $nowBucket) {
        return false;
    }
    $key = happy_tip_key();
    if ($key === null) {
        return false;
    }
    $expected = hash_hmac('sha256', $slug . '|' . $bucket, $key);
    return hash_equals($expected, $parts[1]);
}

function happy_flash_set(string $key, string $message): void
{
    happy_start_session();
    $_SESSION['flash'][$key] = $message;
}

function happy_flash_get(string $key): ?string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (!happy_has_session_cookie()) {
            return null;
        }
        happy_start_session();
    }
    if (!isset($_SESSION['flash'][$key])) {
        return null;
    }
    $val = (string) $_SESSION['flash'][$key];
    unset($_SESSION['flash'][$key]);
    return $val;
}

function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function happy_is_safe_local_path(?string $path): bool
{
    if ($path === null || $path === '') {
        return false;
    }
    if ($path[0] !== '/') {
        return false;
    }
    if (str_starts_with($path, '//') || str_starts_with($path, '/\\')) {
        return false;
    }
    // No control characters at all: browsers drop a tab, which turns "/<tab>/host" into "//host".
    if (preg_match('/[\x00-\x1F\x7F]/', $path)) {
        return false;
    }
    return true;
}

function happy_redirect(string $path, int $code = 302): never
{
    $target = happy_is_safe_local_path($path) ? $path : '/';
    header('Location: ' . $target, true, $code);
    exit;
}

function happy_hash_passphrase(string $plain): string
{
    if (defined('PASSWORD_ARGON2ID')) {
        return password_hash($plain, PASSWORD_ARGON2ID);
    }
    return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
}

function happy_validate_passphrase(string $plain): ?string
{
    $len = strlen($plain);
    if ($len < 12 || $len > 128) {
        return 'Gebruik een wachtwoord van minimaal 12 en maximaal 128 tekens.';
    }
    if (!preg_match('/[A-Z]/', $plain) || !preg_match('/[a-z]/', $plain) || !preg_match('/[0-9]/', $plain)) {
        return 'Gebruik minimaal 1 hoofdletter, 1 kleine letter en 1 cijfer.';
    }
    if (happy_passphrase_is_guessable($plain)) {
        return 'Dit wachtwoord is te makkelijk te raden. Gebruik bijvoorbeeld drie of vier losse woorden met een cijfer.';
    }
    return null;
}

/**
 * True for a common word or keyboard row dressed up with digits and symbols, such as "Welkom123456!".
 * These pass the length and character rules but are the first ones an attacker tries. A common word
 * inside a longer phrase is fine.
 */
function happy_passphrase_is_guessable(string $plain): bool
{
    $common = [
        'admin', 'administrator', 'almere', 'amsterdam', 'azerty', 'beheer', 'beheerder', 'dragon', 'flevoland',
        'geheim', 'happy', 'happyalmere', 'iloveyou', 'letmein', 'login', 'nederland', 'password', 'qwerty',
        'qwertyuiop', 'secret', 'test', 'user', 'wachtwoord', 'welcome', 'welkom', 'winter', 'zomer', 'lente',
        'herfst', 'summer', 'spring', 'autumn',
    ];
    // Digits and symbols around the word go first, then "p@ssw0rd" is read as "password".
    $core = (string) preg_replace('/^[^a-z]+|[^a-z]+$/', '', strtolower($plain));
    $plainLetters = (string) preg_replace('/[^a-z]+/', '', $core);
    $readLetters = (string) preg_replace('/[^a-z]+/', '', strtr($core, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '@' => 'a', '$' => 's']));
    foreach ([$plainLetters, $readLetters] as $letters) {
        // The same word twice ("Welkom1Welkom1") counts as that word.
        if (in_array((string) preg_replace('/^(.+?)\1+$/', '$1', $letters), $common, true)) {
            return true;
        }
    }
    // Hardly any letters and a counting row or one repeated character: "Aa1234567890".
    return strlen($plainLetters) < 4 && preg_match('/1234|(.)\1{3}/', $plain) === 1;
}

/**
 * S3 (G06) / P3 (G07): the rate-limit key is a keyed hash (HMAC with app_secret) of scope + IP
 * address. A plain SHA-256 of an IPv4 address can be reversed by trying all 4 billion addresses;
 * without the secret that is not possible. Without a usable app_secret it falls back to the
 * unkeyed hash, so rate limiting itself never switches off.
 */
function happy_rate_limit_bucket(string $scope, string $ip): string
{
    $secret = (string) (happy_load_config()['app_secret'] ?? '');
    if (strlen($secret) >= 32) {
        return hash_hmac('sha256', $scope . '|' . $ip, $secret . '|happy-rate-limit-v1');
    }
    return hash('sha256', $scope . '|' . $ip);
}

function happy_rate_limit_allow(PDO $pdo, string $scope, int $maxHits, int $windowSeconds): bool
{
    happy_housekeeping($pdo);
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $bucket = happy_rate_limit_bucket($scope, $ip);
    $now = time();

    // Count first and decide afterwards, in one statement: requests at the same moment cannot all read
    // the old number. Assignments run left to right, so hit_count still sees the old window_start.
    $oldest = $now - $windowSeconds;
    $pdo->prepare(
        'INSERT INTO portal_rate_limits (bucket_key, window_start, hit_count) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE '
        . 'hit_count = IF(window_start <= ?, 1, LEAST(hit_count + 1, ?)), window_start = IF(window_start <= ?, ?, window_start)'
    )->execute([$bucket, $now, $oldest, $maxHits + 1, $oldest, $now]);
    $stmt = $pdo->prepare('SELECT hit_count FROM portal_rate_limits WHERE bucket_key = ?');
    $stmt->execute([$bucket]);
    return (int) $stmt->fetchColumn() <= $maxHits;
}

/**
 * P3 (G07) storage limitation without a cron job: piggy-backs on the first rate-limited request
 * after an hour has passed. The time of the last run is kept in a marker row in portal_rate_limits.
 * Deletes rate-limit rows older than one day, audit events older than audit_retention_months and
 * handled correction tips older than tip_retention_months, and runs app/retention.php for accounts
 * and declined requests. A failure is logged, never shown.
 */
function happy_housekeeping(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $marker = '~housekeeping';
    $now = time();
    try {
        $stmt = $pdo->prepare('SELECT window_start FROM portal_rate_limits WHERE bucket_key = ?');
        $stmt->execute([$marker]);
        $last = $stmt->fetchColumn();
        if ($last !== false && ($now - (int) $last) < 3600) {
            return;
        }
        $pdo->prepare(
            'INSERT INTO portal_rate_limits (bucket_key, window_start, hit_count) VALUES (?, ?, 1) '
            . 'ON DUPLICATE KEY UPDATE window_start = VALUES(window_start)'
        )->execute([$marker, $now]);

        $cfg = happy_load_config();
        $auditMonths = max(1, (int) ($cfg['audit_retention_months'] ?? 12));
        $tipMonths = max(1, (int) ($cfg['tip_retention_months'] ?? 12));
        $pdo->prepare('DELETE FROM portal_rate_limits WHERE bucket_key <> ? AND window_start < ?')
            ->execute([$marker, $now - 86400]);
        $pdo->prepare('DELETE FROM portal_audit_events WHERE created_at < (NOW() - INTERVAL ? MONTH)')
            ->execute([$auditMonths]);
        $pdo->prepare("DELETE FROM listing_correction_tips WHERE status <> 'pending' AND reviewed_at IS NOT NULL AND reviewed_at < (NOW() - INTERVAL ? MONTH)")
            ->execute([$tipMonths]);
        if (happy_schema_has($pdo, '15_password_reset')) {
            // One day after expiry; the hourly request limit only looks back one hour.
            $pdo->exec('DELETE FROM password_reset_tokens WHERE expires_at < (UTC_TIMESTAMP() - INTERVAL 1 DAY)');
        }
        happy_retention_run($pdo);
    } catch (Throwable $e) {
        error_log('[happyalmere] housekeeping skipped: ' . get_class($e) . ': ' . $e->getMessage());
    }
}

function happy_ensure_bootstrap_admin(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $cfg = happy_load_config();
    $email = strtolower(trim((string) ($cfg['bootstrap_admin_email'] ?? '')));
    $secret = (string) ($cfg['bootstrap_admin_secret'] ?? '');
    if ($email === '' || $secret === '') {
        return;
    }

    // F7: only ever *create* the bootstrap admin. An existing account is left alone, so an
    // admin who was demoted or deleted on purpose is not silently restored on the next request.
    // Leave HAPPY_BOOTSTRAP_ADMIN_EMAIL unset in production once the first admin exists.
    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        return;
    }

    $hash = happy_hash_passphrase($secret);
    $pdo->prepare("INSERT INTO users (email, pass_hash, role) VALUES (?, ?, 'admin')")->execute([$email, $hash]);
}
