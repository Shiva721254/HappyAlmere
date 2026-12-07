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
        'vat_rate_percent' => (int) (getenv('HAPPY_VAT_RATE_PERCENT') ?: 21),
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

    // Revalidate the session against the users table on every request (F1).
    // The session only proves *who* signed in; the current role and the
    // existence of the account always come from the database, so a demotion,
    // a deletion or a password change takes effect on the very next request.
    static $cache = null;
    if ($cache !== null && $cache['id'] === $_SESSION['uid']) {
        return $cache;
    }
    try {
        $stmt = happy_pdo()->prepare('SELECT id, email, role, pass_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$_SESSION['uid']]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        // Fail closed: without the database we cannot confirm the account, so
        // treat the request as anonymous (the session itself is kept).
        error_log('[happyalmere] session revalidation unavailable: ' . get_class($e) . ': ' . $e->getMessage());
        return null;
    }
    $fingerprint = $row ? happy_session_fingerprint((string) $row['pass_hash']) : '';
    if (!$row || !is_string($_SESSION['auth_fp'] ?? null) || !hash_equals($fingerprint, $_SESSION['auth_fp'])) {
        happy_end_session();
        return null;
    }

    $cache = [
        'id' => (int) $row['id'],
        'email' => (string) $row['email'],
        'role' => (string) $row['role'],
    ];
    return $cache;
}

/**
 * Binds a session to the password hash it was created with. When the password
 * changes, every other session's fingerprint stops matching and is signed out.
 */
function happy_session_fingerprint(string $passHash): string
{
    return hash('sha256', 'happy-session-v1|' . $passHash);
}

/** Stores the authenticated identity in a freshly regenerated session. */
function happy_sign_in(int $userId, string $passHash): void
{
    happy_start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
    $_SESSION['auth_fp'] = happy_session_fingerprint($passHash);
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
    if (preg_match('/[\r\n\0]/', $path)) {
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
    return null;
}

function happy_rate_limit_allow(PDO $pdo, string $scope, int $maxHits, int $windowSeconds): bool
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $bucket = hash('sha256', $scope . '|' . $ip);
    $now = time();

    $stmt = $pdo->prepare('SELECT window_start, hit_count FROM portal_rate_limits WHERE bucket_key = ?');
    $stmt->execute([$bucket]);
    $row = $stmt->fetch();

    if (!$row || ($now - (int) $row['window_start']) >= $windowSeconds) {
        $upsert = $pdo->prepare(
            'INSERT INTO portal_rate_limits (bucket_key, window_start, hit_count) VALUES (?, ?, 1) '
            . 'ON DUPLICATE KEY UPDATE window_start = VALUES(window_start), hit_count = 1'
        );
        $upsert->execute([$bucket, $now]);
        return true;
    }

    if ((int) $row['hit_count'] >= $maxHits) {
        return false;
    }

    $upd = $pdo->prepare('UPDATE portal_rate_limits SET hit_count = hit_count + 1 WHERE bucket_key = ?');
    $upd->execute([$bucket]);
    return true;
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
