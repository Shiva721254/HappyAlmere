<?php
declare(strict_types=1);

// Visitors never see PHP messages (they contain folder names), whatever the server's own setting is.
ini_set('display_errors', '0');

/**
 * HappyAlmere STRATO Shared Hosting Front Controller (R1 + R2 + R3).
 */

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/i18n.php';
require_once __DIR__ . '/app/cities.php';
require_once __DIR__ . '/app/districts.php';
require_once __DIR__ . '/app/guides.php';
require_once __DIR__ . '/app/presentation.php';
require_once __DIR__ . '/app/repository.php';
require_once __DIR__ . '/app/schema.php';
require_once __DIR__ . '/app/mollie.php';
require_once __DIR__ . '/app/mail.php';
require_once __DIR__ . '/app/qr.php';
require_once __DIR__ . '/app/twofactor.php';
require_once __DIR__ . '/app/data_export.php';
require_once __DIR__ . '/app/listing_edits.php';
require_once __DIR__ . '/app/invoices.php';
require_once __DIR__ . '/app/terms.php';
require_once __DIR__ . '/app/responsibility.php';
require_once __DIR__ . '/app/events.php';
require_once __DIR__ . '/app/map.php';
require_once __DIR__ . '/app/photos.php';
require_once __DIR__ . '/app/retention.php';
require_once __DIR__ . '/app/views.php';

$cfg = happy_load_config();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$rawPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$path = '/' . trim($rawPath, '/');
if ($path === '//') {
    $path = '/';
}

$isPrivateRoute = str_starts_with($path, '/account')
    || str_starts_with($path, '/portal')
    || str_starts_with($path, '/admin')
    || str_starts_with($path, '/go/')
    || str_starts_with($path, '/webhooks/')
    || str_starts_with($path, '/api/')
    || $path === '/healthz';

happy_send_security_headers((bool) $cfg['allow_indexing'], $isPrivateRoute);

if ($isPrivateRoute) {
    header('Cache-Control: no-store, no-cache, must-revalidate');
}

function send_404(): never
{
    http_response_code(404);
    happy_send_security_headers(false, true);
    render_layout('Pagina niet gevonden', view_not_found(), ['noindex' => true]);
    exit;
}

function send_403(): never
{
    http_response_code(403);
    happy_send_security_headers(false, true);
    render_layout('Geen toegang', view_access_denied(), ['noindex' => true]);
    exit;
}

function require_portal_enabled(array $cfg): void
{
    if (empty($cfg['portal_enabled'])) {
        send_404();
    }
}

function require_auth(string $returnPath): array
{
    $user = happy_current_user();
    if ($user === null) {
        $target = '/account/login?returnUrl=' . rawurlencode($returnPath);
        happy_redirect($target);
    }
    return $user;
}

/** For pages that send something to the editors. Everything else works without a confirmed address. */
function require_confirmed_email(PDO $pdo, array $user): void
{
    if (happy_must_confirm_email($pdo, $user)) {
        happy_flash_set('error', t('confirm_needed'));
        happy_redirect('/account/email-bevestigen');
    }
}

/** Asks a signed-in user for the password again, with the same limits as the login page. */
function require_account_password(PDO $pdo, int $userId, string $password, string $wrongMessage): void
{
    $free = happy_login_one_at_a_time($pdo, $userId);
    $stmt = $pdo->prepare('SELECT pass_hash, locked_until FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$free || !happy_rate_limit_allow($pdo, 'auth_login', 15, 300) || happy_login_locked($row['locked_until'])) {
        happy_flash_set('error', t('account_export_wait'));
        happy_redirect('/account');
    }
    if (!password_verify($password, (string) $row['pass_hash'])) {
        happy_count_failed_login($pdo, $userId);
        happy_flash_set('error', $wrongMessage);
        happy_redirect('/account');
    }
}

function require_csrf_or_400(): void
{
    if (!happy_verify_csrf()) {
        http_response_code(400);
        happy_send_security_headers(false, true);
        render_layout('Ongeldig verzoek', '<section class="wrap section"><div class="not-found-card"><h1>Ongeldige beveiligingstoken</h1><p class="muted">Ververs de pagina en probeer het opnieuw.</p><div class="page-actions"><a class="button" href="/">Terug naar HappyAlmere</a></div></div></section>', ['noindex' => true]);
        exit;
    }
}

try {
    // 1. Health endpoint
    if ($path === '/healthz' && ($method === 'GET' || $method === 'HEAD')) {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $pdo = happy_pdo();
            $pdo->query('SELECT 1')->fetchColumn();
            echo json_encode(['status' => 'ok', 'city' => happy_city_slug(), 'locale' => happy_locale(), 'engine' => 'php-mysql'], JSON_UNESCAPED_SLASHES);
        } catch (Throwable) {
            http_response_code(503);
            echo json_encode(['status' => 'degraded'], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    // 1b. Installable PWA Web App Manifest (/manifest.webmanifest — zero JS, host/locale aware)
    if ($path === '/manifest.webmanifest' && ($method === 'GET' || $method === 'HEAD')) {
        $city = happy_city_profile();
        $isEn = happy_is_en();
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo json_encode([
            'name' => $isEn ? $city['pwa_name_en'] : $city['pwa_name_nl'],
            'short_name' => $city['brand'],
            'description' => $isEn ? $city['pwa_desc_en'] : $city['pwa_desc_nl'],
            'lang' => happy_locale(),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'theme_color' => $city['theme_color'],
            'background_color' => $city['bg_color'],
            'icons' => [
                [
                    'src' => '/favicon.svg',
                    'sizes' => 'any',
                    'type' => 'image/svg+xml',
                    'purpose' => 'any',
                ],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. robots.txt
    if ($path === '/robots.txt' && ($method === 'GET' || $method === 'HEAD')) {
        header('Content-Type: text/plain; charset=utf-8');
        if (!empty($cfg['allow_indexing'])) {
            echo "User-agent: *\nAllow: /\nDisallow: /account\nDisallow: /portal\nDisallow: /admin\nDisallow: /go\nDisallow: /webhooks\nDisallow: /api\nDisallow: /healthz\nSitemap: {$cfg['site_url']}/sitemap.xml\n";
        } else {
            echo "User-agent: *\nDisallow: /\n";
        }
        exit;
    }

    // 2b. S4 (G06): RFC 9116 security.txt, so a researcher who finds a vulnerability knows whom to tell.
    // Expires is always 180 days ahead: the file is generated, so it cannot go stale by itself.
    if (($path === '/.well-known/security.txt' || $path === '/security.txt') && ($method === 'GET' || $method === 'HEAD')) {
        $contact = trim((string) ($cfg['security_contact'] ?? ''));
        if ($contact === '' || !preg_match('#^(mailto:[^\s@]+@[^\s@]+|https://\S+)$#', $contact)) {
            send_404();
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + 180 * 86400);
        echo "Contact: {$contact}\n"
            . "Expires: {$expires}\n"
            . "Preferred-Languages: nl, en\n"
            . "Canonical: {$cfg['site_url']}/.well-known/security.txt\n";
        exit;
    }

    // 3. sitemap.xml (with xhtml:link bilingual hreflang alternates)
    if ($path === '/sitemap.xml' && ($method === 'GET' || $method === 'HEAD')) {
        $pdo = happy_pdo();
        $slugs = repo_all_published_slugs($pdo);
        $base = $cfg['site_url'];
        $loc = happy_locale();
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        $emitUrl = static function (string $routeKey, ?string $slug = null) use ($base, $loc): void {
            $selfUrl = $base . happy_route_path($routeKey, $loc, $slug);
            $alts = happy_alternate_links($routeKey, $slug);
            echo '  <url><loc>' . e($selfUrl) . '</loc>';
            foreach ($alts as $lang => $href) {
                echo '<xhtml:link rel="alternate" hreflang="' . e($lang) . '" href="' . e($href) . '"/>';
            }
            if (!empty($alts['nl'])) {
                echo '<xhtml:link rel="alternate" hreflang="x-default" href="' . e($alts['nl']) . '"/>';
            }
            echo "</url>\n";
        };
        foreach (['home', 'map', 'guides', 'events', 'about', 'business', 'privacy', 'responsibility', 'terms'] as $staticKey) {
            $emitUrl($staticKey);
        }
        foreach (happy_guide_catalog() as $guide) {
            $emitUrl('guide', $guide['tag']);
        }
        foreach (happy_district_catalog() as $dist) {
            $emitUrl('district', $dist['slug']);
        }
        foreach ($slugs as $slug) {
            $emitUrl('detail', $slug);
        }
        foreach (repo_all_active_event_slugs($pdo) as $evSlug) {
            $emitUrl('event_detail', $evSlug);
        }
        echo '</urlset>' . "\n";
        exit;
    }

    $pdo = happy_pdo();
    happy_ensure_bootstrap_admin($pdo);

    // 3b. R5 Read-Only Public JSON API v1 (/api/v1/* — zero PII, zero cookies, rate-limited)
    if (str_starts_with($path, '/api/v1/')) {
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
        header('X-Robots-Tag: noindex, nofollow');

        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
        if ($method !== 'GET' && $method !== 'HEAD') {
            http_response_code(405);
            echo json_encode(['error' => 'method_not_allowed', 'allowed' => ['GET', 'HEAD']]);
            exit;
        }
        if (!happy_rate_limit_allow($pdo, 'public_api', 60, 60)) {
            http_response_code(429);
            echo json_encode(['error' => 'rate_limit_exceeded']);
            exit;
        }

        header('Cache-Control: public, max-age=300');
        $baseUrl = rtrim((string) $cfg['site_url'], '/');
        $loc = happy_locale();
        $isEn = $loc === 'en';
        $city = happy_city_profile();

        $serializeSpot = static function (array $item) use ($baseUrl, $isEn): array {
            $locItem = happy_localized_entry($item);
            $src = happy_extract_source($locItem['description'] ?? '');
            $hours = $isEn
                ? trim((string) (($item['opening_hours_note_en'] ?? '') ?: ($item['opening_hours_note'] ?? '')))
                : trim((string) ($item['opening_hours_note'] ?? ''));
            $partnerTier = happy_active_partner_tier($item);
            return [
                'slug' => (string) $item['slug'],
                'title' => (string) $locItem['title'],
                'description' => $src['clean'],
                'category' => (string) $item['category'],
                'district' => (string) $item['district'],
                'url' => $baseUrl . '/ontdek/' . rawurlencode((string) $item['slug']),
                'official_domain' => $src['domain'],
                'address' => [
                    'street' => trim((string) ($item['street_address'] ?? '')) ?: null,
                    'postal_code' => trim((string) ($item['postal_code'] ?? '')) ?: null,
                    'city' => 'Almere',
                    'country' => 'NL',
                ],
                'opening_hours' => $hours !== '' ? $hours : null,
                'directions_url' => happy_osm_directions_url($item),
                'badges' => [
                    'free_entry' => !empty($item['is_free_entry']),
                    'family_friendly' => !empty($item['is_family_friendly']),
                    'wheelchair_accessible' => !empty($item['is_wheelchair_accessible']),
                ],
                'verified_owner' => !empty($item['owner_verified_at']),
                'local_partner' => $partnerTier !== 'free',
                'partner_tier' => $partnerTier,
            ];
        };

        if ($path === '/api/v1/meta') {
            $spotsCount = count(repo_all_published_slugs($pdo));
            $eventsCount = count(repo_all_active_event_slugs($pdo));
            echo json_encode([
                'api_version' => '1.0',
                'brand' => $city['brand'],
                'city' => [
                    'slug' => $city['slug'],
                    'name' => $city['name'],
                    'region' => $city['region'],
                    'country' => $city['country'],
                ],
                'locale' => $loc,
                'site_url' => $baseUrl,
                'counts' => [
                    'spots' => $spotsCount,
                    'events' => $eventsCount,
                    'districts' => count(happy_district_catalog()),
                    'guides' => count(happy_guide_catalog()),
                ],
                'endpoints' => [
                    'spots' => $baseUrl . '/api/v1/spots',
                    'events' => $baseUrl . '/api/v1/events',
                    'districts' => $baseUrl . '/api/v1/districts',
                    'guides' => $baseUrl . '/api/v1/guides',
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($path === '/api/v1/spots') {
            $validCats = array_keys(happy_valid_categories());
            $rawCat = isset($_GET['category']) ? strtolower(trim((string) $_GET['category'])) : null;
            $category = ($rawCat !== null && in_array($rawCat, $validCats, true)) ? $rawCat : null;
            $rawDistrict = isset($_GET['district']) ? trim((string) $_GET['district']) : null;
            $district = ($rawDistrict !== null && $rawDistrict !== '' && mb_strlen($rawDistrict, 'UTF-8') <= 80) ? $rawDistrict : null;
            $rawQ = isset($_GET['q']) ? trim((string) $_GET['q']) : null;
            $query = ($rawQ !== null && $rawQ !== '') ? mb_substr($rawQ, 0, 100, 'UTF-8') : null;
            $rawTag = isset($_GET['tag']) ? strtolower(trim((string) $_GET['tag'])) : null;
            $flags = [
                'free' => !empty($_GET['free']),
                'family' => !empty($_GET['family']),
                'accessible' => !empty($_GET['accessible']),
            ];
            if ($rawTag !== null && array_key_exists($rawTag, happy_guide_catalog())) {
                $rows = repo_list_entries_by_tag($pdo, $rawTag, $district);
            } else {
                $rows = repo_search_entries($pdo, $category, $district, $query, $flags);
            }
            $limit = isset($_GET['limit']) ? max(1, min(200, (int) $_GET['limit'])) : 200;
            $rows = array_slice($rows, 0, $limit);
            echo json_encode([
                'city' => $city['slug'],
                'locale' => $loc,
                'count' => count($rows),
                'items' => array_map($serializeSpot, $rows),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (preg_match('#^/api/v1/spots/([a-z0-9-]+)$#i', $path, $m)) {
            $item = repo_find_entry_by_slug($pdo, strtolower($m[1]));
            if ($item === null) {
                http_response_code(404);
                echo json_encode(['error' => 'not_found']);
                exit;
            }
            echo json_encode([
                'city' => $city['slug'],
                'locale' => $loc,
                'item' => $serializeSpot($item),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($path === '/api/v1/events') {
            $validCats = array_keys(happy_valid_categories());
            $rawCat = isset($_GET['category']) ? strtolower(trim((string) $_GET['category'])) : null;
            $category = ($rawCat !== null && in_array($rawCat, $validCats, true)) ? $rawCat : null;
            $rawDistrict = isset($_GET['district']) ? trim((string) $_GET['district']) : null;
            $district = ($rawDistrict !== null && $rawDistrict !== '' && mb_strlen($rawDistrict, 'UTF-8') <= 80) ? $rawDistrict : null;
            $events = repo_list_active_events($pdo, $category, $district);
            $items = array_map(static function (array $ev) use ($baseUrl): array {
                $locEv = happy_localized_entry($ev);
                return [
                    'slug' => (string) $ev['slug'],
                    'title' => (string) $locEv['title'],
                    'description' => (string) $locEv['description'],
                    'category' => (string) $ev['category'],
                    'district' => (string) $ev['district'],
                    'venue_name' => (string) $ev['venue_name'],
                    'starts_at' => (string) $ev['starts_at'],
                    'is_recurring_weekly' => !empty($ev['is_recurring_weekly']),
                    'schedule' => happy_format_event_schedule($ev),
                    'official_domain' => !empty($ev['official_domain']) ? (string) $ev['official_domain'] : null,
                    'url' => $baseUrl . happy_route_path('event_detail', null, (string) $ev['slug']),
                ];
            }, $events);
            echo json_encode([
                'city' => $city['slug'],
                'locale' => $loc,
                'count' => count($items),
                'items' => $items,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($path === '/api/v1/districts') {
            $counts = repo_district_counts($pdo);
            $items = [];
            foreach (happy_district_catalog() as $d) {
                $items[] = [
                    'slug' => $d['slug'],
                    'name' => $d['name'],
                    'summary' => $isEn ? $d['meta_en'] : $d['meta_nl'],
                    'spots_count' => (int) ($counts[$d['name']] ?? 0),
                    'url' => $baseUrl . happy_route_path('district', null, $d['slug']),
                ];
            }
            echo json_encode([
                'city' => $city['slug'],
                'locale' => $loc,
                'count' => count($items),
                'items' => $items,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($path === '/api/v1/guides') {
            $counts = repo_tag_counts($pdo);
            $items = [];
            foreach (happy_guide_catalog() as $g) {
                $items[] = [
                    'tag' => $g['tag'],
                    'name' => $isEn ? $g['name_en'] : $g['name_nl'],
                    'summary' => $isEn ? $g['meta_en'] : $g['meta_nl'],
                    'spots_count' => (int) ($counts[$g['tag']] ?? 0),
                    'url' => $baseUrl . happy_route_path('guide', null, $g['tag']),
                ];
            }
            echo json_encode([
                'city' => $city['slug'],
                'locale' => $loc,
                'count' => count($items),
                'items' => $items,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(404);
        echo json_encode(['error' => 'not_found']);
        exit;
    }

    // 4. Home discovery guide
    if ($path === '/' && ($method === 'GET' || $method === 'HEAD')) {
        $validCats = array_keys(happy_valid_categories());
        $rawCat = isset($_GET['category']) ? strtolower(trim((string) $_GET['category'])) : null;
        $category = ($rawCat !== null && in_array($rawCat, $validCats, true)) ? $rawCat : null;

        $rawDistrict = isset($_GET['district']) ? trim((string) $_GET['district']) : null;
        $district = ($rawDistrict !== null && $rawDistrict !== '' && mb_strlen($rawDistrict, 'UTF-8') <= 80) ? $rawDistrict : null;

        $rawQ = isset($_GET['q']) ? trim((string) $_GET['q']) : null;
        $query = ($rawQ !== null && $rawQ !== '') ? mb_substr($rawQ, 0, 100, 'UTF-8') : null;

        $flags = [
            'free' => !empty($_GET['free']),
            'family' => !empty($_GET['family']),
            'accessible' => !empty($_GET['accessible']),
        ];

        $districts = repo_list_districts($pdo);
        $hasNarrowingFilter = ($category !== null) || ($district !== null) || in_array(true, $flags, true);
        // With a filter active, try the exact search first and leave the typo-tolerant search for
        // last: otherwise a loose typo match inside the filter wins over an exact match elsewhere.
        $items = repo_search_entries($pdo, $category, $district, $query, $flags, !$hasNarrowingFilter);

        // A category, district or practical filter stays active when the visitor types a new
        // search term (the form carries category/district along as hidden fields). Searching
        // "bowling" while "Almere Stad" was still selected used to show "0 plekken", although
        // Almere Buiten has a bowling centre. If the filtered search finds nothing, search the
        // whole city instead and tell the visitor which filters were dropped.
        $widenedFrom = null;
        if (count($items) === 0 && $query !== null && $hasNarrowingFilter) {
            $cityWide = repo_search_entries($pdo, null, null, $query, [], false);
            if (count($cityWide) === 0) {
                // Nothing exact anywhere: fall back to the typo-tolerant search inside the filter,
                // then city-wide.
                $items = repo_search_entries($pdo, $category, $district, $query, $flags);
                if (count($items) === 0) {
                    $cityWide = repo_search_entries($pdo, null, null, $query, []);
                }
            }
            if (count($items) === 0 && count($cityWide) > 0) {
                $widenedFrom = ['category' => $category, 'district' => $district, 'flags' => $flags];
                $items = $cityWide;
                $category = null;
                $district = null;
                $flags = ['free' => false, 'family' => false, 'accessible' => false];
            }
        }

        render_layout(t('home_title'), view_home($items, $districts, $category, $district, $query, $flags, $widenedFrom), [
            'canonical_path' => '/',
            'route_key' => 'home',
        ]);
        exit;
    }

    // 5. Detail page: /ontdek/{slug}
    if (preg_match('#^/ontdek/([a-z0-9-]+)$#i', $path, $m) && ($method === 'GET' || $method === 'HEAD')) {
        $slug = strtolower($m[1]);
        $item = repo_find_entry_by_slug($pdo, $slug);
        if ($item === null) {
            send_404();
        }
        if ($method === 'GET') {
            repo_record_entry_view($pdo, $slug, happy_locale());
        }
        $related = repo_related_entries($pdo, (string) $item['category'], $slug, 3);
        $user = happy_current_user();
        $isFavorite = ($user !== null) && repo_is_favorite($pdo, (int) $user['id'], $slug);
        $locItem = happy_localized_entry($item);
        $src = happy_extract_source($locItem['description'] ?? '');
        $tipStatus = isset($_GET['tip']) ? (string) $_GET['tip'] : null;

        render_layout((string) $locItem['title'], view_detail($item, $related, $isFavorite, $tipStatus, view_detail_photos(repo_public_photos($pdo, (string) $item['slug'])) . view_detail_map(repo_map_entries($pdo, null, (string) $item['slug'])[0] ?? null)), [
            'description' => $src['clean'],
            'canonical_path' => '/ontdek/' . rawurlencode($slug),
            'route_key' => 'detail',
            'route_slug' => $slug,
        ]);
        exit;
    }

    // 5a. A photo of a listing. Waiting photos are only for the owner and administrators.
    if (preg_match('#^/foto/(\d{1,9})$#', $path, $m) && ($method === 'GET' || $method === 'HEAD')) {
        $photo = repo_find_photo($pdo, (int) $m[1]);
        $public = $photo !== null && (int) $photo['is_public'] === 1;
        $viewer = $photo !== null && !$public ? happy_current_user() : null;
        if ($photo === null || (!$public && ($viewer === null || ($viewer['role'] !== 'admin' && (int) $viewer['id'] !== (int) $photo['user_id'])))) {
            send_404();
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . strlen($photo['image']));
        header('Cache-Control: ' . ($public ? 'public, max-age=3600' : 'private, no-store'));
        if ($method === 'GET') {
            echo $photo['image'];
        }
        exit;
    }

    // 5a0. Anonymous Quick Community Correction Tip: POST /ontdek/{slug}/tip (zero cookies, zero PII, rate-limited)
    if (preg_match('#^/ontdek/([a-z0-9-]+)/tip$#i', $path, $m) && $method === 'POST') {
        $slug = strtolower($m[1]);
        $item = repo_find_entry_by_slug($pdo, $slug);
        if ($item === null) {
            send_404();
        }
        $honeypot = trim((string) ($_POST['website'] ?? ''));
        if ($honeypot !== '') {
            happy_redirect('/ontdek/' . $slug . '?tip=ok');
        }
        $token = (string) ($_POST['_tip_token'] ?? '');
        if (!happy_verify_public_tip_token($slug, $token)) {
            happy_redirect('/ontdek/' . $slug . '?tip=invalid');
        }
        if (!happy_rate_limit_allow($pdo, 'quick_tip', 6, 600)) {
            http_response_code(429);
            happy_redirect('/ontdek/' . $slug . '?tip=limit');
        }
        $tipType = strtolower(trim((string) ($_POST['tipType'] ?? 'update')));
        $msg = trim((string) ($_POST['tipMessage'] ?? ''));
        if (mb_strlen($msg, 'UTF-8') < 10 || mb_strlen($msg, 'UTF-8') > 600) {
            happy_redirect('/ontdek/' . $slug . '?tip=short');
        }
        repo_create_correction_tip($pdo, $slug, $tipType, $msg);
        happy_redirect('/ontdek/' . $slug . '?tip=ok');
    }

    // 5a. Safe Allowlisted Outbound Click Redirect (/go/{slug} — cookieless aggregate counter)
    if (preg_match('#^/go/([a-z0-9-]+)$#i', $path, $m) && ($method === 'GET' || $method === 'HEAD')) {
        $slug = strtolower($m[1]);
        $item = repo_find_entry_by_slug($pdo, $slug);
        if ($item === null) {
            send_404();
        }
        $src = happy_extract_source((string) ($item['description'] ?? ''));
        if ($src['url'] === null) {
            $src = happy_extract_source((string) ($item['description_en'] ?? ''));
        }
        if ($src['url'] === null) {
            send_404();
        }
        if ($method === 'GET') {
            repo_record_outbound_click($pdo, $slug, happy_locale());
        }
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $src['url'], true, 302);
        exit;
    }

    // 5a2. Bilingual Stadsdeel / District SEO Landing Pages: /wijk/{slug} (NL) & /district/{slug} (EN)
    if (preg_match('#^/(?:wijk|district)/([a-z0-9-]+)$#i', $path, $m) && ($method === 'GET' || $method === 'HEAD')) {
        $dist = happy_find_district_by_slug($m[1]);
        if ($dist === null) {
            send_404();
        }
        $validCats = array_keys(happy_valid_categories());
        $rawCat = isset($_GET['category']) ? strtolower(trim((string) $_GET['category'])) : null;
        $category = ($rawCat !== null && in_array($rawCat, $validCats, true)) ? $rawCat : null;

        $items = repo_search_entries($pdo, $category, $dist['name'], null);
        $events = repo_list_active_events($pdo, $category, $dist['name']);
        $seoTitle = happy_is_en() ? $dist['title_en'] : $dist['title_nl'];
        $seoMeta = happy_is_en() ? $dist['meta_en'] : $dist['meta_nl'];

        render_layout($seoTitle, view_district_hub($dist, $items, $events, $category), [
            'description' => $seoMeta,
            'canonical_path' => happy_route_path('district', null, $dist['slug']),
            'route_key' => 'district',
            'route_slug' => $dist['slug'],
        ]);
        exit;
    }

    // 5a3. High-Intent Bilingual SEO Guides Index: /gids (NL) & /guides (EN)
    if (in_array(strtolower($path), ['/gids', '/guides'], true) && ($method === 'GET' || $method === 'HEAD')) {
        $counts = repo_tag_counts($pdo);
        render_layout(t('guides_title'), view_guides_index($counts), [
            'description' => t('guides_lead'),
            'canonical_path' => happy_route_path('guides'),
            'route_key' => 'guides',
        ]);
        exit;
    }

    // 5a4. Bilingual SEO Guide Detail: /gids/{slug} (NL) & /guide/{slug} (EN)
    if (preg_match('#^/(?:gids|guide)/([a-z0-9-]+)$#i', $path, $m) && ($method === 'GET' || $method === 'HEAD')) {
        $guide = happy_find_guide_by_slug($m[1]);
        if ($guide === null) {
            send_404();
        }
        $rawDistrict = isset($_GET['district']) ? trim((string) $_GET['district']) : null;
        $district = ($rawDistrict !== null && $rawDistrict !== '' && mb_strlen($rawDistrict, 'UTF-8') <= 80) ? $rawDistrict : null;

        $districts = repo_list_districts($pdo);
        $items = repo_list_entries_by_tag($pdo, $guide['tag'], $district);
        $seoTitle = happy_is_en() ? $guide['title_en'] : $guide['title_nl'];
        $seoMeta = happy_is_en() ? $guide['meta_en'] : $guide['meta_nl'];

        render_layout($seoTitle, view_guide_detail($guide, $items, $districts, $district), [
            'description' => $seoMeta,
            'canonical_path' => happy_route_path('guide', null, $guide['tag']),
            'route_key' => 'guide',
            'route_slug' => $guide['tag'],
        ]);
        exit;
    }

    // 5a. Map of all places: /kaart (NL) & /map (EN)
    if (in_array(strtolower($path), ['/kaart', '/map'], true) && ($method === 'GET' || $method === 'HEAD')) {
        $param = static fn(string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
        $category = array_key_exists($param('category'), happy_valid_categories()) ? $param('category') : null;
        $district = happy_find_district_by_slug(happy_slugify($param('district')))['name'] ?? null;
        $entries = repo_map_entries($pdo, $category);
        if ($param('x') !== '' && $param('y') !== '') {
            $view = happy_map_view((int) $param('z'), (float) $param('x'), (float) $param('y'));
        } else {
            $view = happy_map_view_around($district === null ? [] : array_column(array_filter($entries, static fn(array $en): bool => $en['district'] === $district && $en['point'] !== null), 'point'));
        }
        render_layout(t('map_title'), view_map($entries, $view, $category, $district), [
            'description' => t('map_lead'),
            'canonical_path' => happy_route_path('map'),
            'route_key' => 'map',
        ]);
        exit;
    }

    // 5b. Local Events Calendar: /agenda (NL) & /events (EN)
    if (in_array(strtolower($path), ['/agenda', '/events'], true) && ($method === 'GET' || $method === 'HEAD')) {
        $validCats = array_keys(happy_valid_categories());
        $rawCat = isset($_GET['category']) ? strtolower(trim((string) $_GET['category'])) : null;
        $category = ($rawCat !== null && in_array($rawCat, $validCats, true)) ? $rawCat : null;

        $rawDistrict = isset($_GET['district']) ? trim((string) $_GET['district']) : null;
        $district = ($rawDistrict !== null && $rawDistrict !== '' && mb_strlen($rawDistrict, 'UTF-8') <= 80) ? $rawDistrict : null;

        $districts = repo_list_districts($pdo);
        $events = repo_list_active_events($pdo, $category, $district);

        render_layout(t('events_title'), view_events($events, $districts, $category, $district), [
            'description' => t('events_lead'),
            'canonical_path' => happy_route_path('events'),
            'route_key' => 'events',
        ]);
        exit;
    }

    // 5c. Local Event Detail: /agenda/{slug} & /events/{slug}
    if (preg_match('#^/(?:agenda|events)/([a-z0-9-]+)$#i', $path, $m) && ($method === 'GET' || $method === 'HEAD')) {
        $evSlug = strtolower($m[1]);
        $ev = repo_find_active_event_by_slug($pdo, $evSlug);
        if ($ev === null) {
            send_404();
        }
        $locEv = happy_localized_entry($ev);
        render_layout((string) $locEv['title'], view_event_detail($ev), [
            'description' => (string) $locEv['description'],
            'canonical_path' => happy_route_path('event_detail', null, $evSlug),
            'route_key' => 'event_detail',
            'route_slug' => $evSlug,
        ]);
        exit;
    }

    // 6. Static trust pages (support NL, EN, and legacy /Home/* aliases)
    if (in_array(strtolower($path), ['/over', '/about', '/home/over'], true) && ($method === 'GET' || $method === 'HEAD')) {
        render_layout(t('footer_about'), view_over(), [
            'description' => happy_is_en()
                ? 'Learn how HappyAlmere curates an independent, privacy-friendly city guide covering every neighborhood of Almere.'
                : 'Lees hoe HappyAlmere als onafhankelijke, privacyvriendelijke stadsgids lokale plekken in alle stadsdelen van Almere verzamelt.',
            'canonical_path' => happy_route_path('about'),
            'route_key' => 'about',
        ]);
        exit;
    }
    if (in_array(strtolower($path), ['/ondernemers', '/business', '/home/business'], true) && ($method === 'GET' || $method === 'HEAD')) {
        render_layout(t('footer_business'), view_business(), [
            'description' => happy_is_en()
                ? 'Free, independent local visibility for Almere businesses and community initiatives on HappyAlmere, without subscriptions.'
                : 'Gratis, onafhankelijke zichtbaarheid voor Almeerse ondernemers op HappyAlmere, zonder spam of abonnementen.',
            'canonical_path' => happy_route_path('business'),
            'route_key' => 'business',
        ]);
        exit;
    }
    if (in_array(strtolower($path), ['/privacy', '/home/privacy'], true) && ($method === 'GET' || $method === 'HEAD')) {
        render_layout(t('footer_privacy'), view_privacy(), [
            'description' => happy_is_en()
                ? 'Privacy and correction policy of HappyAlmere: zero tracking cookies, full GDPR transparency, and free corrections or removals.'
                : 'Privacy- en correctiebeleid van HappyAlmere: geen trackingcookies, volledige AVG-transparantie en gratis correcties of verwijdering.',
            'canonical_path' => '/privacy',
            'route_key' => 'privacy',
        ]);
        exit;
    }

    if (in_array($path, ['/verantwoordelijkheid', '/responsibility'], true) && ($method === 'GET' || $method === 'HEAD')) {
        render_layout(t('footer_responsibility'), view_responsibility(), [
            'description' => happy_is_en()
                ? 'What you can expect from HappyAlmere, what you arrange with the business, the rules for users, our contact details and how to report illegal content.'
                : 'Wat je van HappyAlmere mag verwachten, wat je met de ondernemer regelt, de regels voor gebruikers, onze contactgegevens en hoe je illegale inhoud meldt.',
            'canonical_path' => happy_route_path('responsibility'),
            'route_key' => 'responsibility',
        ]);
        exit;
    }

    // 6b. Terms of sale for partner packages, as a page and as a PDF to keep
    if ($path === '/voorwaarden' && ($method === 'GET' || $method === 'HEAD')) {
        render_layout(t('terms_title'), view_terms(), [
            'description' => happy_is_en()
                ? 'Terms of sale for the paid partner packages of HappyAlmere: prices, term, cancelling and refunds.'
                : 'Voorwaarden voor de betaalde partnerpakketten van HappyAlmere: prijzen, looptijd, annuleren en geld terug.',
            'canonical_path' => '/voorwaarden',
            'route_key' => 'terms',
        ]);
        exit;
    }
    if ($path === '/voorwaarden.pdf' && ($method === 'GET' || $method === 'HEAD')) {
        $pdf = happy_terms_pdf();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="HappyAlmere-voorwaarden-' . HAPPY_TERMS_VERSION . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    // 7. R2 Accounts: Login
    if ($path === '/account/login') {
        require_portal_enabled($cfg);
        $returnUrl = isset($_REQUEST['returnUrl']) && happy_is_safe_local_path((string) $_REQUEST['returnUrl'])
            ? (string) $_REQUEST['returnUrl']
            : '/account';

        if ($method === 'GET') {
            if (happy_current_user() !== null) {
                happy_redirect($returnUrl);
            }
            render_layout('Inloggen', view_login(null, happy_flash_get('status'), '', $returnUrl, happy_password_reset_available($pdo)), ['noindex' => true]);
            exit;
        }
        if ($method === 'POST') {
            require_csrf_or_400();
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $pass = (string) ($_POST['passphrase'] ?? '');

            if (!happy_rate_limit_allow($pdo, 'auth_login', 15, 300)) {
                http_response_code(429);
                render_layout('Inloggen', view_login('Te veel inlogpogingen. Probeer het over enkele minuten opnieuw.', null, $email, $returnUrl, happy_password_reset_available($pdo)), ['noindex' => true]);
                exit;
            }

            $totpColumn = happy_schema_has($pdo, '16_admin_two_factor') ? 'totp_secret' : 'NULL AS totp_secret';
            $stmt = $pdo->prepare('SELECT id, email, pass_hash, role, locked_until, ' . $totpColumn . ' FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $u = $stmt->fetch();
            $free = true;
            if ($u) {
                $free = happy_login_one_at_a_time($pdo, (int) $u['id']);
                $stmt->execute([$email]); // again: another request may have locked the account meanwhile
                $u = $stmt->fetch();
            }

            if ($u && !$free) {
                http_response_code(429);
                render_layout('Inloggen', view_login('Te veel inlogpogingen. Probeer het over enkele minuten opnieuw.', null, $email, $returnUrl, happy_password_reset_available($pdo)), ['noindex' => true]);
                exit;
            }
            if ($u && happy_login_locked($u['locked_until'])) {
                render_layout('Inloggen', view_login('Dit account is tijdelijk vergrendeld na te veel mislukte pogingen. Probeer het over 15 minuten opnieuw.', null, $email, $returnUrl, happy_password_reset_available($pdo)), ['noindex' => true]);
                exit;
            }

            if ($u && password_verify($pass, (string) $u['pass_hash'])) {
                if ($u['totp_secret'] !== null) {
                    // Not signed in yet: the session only remembers which account passed step one.
                    // The failure counter is kept, so a known password gives no extra code guesses.
                    session_regenerate_id(true);
                    unset($_SESSION['uid']);
                    $_SESSION['login_step2'] = [
                        'uid' => (int) $u['id'],
                        'fp' => happy_session_fingerprint((string) $u['pass_hash'], $u['totp_secret']),
                        'at' => time(),
                        'returnUrl' => $returnUrl,
                    ];
                    happy_redirect('/account/login/code');
                }
                happy_complete_login($pdo, $u);
                happy_redirect($returnUrl);
            }

            if ($u) {
                happy_count_failed_login($pdo, (int) $u['id']);
            } else {
                // The same work as checking a password, so the response time does not reveal who has an account.
                happy_hash_passphrase($pass);
            }

            render_layout('Inloggen', view_login('Onjuist e-mailadres of wachtwoord.', null, $email, $returnUrl, happy_password_reset_available($pdo)), ['noindex' => true]);
            exit;
        }
    }

    // 7b. Second login step: code from the authenticator app, or a recovery code
    if ($path === '/account/login/code' && ($method === 'GET' || $method === 'POST')) {
        require_portal_enabled($cfg);
        happy_start_session();
        $step2 = $_SESSION['login_step2'] ?? null;
        if (!is_array($step2) || time() - (int) $step2['at'] > 600) {
            unset($_SESSION['login_step2']);
            happy_redirect('/account/login');
        }
        $err = null;
        if ($method === 'POST') {
            require_csrf_or_400();
            $free = happy_login_one_at_a_time($pdo, (int) $step2['uid']);
            $stmt = $pdo->prepare('SELECT id, pass_hash, totp_secret, locked_until FROM users WHERE id = ?');
            $stmt->execute([$step2['uid']]);
            $u = $stmt->fetch();
            if (!$u || $u['totp_secret'] === null
                || !hash_equals(happy_session_fingerprint((string) $u['pass_hash'], $u['totp_secret']), (string) $step2['fp'])) {
                unset($_SESSION['login_step2']); // password or two-step login changed in the meantime
                happy_redirect('/account/login');
            }
            if (!$free || !happy_rate_limit_allow($pdo, 'auth_login', 15, 300)) {
                http_response_code(429);
                $err = 'Te veel inlogpogingen. Probeer het over enkele minuten opnieuw.';
            } elseif (happy_login_locked($u['locked_until'])) {
                $err = 'Dit account is tijdelijk vergrendeld na te veel mislukte pogingen. Probeer het over 15 minuten opnieuw.';
            } elseif (happy_two_factor_verify($pdo, (int) $u['id'], (string) $u['totp_secret'], (string) ($_POST['code'] ?? ''))) {
                happy_complete_login($pdo, $u);
                happy_redirect((string) $step2['returnUrl']);
            } else {
                happy_count_failed_login($pdo, (int) $u['id']);
                $err = 'Deze code klopt niet of is al gebruikt. Wacht op de volgende code in je app en probeer het opnieuw.';
            }
        }
        render_layout('Code invullen', view_login_code($err), ['noindex' => true]);
        exit;
    }

    // 8. R2 Accounts: Register
    if ($path === '/account/register') {
        require_portal_enabled($cfg);
        $returnUrl = isset($_REQUEST['returnUrl']) && happy_is_safe_local_path((string) $_REQUEST['returnUrl'])
            ? (string) $_REQUEST['returnUrl']
            : '/account';

        if ($method === 'GET') {
            if (happy_current_user() !== null) {
                happy_redirect($returnUrl);
            }
            render_layout('Account aanmaken', view_register(null, '', $returnUrl), ['noindex' => true]);
            exit;
        }
        if ($method === 'POST') {
            require_csrf_or_400();
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $pass = (string) ($_POST['passphrase'] ?? '');
            $confirm = (string) ($_POST['confirmPassphrase'] ?? '');

            if (!happy_rate_limit_allow($pdo, 'auth_register', 10, 300)) {
                http_response_code(429);
                render_layout('Account aanmaken', view_register('Te veel registratiepogingen. Probeer het later opnieuw.', $email, $returnUrl), ['noindex' => true]);
                exit;
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                render_layout('Account aanmaken', view_register('Vul een geldig e-mailadres in.', $email, $returnUrl), ['noindex' => true]);
                exit;
            }
            if ($pass !== $confirm) {
                render_layout('Account aanmaken', view_register('De twee wachtwoorden komen niet overeen.', $email, $returnUrl), ['noindex' => true]);
                exit;
            }
            $passErr = happy_validate_passphrase($pass);
            if ($passErr !== null) {
                render_layout('Account aanmaken', view_register($passErr, $email, $returnUrl), ['noindex' => true]);
                exit;
            }

            $exists = $pdo->prepare('SELECT 1 FROM users WHERE email = ? LIMIT 1');
            $exists->execute([$email]);
            if ($exists->fetchColumn()) {
                render_layout('Account aanmaken', view_register('Er bestaat al een account met dit e-mailadres.', $email, $returnUrl), ['noindex' => true]);
                exit;
            }

            $hash = happy_hash_passphrase($pass);
            $pdo->prepare("INSERT INTO users (email, pass_hash, role) VALUES (?, ?, 'user')")->execute([$email, $hash]);
            $newId = (int) $pdo->lastInsertId();

            happy_sign_in($newId, $hash);
            $welcome = 'Welkom bij HappyAlmere! Je account is aangemaakt.';
            if (happy_email_confirmation_available($pdo)) {
                $pdo->prepare('UPDATE users SET email_unconfirmed = 1 WHERE id = ?')->execute([$newId]);
                happy_email_confirm_send($pdo, $newId, $email);
                $welcome .= ' We hebben je een e-mail gestuurd om je adres te bevestigen.';
            }
            happy_flash_set('status', $welcome);
            happy_redirect($returnUrl);
        }
    }

    // 8b. Forgotten password: request a link by e-mail, then choose a new password
    if ($path === '/account/wachtwoord-vergeten' && ($method === 'GET' || $method === 'POST')) {
        require_portal_enabled($cfg);
        if (!happy_password_reset_available($pdo)) {
            send_404();
        }
        $email = '';
        $err = $method === 'GET' ? happy_flash_get('error') : null;
        $sent = false;
        if ($method === 'POST') {
            require_csrf_or_400();
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            if (!happy_rate_limit_allow($pdo, 'auth_reset_request', 5, 900)) {
                http_response_code(429);
                $err = t('forgot_limited');
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                $err = t('forgot_invalid');
            } else {
                happy_password_reset_request($pdo, $email);
                $sent = true;
            }
        }
        render_layout(t('forgot_title'), view_forgot_password($err, $sent, $email), ['noindex' => true]);
        exit;
    }

    if ($path === '/account/wachtwoord-herstellen' && ($method === 'GET' || $method === 'POST')) {
        require_portal_enabled($cfg);
        if (!happy_password_reset_available($pdo)) {
            send_404();
        }
        $rawToken = $method === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');
        $token = is_string($rawToken) ? $rawToken : '';
        $err = null;
        if ($method === 'POST') {
            require_csrf_or_400();
        }
        if (!happy_password_reset_valid($pdo, $token)) {
            happy_flash_set('error', t('reset_expired'));
            happy_redirect('/account/wachtwoord-vergeten');
        }
        if ($method === 'POST') {
            $new = (string) ($_POST['newPassphrase'] ?? '');
            $err = $new !== (string) ($_POST['confirmPassphrase'] ?? '')
                ? t('reset_mismatch')
                : happy_validate_passphrase($new);
            if ($err === null) {
                if (!happy_password_reset_complete($pdo, $token, $new)) {
                    happy_flash_set('error', t('reset_expired'));
                    happy_redirect('/account/wachtwoord-vergeten');
                }
                happy_flash_set('status', t('reset_done'));
                happy_redirect('/account/login');
            }
        }
        render_layout(t('reset_title'), view_reset_password($err, $token), ['noindex' => true]);
        exit;
    }

    // 8c. Confirm the e-mail address. The link opens a page with a button, because some mail scanners
    // open every link by themselves and would otherwise confirm an address nobody looked at.
    if ($path === '/account/email-bevestigen' && ($method === 'GET' || $method === 'POST')) {
        require_portal_enabled($cfg);
        if (!happy_email_confirmation_available($pdo)) {
            send_404();
        }
        $rawToken = $method === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');
        $token = is_string($rawToken) ? $rawToken : '';
        if ($method === 'POST') {
            require_csrf_or_400();
        }
        if ($token !== '') {
            $owner = happy_email_confirm_user($pdo, $token);
            if ($owner !== null && $method === 'GET') {
                render_layout(t('confirm_title'), view_confirm_email((string) $owner['email'], $token, null, null), ['noindex' => true]);
                exit;
            }
            if ($owner !== null) {
                happy_email_mark_confirmed($pdo, (int) $owner['id']);
                happy_flash_set('status', t('confirm_done'));
                happy_redirect(happy_current_user() === null ? '/account/login' : '/portal');
            }
            happy_flash_set('error', t('confirm_expired'));
            happy_redirect('/account/email-bevestigen');
        }
        $user = require_auth('/account/email-bevestigen');
        if (!happy_must_confirm_email($pdo, $user)) {
            happy_redirect('/account');
        }
        if ($method === 'POST') {
            $sent = happy_email_confirm_send($pdo, (int) $user['id'], (string) $user['email']);
            happy_flash_set($sent ? 'status' : 'error', t($sent ? 'confirm_sent' : 'confirm_wait'));
            happy_redirect('/account/email-bevestigen');
        }
        render_layout(t('confirm_title'), view_confirm_email((string) $user['email'], null, happy_flash_get('status'), happy_flash_get('error')), ['noindex' => true]);
        exit;
    }

    // 9. R2 Accounts: Dashboard & actions
    if ($path === '/account' && $method === 'GET') {
        require_portal_enabled($cfg);
        $user = require_auth('/account');
        $favorites = repo_user_favorites($pdo, (int) $user['id']);
        render_layout('Mijn account', view_confirm_notice($pdo, $user) . view_account($user, $favorites, happy_flash_get('status'), happy_flash_get('error')), ['noindex' => true]);
        exit;
    }

    if ($path === '/account/logout' && $method === 'POST') {
        require_portal_enabled($cfg);
        require_csrf_or_400();
        happy_start_session();
        happy_end_session();
        happy_redirect('/');
    }

    if (preg_match('#^/account/favoriet/([a-z0-9-]+)$#i', $path, $m) && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/ontdek/' . strtolower($m[1]));
        require_csrf_or_400();
        $slug = strtolower($m[1]);
        $entry = repo_find_entry_by_slug($pdo, $slug);
        if ($entry !== null) {
            repo_toggle_favorite($pdo, (int) $user['id'], $slug);
        }
        $ret = isset($_POST['returnUrl']) && happy_is_safe_local_path((string) $_POST['returnUrl'])
            ? (string) $_POST['returnUrl']
            : '/ontdek/' . $slug;
        happy_redirect($ret);
    }

    if ($path === '/account/wachtwoord' && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/account');
        require_csrf_or_400();
        $cur = (string) ($_POST['currentPassphrase'] ?? '');
        $new = (string) ($_POST['newPassphrase'] ?? '');
        $cnf = (string) ($_POST['confirmPassphrase'] ?? '');

        require_account_password($pdo, (int) $user['id'], $cur, 'Je huidige wachtwoord klopt niet.');
        if ($new !== $cnf) {
            happy_flash_set('error', 'De nieuwe wachtwoorden komen niet overeen.');
            happy_redirect('/account');
        }
        $passErr = happy_validate_passphrase($new);
        if ($passErr !== null) {
            happy_flash_set('error', $passErr);
            happy_redirect('/account');
        }
        $newHash = happy_hash_passphrase($new);
        $pdo->prepare('UPDATE users SET pass_hash = ? WHERE id = ?')->execute([$newHash, $user['id']]);
        // Keep this session signed in; every other session of this account is
        // signed out on its next request because its fingerprint no longer matches.
        happy_sign_in((int) $user['id'], $newHash, $user['totp_secret']);
        happy_mail_password_changed((string) $user['email']);
        happy_flash_set('status', 'Je wachtwoord is bijgewerkt.');
        happy_redirect('/account');
    }

    // 9b. Two-step login: set up, new recovery codes, switch off (administrators)
    if ($path === '/account/tweestaps' && ($method === 'GET' || $method === 'POST')) {
        require_portal_enabled($cfg);
        $user = require_auth('/account/tweestaps');
        $enabled = $user['totp_secret'] !== null;
        if (!happy_two_factor_available($pdo) || ($user['role'] !== 'admin' && !$enabled)) {
            send_404();
        }
        $err = null;
        $newCodes = null;
        if ($method === 'POST') {
            require_csrf_or_400();
            $free = happy_login_one_at_a_time($pdo, (int) $user['id']);
            $stmt = $pdo->prepare('SELECT pass_hash, locked_until FROM users WHERE id = ?');
            $stmt->execute([$user['id']]);
            $row = $stmt->fetch();
            $hash = (string) $row['pass_hash'];
            $code = (string) ($_POST['code'] ?? '');
            $action = (string) ($_POST['action'] ?? '');
            $passwordOk = password_verify((string) ($_POST['currentPassphrase'] ?? ''), $hash);
            if (!$free || !happy_rate_limit_allow($pdo, 'auth_login', 15, 300) || happy_login_locked($row['locked_until'])) {
                http_response_code(429);
                $err = 'Te veel pogingen. Probeer het over 15 minuten opnieuw.';
            } elseif (!$passwordOk) {
                happy_count_failed_login($pdo, (int) $user['id']);
                $err = 'Je huidige wachtwoord klopt niet.';
            } elseif (!$enabled) {
                $secret = $_SESSION['totp_setup'] ?? null;
                $step = is_string($secret) ? happy_totp_matching_step($secret, $code) : null;
                if ($step === null) {
                    $err = 'Deze code klopt niet. Controleer of de tijd op je telefoon klopt en vul de nieuwste code in.';
                } else {
                    $newCodes = happy_two_factor_enable($pdo, (int) $user['id'], $secret, $step);
                }
            } elseif (!happy_two_factor_verify($pdo, (int) $user['id'], (string) $user['totp_secret'], $code)) {
                happy_count_failed_login($pdo, (int) $user['id']);
                $err = 'Deze code klopt niet of is al gebruikt. Wacht op de volgende code in je app.';
            } elseif ($action === 'codes') {
                $newCodes = happy_recovery_codes_renew($pdo, (int) $user['id']);
                repo_record_audit($pdo, (int) $user['id'], 'account.recovery_renewed', 'Nieuwe herstelcodes gemaakt.');
            } elseif ($action === 'off') {
                happy_two_factor_disable($pdo, (int) $user['id']);
                happy_sign_in((int) $user['id'], $hash);
                happy_mail_later((string) $user['email'], 'Tweestapslogin is uitgeschakeld', "Hallo,\n\nTweestapslogin voor je HappyAlmere-account is zojuist uitgeschakeld.\n\nWas jij dit niet? Wijzig dan direct je wachtwoord en stel tweestapslogin opnieuw in.\n\nHappyAlmere\n");
                happy_flash_set('status', 'Tweestapslogin is uitgeschakeld. Stel het opnieuw in om de beheerpagina\'s te gebruiken.');
                happy_redirect('/account');
            }
            if ($newCodes !== null) {
                $stmt = $pdo->prepare('SELECT totp_secret FROM users WHERE id = ?');
                $stmt->execute([$user['id']]);
                happy_sign_in((int) $user['id'], $hash, (string) $stmt->fetchColumn());
                render_layout('Herstelcodes', view_recovery_codes($newCodes), ['noindex' => true]);
                exit;
            }
        }
        if ($enabled) {
            render_layout('Tweestapslogin', view_two_factor_manage($err, happy_recovery_codes_left($pdo, (int) $user['id'])), ['noindex' => true]);
            exit;
        }
        $_SESSION['totp_setup'] ??= happy_totp_new_secret();
        render_layout('Tweestapslogin instellen', view_two_factor_setup($err, $_SESSION['totp_setup'], (string) $user['email']), ['noindex' => true]);
        exit;
    }

    // AVG/GDPR art. 15 and 20: the user's own data as a file, after confirming the password.
    if ($path === '/account/gegevens' && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/account');
        require_csrf_or_400();
        require_account_password($pdo, (int) $user['id'], (string) ($_POST['exportPassphrase'] ?? ''), t('account_export_wrong'));
        happy_send_data_export($pdo, (int) $user['id']);
    }

    if ($path === '/account/verwijderen' && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/account');
        require_csrf_or_400();
        $confirmPass = (string) ($_POST['confirmPassphrase'] ?? '');

        require_account_password($pdo, (int) $user['id'], $confirmPass, 'Bevestig met je juiste wachtwoord om je account te verwijderen.');

        repo_delete_account($pdo, (int) $user['id'], 'account.deleted', 'Gebruiker heeft eigen account verwijderd (AVG/GDPR).');
        happy_end_session();
        happy_redirect('/');
    }

    // 10. R3 Business Self-Service Portal + R4 Verified Owner Cookieless Insights & Partner Orders
    if ($path === '/portal' && $method === 'GET') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal');
        // Before the lists are read: this can activate a package that has just been paid.
        $paymentMessage = is_string($_GET['betaling'] ?? null) ? happy_mollie_return_message($pdo, (int) $user['id'], $_GET['betaling']) : null;
        $subs = repo_user_submissions($pdo, (int) $user['id']);
        $claims = repo_user_claims($pdo, (int) $user['id']);
        $owned = repo_owner_listings_with_insights($pdo, (int) $user['id'], 30);
        $orders = repo_user_partner_orders($pdo, (int) $user['id']);
        $flash = happy_flash_get('status');
        $portalStatus = $paymentMessage ?? $flash;
        render_layout(t('portal_title'), view_confirm_notice($pdo, $user) . view_portal($subs, $claims, $owned, $orders, $portalStatus, repo_listing_edits($pdo, (int) $user['id']), happy_schema_has($pdo, '17_listing_edits'), repo_invoices_by_order($pdo, $orders), repo_user_events($pdo, (int) $user['id']), happy_photos_available($pdo)), ['noindex' => true]);
        exit;
    }

    // 10a0. Invoice of the signed-in user's own order as PDF (/portal/factuur/{id}.pdf)
    if (preg_match('#^/portal/factuur/(\d+)\.pdf$#', $path, $m) && $method === 'GET') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal');
        $invoice = repo_invoice_data($pdo, (int) $m[1], (int) $user['id']);
        if ($invoice === null) {
            send_404();
        }
        happy_send_invoice_pdf($invoice);
    }

    // 10a1. R4 Pay an open partner order online via Mollie (/portal/partner/{id}/betalen)
    if (preg_match('#^/portal/partner/(\d+)/betalen$#', $path, $m) && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal');
        require_csrf_or_400();
        $order = repo_find_user_partner_order($pdo, (int) $m[1], (int) $user['id']);
        if ($order === null) {
            send_404();
        }
        $checkout = happy_mollie_checkout_url($pdo, (int) $order['id']);
        if ($checkout !== null) {
            happy_redirect_to_checkout($checkout);
        }
        happy_flash_set('status', 'Voor deze aanvraag kan nu geen online betaling worden gestart. Is de betaling al gedaan, dan wordt je partnerstatus actief zodra Mollie die bevestigt.');
        happy_redirect('/portal');
    }

    // 10a2. R4 Local Partner Request (/portal/partner)
    if ($path === '/portal/partner') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal/partner');
        require_confirmed_email($pdo, $user);
        $owned = repo_owner_listings_with_insights($pdo, (int) $user['id'], 30);
        $withInvoice = happy_invoices_enabled($pdo);
        $preSlug = isset($_REQUEST['slug']) ? strtolower(trim((string) $_REQUEST['slug'])) : '';
        if ($method === 'GET') {
            render_layout('Word lokale partner', view_portal_partner($owned, ['entrySlug' => $preSlug], null, $withInvoice), ['noindex' => true]);
            exit;
        }
        if ($method === 'POST') {
            require_csrf_or_400();
            $input = [
                'entrySlug' => strtolower(trim((string) ($_POST['entrySlug'] ?? ''))),
                'tier' => strtolower(trim((string) ($_POST['tier'] ?? 'supporter'))),
                'billingMonths' => (int) ($_POST['billingMonths'] ?? 12),
                'taglineNl' => mb_substr(trim((string) ($_POST['taglineNl'] ?? '')), 0, 180, 'UTF-8'),
                'taglineEn' => mb_substr(trim((string) ($_POST['taglineEn'] ?? '')), 0, 180, 'UTF-8'),
                'ctaLabel' => mb_substr(trim((string) ($_POST['ctaLabel'] ?? '')), 0, 60, 'UTF-8'),
                'notes' => mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 200, 'UTF-8'),
            ];
            [$billing, $billingErr] = $withInvoice ? happy_billing_input($_POST) : [[], null];
            $input += $billing;
            $err = null;
            $targetEntry = $input['entrySlug'] !== '' ? repo_find_entry_by_slug($pdo, $input['entrySlug']) : null;
            $ownsTarget = $targetEntry !== null && repo_user_owns_entry($pdo, (int) $user['id'], $input['entrySlug']);
            if (!happy_rate_limit_allow($pdo, 'partner_order', 6, 600)) {
                http_response_code(429);
                $err = 'Te veel aanvragen kort achter elkaar. Probeer het later opnieuw.';
            } elseif ($targetEntry === null) {
                $err = 'Kies een bestaande, gepubliceerde vermelding op HappyAlmere (bijv. kunstlinie-almere).';
            } elseif (!$ownsTarget) {
                http_response_code(403);
                $err = 'Je kunt alleen een partnerpakket aanvragen voor een vermelding waarvan je de geverifieerde eigenaar bent. Claim de vermelding eerst via je portaal.';
            } elseif (!array_key_exists($input['tier'], happy_partner_catalog())) {
                $err = 'Kies een geldig partnerpakket.';
            } elseif (($active = repo_active_partner_package($pdo, $input['entrySlug'])) !== null && $active['tier'] !== $input['tier']) {
                $err = 'Voor deze plek loopt al het pakket ' . happy_partner_catalog()[$active['tier']]['name_nl'] . ($active['until'] !== null ? ' t/m ' . $active['until'] : '') . '. Kies hetzelfde pakket om te verlengen: de nieuwe periode begint als de lopende eindigt. Wil je een ander pakket, mail dan info@happyalmere.nl.';
            } elseif (!in_array($input['billingMonths'], [3, 12], true)) {
                $err = 'Kies een geldige looptijd (3 of 12 maanden).';
            } elseif ($billingErr !== null) {
                $err = $billingErr;
            } elseif (($_POST['acceptTerms'] ?? '') !== HAPPY_TERMS_VERSION) {
                // The value is the version that the form showed, so nobody accepts a text they did not see.
                $err = 'Ga akkoord met de algemene voorwaarden om een partnerpakket te bestellen.';
            }
            if ($err !== null) {
                render_layout('Word lokale partner', view_portal_partner($owned, $input, $err, $withInvoice), ['noindex' => true]);
                exit;
            }
            $created = repo_create_partner_order(
                $pdo,
                (int) $user['id'],
                $input['entrySlug'],
                $input['tier'],
                $input['billingMonths'],
                $input['taglineNl'],
                $input['taglineEn'],
                $input['ctaLabel'],
                $input['notes'],
                HAPPY_TERMS_VERSION
            );
            if ($withInvoice) {
                repo_set_order_billing($pdo, (int) $created['id'], $billing);
            }
            $eur = number_format($created['amount_cents'] / 100, 2, ',', '.');
            if (happy_mollie_enabled()) {
                $checkout = happy_mollie_checkout_url($pdo, (int) $created['id']);
                if ($checkout !== null) {
                    happy_redirect_to_checkout($checkout);
                }
                happy_flash_set(
                    'status',
                    'Partneraanvraag ' . $created['invoice_reference'] . ' is geregistreerd, maar de online betaling kon nu niet worden gestart. Probeer het later via "Nu betalen" in je portaal, of wacht op de factuur.'
                );
                happy_redirect('/portal');
            }
            happy_flash_set(
                'status',
                'Bedankt! Partneraanvraag ' . $created['invoice_reference'] . ' (€' . $eur . ' excl. btw) is geregistreerd. Je ontvangt een factuur; na betaling wordt je partnerstatus geactiveerd.'
            );
            happy_redirect('/portal');
        }
    }

    if ($path === '/portal/aanmelden') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal/aanmelden');
        require_confirmed_email($pdo, $user);
        $withDetails = happy_schema_has($pdo, '19_event_times_and_details');
        if ($method === 'GET') {
            render_layout('Nieuwe plek aanmelden', view_portal_submit([], null, $withDetails), ['noindex' => true]);
            exit;
        }
        if ($method === 'POST') {
            require_csrf_or_400();
            $input = [
                'title' => trim((string) ($_POST['title'] ?? '')),
                'category' => strtolower(trim((string) ($_POST['category'] ?? ''))),
                'district' => trim((string) ($_POST['district'] ?? '')),
                'description' => trim((string) ($_POST['description'] ?? '')),
                'officialDomain' => strtolower(trim((string) ($_POST['officialDomain'] ?? ''))),
                'contactNote' => trim((string) ($_POST['contactNote'] ?? '')),
                'streetAddress' => trim((string) ($_POST['streetAddress'] ?? '')),
                'postalCode' => strtoupper(trim((string) ($_POST['postalCode'] ?? ''))),
                'openingHoursNote' => trim((string) ($_POST['openingHoursNote'] ?? '')),
            ];

            if (!happy_rate_limit_allow($pdo, 'portal_submit', 10, 600)) {
                http_response_code(429);
                render_layout('Nieuwe plek aanmelden', view_portal_submit($input, 'Je hebt tijdelijk te veel aanmeldingen ingediend. Probeer het later opnieuw.', $withDetails), ['noindex' => true]);
                exit;
            }
            if (mb_strlen($input['title'], 'UTF-8') < 3 || mb_strlen($input['title'], 'UTF-8') > 140) {
                render_layout('Nieuwe plek aanmelden', view_portal_submit($input, 'Geef een geldige naam op (3 tot 140 tekens).', $withDetails), ['noindex' => true]);
                exit;
            }
            if (!array_key_exists($input['category'], happy_valid_categories())) {
                render_layout('Nieuwe plek aanmelden', view_portal_submit($input, 'Kies een geldige categorie.', $withDetails), ['noindex' => true]);
                exit;
            }
            if (!in_array($input['district'], happy_valid_districts(), true)) {
                render_layout('Nieuwe plek aanmelden', view_portal_submit($input, 'Kies een geldig stadsdeel in Almere.', $withDetails), ['noindex' => true]);
                exit;
            }
            if (mb_strlen($input['description'], 'UTF-8') < 20 || mb_strlen($input['description'], 'UTF-8') > 600) {
                render_layout('Nieuwe plek aanmelden', view_portal_submit($input, 'Geef een beschrijving op van 20 tot 600 tekens.', $withDetails), ['noindex' => true]);
                exit;
            }
            $domain = null;
            if ($input['officialDomain'] !== '') {
                $cleanDom = preg_replace('#^https?://#i', '', $input['officialDomain']) ?? '';
                $cleanDom = rtrim(explode('/', $cleanDom)[0], '.');
                if (!happy_is_valid_public_domain($cleanDom)) {
                    render_layout('Nieuwe plek aanmelden', view_portal_submit($input, 'Vul alleen een geldige domeinnaam in (bijv. mijnplek.nl).', $withDetails), ['noindex' => true]);
                    exit;
                }
                $domain = $cleanDom;
            }
            $details = [];
            if ($withDetails) {
                $details = array_intersect_key($input, ['streetAddress' => 1, 'postalCode' => 1, 'openingHoursNote' => 1]);
                $detailsErr = happy_location_error(...$details);
                if ($detailsErr !== null) {
                    render_layout('Nieuwe plek aanmelden', view_portal_submit($input, $detailsErr, true), ['noindex' => true]);
                    exit;
                }
            }
            $note = $input['contactNote'] !== '' ? mb_substr($input['contactNote'], 0, 300, 'UTF-8') : null;

            repo_create_submission($pdo, (int) $user['id'], $input['title'], $input['category'], $input['district'], $input['description'], $domain, $note, $details);
            happy_flash_set('status', 'Bedankt! Je aanmelding staat in de wachtrij voor redactionele controle.');
            happy_redirect('/portal');
        }
    }

    // 10d. Verified owner edits the own listing; an administrator approves
    if (preg_match('#^/portal/plek/([a-z0-9-]+)/bewerken$#i', $path, $m) && ($method === 'GET' || $method === 'POST')) {
        require_portal_enabled($cfg);
        $slug = strtolower($m[1]);
        $user = require_auth('/portal/plek/' . $slug . '/bewerken');
        require_confirmed_email($pdo, $user);
        $entry = happy_schema_has($pdo, '17_listing_edits') ? repo_owned_entry($pdo, (int) $user['id'], $slug) : null;
        if ($entry === null) {
            send_404();
        }
        $current = happy_listing_form_values($entry);
        $pending = repo_pending_edit_for_owner($pdo, (int) $user['id'], $slug);
        $values = array_merge($current, $pending['changes'] ?? []);
        $err = null;
        if ($method === 'POST') {
            require_csrf_or_400();
            $values = happy_listing_posted_values($_POST);
            $changes = array_filter($values, static fn(mixed $v, string $k): bool => $v !== $current[$k], ARRAY_FILTER_USE_BOTH);
            if (!happy_rate_limit_allow($pdo, 'portal_listing_edit', 20, 600)) {
                http_response_code(429);
                $err = 'Te veel wijzigingen kort achter elkaar. Probeer het later opnieuw.';
            } else {
                $err = happy_listing_values_error($values)
                    ?? ($changes === [] ? 'Je hebt niets gewijzigd ten opzichte van de vermelding op de site.' : null);
            }
            if ($err === null) {
                repo_create_listing_edit($pdo, (int) $user['id'], $slug, $changes);
                happy_flash_set('status', 'Bedankt! De redactie beoordeelt je wijziging voordat die op de site verschijnt.');
                happy_redirect('/portal');
            }
        }
        render_layout('Vermelding bewerken', view_listing_edit_form($entry, $values, $err, $pending !== null), ['noindex' => true]);
        exit;
    }

    if (preg_match('#^/portal/plek/([a-z0-9-]+)/fotos$#i', $path, $m) && ($method === 'GET' || $method === 'POST')) {
        require_portal_enabled($cfg);
        $slug = strtolower($m[1]);
        $user = require_auth('/portal/plek/' . $slug . '/fotos');
        require_confirmed_email($pdo, $user);
        $entry = happy_photos_available($pdo) ? repo_owned_entry($pdo, (int) $user['id'], $slug) : null;
        if ($entry === null) {
            send_404();
        }
        $err = null;
        $altText = '';
        // PHP drops the whole form, security token included, when it is larger than post_max_size.
        if ($method === 'POST' && $_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            http_response_code(413);
            $err = 'Deze foto is te groot. De grens is ' . happy_photo_max_label() . '.';
        } elseif ($method === 'POST') {
            require_csrf_or_400();
            $altText = is_string($_POST['altText'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $_POST['altText'])) : '';
            $photo = null;
            if (!happy_rate_limit_allow($pdo, 'portal_photo', 20, 600)) {
                http_response_code(429);
                $err = 'Te veel foto\'s kort achter elkaar. Probeer het later opnieuw.';
            } elseif (mb_strlen($altText, 'UTF-8') < 5 || mb_strlen($altText, 'UTF-8') > 160) {
                $err = 'Beschrijf in 5 tot 160 tekens wat er op de foto te zien is.';
            } elseif (($_POST['consent'] ?? '') !== '1') {
                $err = 'Bevestig dat je de foto mag gebruiken.';
            } else {
                $photo = happy_photo_from_upload($_FILES['photo'] ?? null);
                if (is_string($photo)) {
                    $err = $photo;
                } elseif (!repo_add_photo($pdo, (int) $user['id'], $slug, $altText, $photo)) {
                    $err = 'Je hebt het maximum van ' . HAPPY_PHOTO_MAX_PER_LISTING . ' foto\'s bereikt. Verwijder eerst een foto.';
                }
            }
            if ($err === null) {
                happy_flash_set('status', 'Bedankt! De redactie bekijkt je foto voordat die op de site verschijnt.');
                happy_redirect('/portal/plek/' . $slug . '/fotos');
            }
        }
        render_layout("Foto's", view_portal_photos($entry, repo_owner_photos($pdo, (int) $user['id'], $slug), $altText, happy_flash_get('status'), $err), ['noindex' => true]);
        exit;
    }

    if (preg_match('#^/portal/foto/(\d{1,9})/verwijderen$#', $path, $m) && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal');
        require_csrf_or_400();
        if (happy_schema_has($pdo, '22_listing_photos') && repo_delete_photo($pdo, (int) $user['id'], (int) $m[1])) {
            happy_flash_set('status', 'De foto is verwijderd.');
        }
        $slug = is_string($_POST['slug'] ?? null) && preg_match('/^[a-z0-9-]+$/', $_POST['slug']) ? $_POST['slug'] : null;
        happy_redirect($slug === null ? '/portal' : '/portal/plek/' . $slug . '/fotos');
    }

    if (preg_match('#^/portal/wijziging/(\d+)/intrekken$#', $path, $m) && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal');
        require_csrf_or_400();
        if (happy_schema_has($pdo, '17_listing_edits') && repo_withdraw_listing_edit($pdo, (int) $m[1], (int) $user['id'])) {
            happy_flash_set('status', 'Je wijziging is ingetrokken.');
        }
        happy_redirect('/portal');
    }

    if (preg_match('#^/portal/claim/([a-z0-9-]+)$#i', $path, $m)) {
        require_portal_enabled($cfg);
        $slug = strtolower($m[1]);
        $user = require_auth('/portal/claim/' . $slug);
        require_confirmed_email($pdo, $user);
        $entry = repo_find_entry_by_slug($pdo, $slug);
        if ($entry === null) {
            send_404();
        }
        if ($method === 'GET') {
            render_layout('Claim of wijziging', view_portal_claim($entry, [], null), ['noindex' => true]);
            exit;
        }
        if ($method === 'POST') {
            require_csrf_or_400();
            $input = [
                'claimantRole' => trim((string) ($_POST['claimantRole'] ?? '')),
                'proposedChanges' => trim((string) ($_POST['proposedChanges'] ?? '')),
            ];
            if (mb_strlen($input['claimantRole'], 'UTF-8') < 2 || mb_strlen($input['claimantRole'], 'UTF-8') > 80) {
                render_layout('Claim of wijziging', view_portal_claim($entry, $input, 'Geef je rol op (2 tot 80 tekens).'), ['noindex' => true]);
                exit;
            }
            if (mb_strlen($input['proposedChanges'], 'UTF-8') < 15 || mb_strlen($input['proposedChanges'], 'UTF-8') > 800) {
                render_layout('Claim of wijziging', view_portal_claim($entry, $input, 'Beschrijf de gewenste wijziging (min. 15 tekens).'), ['noindex' => true]);
                exit;
            }
            if (!happy_rate_limit_allow($pdo, 'portal_claim', 10, 600)) {
                http_response_code(429);
                render_layout('Claim of wijziging', view_portal_claim($entry, $input, 'Te veel verzoeken kort achter elkaar. Probeer het later opnieuw.'), ['noindex' => true]);
                exit;
            }
            repo_create_claim($pdo, (int) $user['id'], $slug, $input['claimantRole'], $input['proposedChanges']);
            happy_flash_set('status', 'Je claim / wijzigingsverzoek is ontvangen en wordt beoordeeld.');
            happy_redirect('/portal');
        }
    }

    if (preg_match('#^/portal/aanmelding/(\d+)/intrekken$#', $path, $m) && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal');
        require_csrf_or_400();
        if (repo_withdraw_submission($pdo, (int) $m[1], (int) $user['id'])) {
            happy_flash_set('status', 'Aanmelding is ingetrokken.');
        }
        happy_redirect('/portal');
    }

    if (preg_match('#^/portal/claim/(\d+)/intrekken$#', $path, $m) && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal');
        require_csrf_or_400();
        if (repo_withdraw_claim($pdo, (int) $m[1], (int) $user['id'])) {
            happy_flash_set('status', 'Wijzigingsverzoek is ingetrokken.');
        }
        happy_redirect('/portal');
    }

    // 10b. Portal Event Submission (/portal/agenda/nieuw)
    if ($path === '/portal/agenda/nieuw') {
        require_portal_enabled($cfg);
        $user = require_auth('/portal/agenda/nieuw');
        require_confirmed_email($pdo, $user);
        if ($method === 'GET') {
            render_layout(t('events_submit_cta'), view_event_submit_form('/portal/agenda/nieuw', false, [], null), ['noindex' => true]);
            exit;
        }
        if ($method === 'POST') {
            require_csrf_or_400();
            [$input, $columns, $err] = happy_event_input($pdo, $_POST);
            if (!happy_rate_limit_allow($pdo, 'portal_event_submit', 10, 600)) {
                http_response_code(429);
                $err = 'Te veel aanmeldingen. Probeer het later opnieuw.';
            }
            if ($err !== null) {
                render_layout(t('events_submit_cta'), view_event_submit_form('/portal/agenda/nieuw', false, $input, $err), ['noindex' => true]);
                exit;
            }
            repo_create_event($pdo, (int) $user['id'], $columns, 'pending');
            happy_flash_set('status', 'Bedankt! Je activiteit staat in de wachtrij voor redactionele goedkeuring.');
            happy_redirect('/portal');
        }
    }

    // 10z. S1 (G06): administrators need two-step login before any /admin page opens
    if (str_starts_with($path, '/admin')) {
        $adminUser = happy_current_user();
        if ($adminUser !== null && $adminUser['role'] === 'admin' && $adminUser['totp_secret'] === null && happy_two_factor_available($pdo)) {
            happy_redirect('/account/tweestaps');
        }
    }

    // 11. R3 Admin Moderation (Admin role strictly required)
    if (str_starts_with($path, '/admin/moderatie')) {
        require_portal_enabled($cfg);
        $user = require_auth('/admin/moderatie');
        if ($user['role'] !== 'admin') {
            send_403();
        }

        if ($path === '/admin/moderatie' && $method === 'GET') {
            $pendingSubs = repo_pending_submissions($pdo);
            $pendingClaims = repo_pending_claims($pdo);
            $pendingTips = repo_pending_correction_tips($pdo);
            $audit = repo_recent_audit_events($pdo, 30);
            render_layout('Redactionele moderatie', view_admin_moderation($pendingSubs, $pendingClaims, $pendingTips, $audit, happy_flash_get('status'), repo_listing_edits($pdo, null), repo_moderation_photos($pdo)), ['noindex' => true]);
            exit;
        }

        if (preg_match('#^/admin/moderatie/aanmelding/(\d+)/goedkeuren$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $note = mb_substr(trim((string) ($_POST['moderatorNote'] ?? '')), 0, 400, 'UTF-8');
            $slug = repo_approve_submission($pdo, (int) $m[1], (int) $user['id'], $note);
            if ($slug !== null) {
                happy_mail_decision($pdo, 'submission', (int) $m[1], true);
                happy_map_locate_missing($pdo);
                happy_flash_set('status', 'Aanmelding goedgekeurd en direct gepubliceerd op /ontdek/' . $slug);
            }
            happy_redirect('/admin/moderatie');
        }

        if (preg_match('#^/admin/moderatie/aanmelding/(\d+)/afwijzen$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $note = mb_substr(trim((string) ($_POST['moderatorNote'] ?? '')), 0, 400, 'UTF-8');
            if (repo_reject_submission($pdo, (int) $m[1], (int) $user['id'], $note)) {
                happy_mail_decision($pdo, 'submission', (int) $m[1], false);
                happy_flash_set('status', 'Aanmelding afgewezen.');
            }
            happy_redirect('/admin/moderatie');
        }

        if (preg_match('#^/admin/moderatie/claim/(\d+)/(goedkeuren|verwerkt|afwijzen)$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $note = mb_substr(trim((string) ($_POST['moderatorNote'] ?? '')), 0, 400, 'UTF-8');
            $decision = $m[2] === 'afwijzen' ? 'rejected' : 'approved';
            if (repo_decide_claim($pdo, (int) $m[1], (int) $user['id'], $decision, $note, $m[2] === 'goedkeuren', ($_POST['replaceOwner'] ?? '') === '1')) {
                happy_mail_decision($pdo, 'claim', (int) $m[1], $decision === 'approved');
                happy_flash_set('status', ['goedkeuren' => 'Claim goedgekeurd.', 'verwerkt' => 'Verzoek verwerkt. De eigenaar is niet gewijzigd.', 'afwijzen' => 'Claim afgewezen.'][$m[2]]);
            } else {
                happy_flash_set('status', 'Niet uitgevoerd: het verzoek is al behandeld, of deze plek heeft al een andere eigenaar. Vink dan eerst aan dat je die wilt vervangen.');
            }
            happy_redirect('/admin/moderatie');
        }

        if (preg_match('#^/admin/moderatie/wijziging/(\d+)/(goedkeuren|afwijzen)$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $note = mb_substr(trim((string) ($_POST['moderatorNote'] ?? '')), 0, 400, 'UTF-8');
            $approve = $m[2] === 'goedkeuren';
            if (happy_schema_has($pdo, '17_listing_edits') && repo_decide_listing_edit($pdo, (int) $m[1], (int) $user['id'], $approve, $note)) {
                happy_mail_decision($pdo, 'edit', (int) $m[1], $approve);
                if ($approve) {
                    happy_map_locate_missing($pdo);
                }
                happy_flash_set('status', $approve ? 'Wijziging goedgekeurd en doorgevoerd.' : 'Wijziging afgewezen.');
            } else {
                happy_flash_set('status', 'Deze wijziging is ingetrokken, vervangen of al beoordeeld, of de indiener is geen eigenaar meer.');
            }
            happy_redirect('/admin/moderatie');
        }

        if (preg_match('#^/admin/moderatie/foto/(\d{1,9})/(goedkeuren|afwijzen)$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $note = mb_substr(trim((string) ($_POST['moderatorNote'] ?? '')), 0, 400, 'UTF-8');
            $approve = $m[2] === 'goedkeuren';
            if (happy_schema_has($pdo, '22_listing_photos') && repo_decide_photo($pdo, (int) $m[1], (int) $user['id'], $approve, $note)) {
                happy_mail_decision($pdo, 'photo', (int) $m[1], $approve);
                happy_flash_set('status', $approve ? 'Foto goedgekeurd. Hij staat nu op de site.' : 'Foto afgewezen en gewist.');
            } else {
                happy_flash_set('status', 'Deze foto is verwijderd of al beoordeeld, of de indiener is geen eigenaar meer.');
            }
            happy_redirect('/admin/moderatie');
        }

        if (preg_match('#^/admin/moderatie/tip/(\d+)/(verwerkt|afwijzen)$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $note = mb_substr(trim((string) ($_POST['moderatorNote'] ?? '')), 0, 400, 'UTF-8');
            $decision = $m[2] === 'verwerkt' ? 'resolved' : 'dismissed';
            if (repo_decide_correction_tip($pdo, (int) $m[1], (int) $user['id'], $decision, $note)) {
                happy_flash_set('status', $decision === 'resolved' ? 'Correctietip gemarkeerd als verwerkt.' : 'Correctietip afgewezen.');
            }
            happy_redirect('/admin/moderatie');
        }
    }

    // 12. R3+ Admin Listing Management (strictly Admin role)
    if (str_starts_with($path, '/admin/plekken')) {
        require_portal_enabled($cfg);
        $user = require_auth($path);
        if ($user['role'] !== 'admin') {
            send_403();
        }

        if ($path === '/admin/plekken' && $method === 'GET') {
            $rawQ = isset($_GET['q']) ? trim((string) $_GET['q']) : null;
            $q = ($rawQ !== null && $rawQ !== '') ? mb_substr($rawQ, 0, 100, 'UTF-8') : null;
            $rawVis = strtolower(trim((string) ($_GET['status'] ?? 'all')));
            $vis = in_array($rawVis, ['all', 'published', 'hidden'], true) ? $rawVis : 'all';
            $entries = repo_admin_list_entries($pdo, $q, $vis);
            render_layout('Beheer plekken', view_admin_entries($entries, $q, $vis, happy_flash_get('status')), ['noindex' => true]);
            exit;
        }

        if ($path === '/admin/plekken/nieuw') {
            if ($method === 'GET') {
                render_layout('Nieuwe plek toevoegen', view_admin_entry_form(null, ['isPublished' => true], null), ['noindex' => true]);
                exit;
            }
            if ($method === 'POST') {
                require_csrf_or_400();
                $input = [
                    'title' => trim((string) ($_POST['title'] ?? '')),
                    'category' => strtolower(trim((string) ($_POST['category'] ?? ''))),
                    'district' => trim((string) ($_POST['district'] ?? '')),
                    'description' => trim((string) ($_POST['description'] ?? '')),
                    'titleEn' => trim((string) ($_POST['titleEn'] ?? '')),
                    'descriptionEn' => trim((string) ($_POST['descriptionEn'] ?? '')),
                    'officialDomain' => strtolower(trim((string) ($_POST['officialDomain'] ?? ''))),
                    'streetAddress' => mb_substr(trim((string) ($_POST['streetAddress'] ?? '')), 0, 160, 'UTF-8'),
                    'postalCode' => mb_substr(strtoupper(trim((string) ($_POST['postalCode'] ?? ''))), 0, 16, 'UTF-8'),
                    'openingHoursNote' => mb_substr(trim((string) ($_POST['openingHoursNote'] ?? '')), 0, 220, 'UTF-8'),
                    'openingHoursNoteEn' => mb_substr(trim((string) ($_POST['openingHoursNoteEn'] ?? '')), 0, 220, 'UTF-8'),
                    'isFreeEntry' => isset($_POST['isFreeEntry']),
                    'isFamilyFriendly' => isset($_POST['isFamilyFriendly']),
                    'isWheelchairAccessible' => isset($_POST['isWheelchairAccessible']),
                    'partnerTier' => strtolower(trim((string) ($_POST['partnerTier'] ?? 'free'))),
                    'partnerUntil' => trim((string) ($_POST['partnerUntil'] ?? '')),
                    'partnerTagline' => mb_substr(trim((string) ($_POST['partnerTagline'] ?? '')), 0, 180, 'UTF-8'),
                    'partnerTaglineEn' => mb_substr(trim((string) ($_POST['partnerTaglineEn'] ?? '')), 0, 180, 'UTF-8'),
                    'partnerCtaLabel' => mb_substr(trim((string) ($_POST['partnerCtaLabel'] ?? '')), 0, 60, 'UTF-8'),
                    'isPublished' => isset($_POST['isPublished']),
                ];
                $err = null;
                $domain = null;
                if (mb_strlen($input['title'], 'UTF-8') < 3 || mb_strlen($input['title'], 'UTF-8') > 180) {
                    $err = 'Geef een geldige titel op (3 tot 180 tekens).';
                } elseif (!array_key_exists($input['category'], happy_valid_categories())) {
                    $err = 'Kies een geldige categorie.';
                } elseif (!in_array($input['district'], happy_valid_districts(), true)) {
                    $err = 'Kies een geldig stadsdeel.';
                } elseif (mb_strlen($input['description'], 'UTF-8') < 20 || mb_strlen($input['description'], 'UTF-8') > 800) {
                    $err = 'Geef een beschrijving op van 20 tot 800 tekens.';
                } elseif ($input['titleEn'] !== '' && mb_strlen($input['titleEn'], 'UTF-8') > 180) {
                    $err = 'Engelse titel mag maximaal 180 tekens zijn.';
                } elseif ($input['descriptionEn'] !== '' && mb_strlen($input['descriptionEn'], 'UTF-8') > 800) {
                    $err = 'Engelse beschrijving mag maximaal 800 tekens zijn.';
                } elseif ($input['officialDomain'] !== '') {
                    $cleanDom = preg_replace('#^https?://#i', '', $input['officialDomain']) ?? '';
                    $cleanDom = rtrim(explode('/', $cleanDom)[0], '.');
                    if (!happy_is_valid_public_domain($cleanDom)) {
                        $err = 'Vul alleen een geldige domeinnaam in (bijv. almere.nl).';
                    } else {
                        $domain = $cleanDom;
                    }
                }
                if ($err !== null) {
                    render_layout('Nieuwe plek toevoegen', view_admin_entry_form(null, $input, $err), ['noindex' => true]);
                    exit;
                }
                $slug = repo_admin_create_entry(
                    $pdo,
                    (int) $user['id'],
                    $input['title'],
                    $input['category'],
                    $input['district'],
                    $input['description'],
                    $domain,
                    $input['isPublished'],
                    $input['titleEn'],
                    $input['descriptionEn'],
                    $input
                );
                happy_map_locate_missing($pdo);
                happy_flash_set('status', 'Nieuwe plek opgeslagen (/ontdek/' . $slug . ').');
                happy_redirect('/admin/plekken');
            }
        }

        if (preg_match('#^/admin/plekken/(\d+)/bewerken$#', $path, $m)) {
            $entryId = (int) $m[1];
            $existing = repo_admin_find_entry($pdo, $entryId);
            if ($existing === null) {
                send_404();
            }
            if ($method === 'GET') {
                $src = happy_extract_source($existing['description'] ?? '');
                $srcEn = happy_extract_source($existing['description_en'] ?? '');
                $prefill = [
                    'title' => $existing['title'],
                    'category' => $existing['category'],
                    'district' => $existing['district'],
                    'description' => $src['clean'],
                    'titleEn' => $existing['title_en'] ?? '',
                    'descriptionEn' => $srcEn['clean'],
                    'officialDomain' => $src['domain'] ?? ($srcEn['domain'] ?? ''),
                    'streetAddress' => $existing['street_address'] ?? '',
                    'postalCode' => $existing['postal_code'] ?? '',
                    'openingHoursNote' => $existing['opening_hours_note'] ?? '',
                    'openingHoursNoteEn' => $existing['opening_hours_note_en'] ?? '',
                    'isFreeEntry' => ((int) ($existing['is_free_entry'] ?? 0)) === 1,
                    'isFamilyFriendly' => ((int) ($existing['is_family_friendly'] ?? 0)) === 1,
                    'isWheelchairAccessible' => ((int) ($existing['is_wheelchair_accessible'] ?? 0)) === 1,
                    'partnerTier' => (string) ($existing['partner_tier'] ?? 'free'),
                    'partnerUntil' => (string) ($existing['partner_until'] ?? ''),
                    'partnerTagline' => (string) ($existing['partner_tagline'] ?? ''),
                    'partnerTaglineEn' => (string) ($existing['partner_tagline_en'] ?? ''),
                    'partnerCtaLabel' => (string) ($existing['partner_cta_label'] ?? ''),
                    'guideTags' => repo_entry_tags($pdo, (string) $existing['slug']),
                    'isPublished' => ((int) $existing['is_published']) === 1,
                    'ownerUserId' => $existing['owner_user_id'] ?? null,
                    'ownerVerifiedAt' => $existing['owner_verified_at'] ?? null,
                ];
                render_layout('Vermelding bewerken', view_admin_entry_form($entryId, $prefill, null), ['noindex' => true]);
                exit;
            }
            if ($method === 'POST') {
                require_csrf_or_400();
                $input = [
                    'title' => trim((string) ($_POST['title'] ?? '')),
                    'category' => strtolower(trim((string) ($_POST['category'] ?? ''))),
                    'district' => trim((string) ($_POST['district'] ?? '')),
                    'description' => trim((string) ($_POST['description'] ?? '')),
                    'titleEn' => trim((string) ($_POST['titleEn'] ?? '')),
                    'descriptionEn' => trim((string) ($_POST['descriptionEn'] ?? '')),
                    'officialDomain' => strtolower(trim((string) ($_POST['officialDomain'] ?? ''))),
                    'streetAddress' => mb_substr(trim((string) ($_POST['streetAddress'] ?? '')), 0, 160, 'UTF-8'),
                    'postalCode' => mb_substr(strtoupper(trim((string) ($_POST['postalCode'] ?? ''))), 0, 16, 'UTF-8'),
                    'openingHoursNote' => mb_substr(trim((string) ($_POST['openingHoursNote'] ?? '')), 0, 220, 'UTF-8'),
                    'openingHoursNoteEn' => mb_substr(trim((string) ($_POST['openingHoursNoteEn'] ?? '')), 0, 220, 'UTF-8'),
                    'isFreeEntry' => isset($_POST['isFreeEntry']),
                    'isFamilyFriendly' => isset($_POST['isFamilyFriendly']),
                    'isWheelchairAccessible' => isset($_POST['isWheelchairAccessible']),
                    'partnerTier' => strtolower(trim((string) ($_POST['partnerTier'] ?? 'free'))),
                    'partnerUntil' => trim((string) ($_POST['partnerUntil'] ?? '')),
                    'partnerTagline' => mb_substr(trim((string) ($_POST['partnerTagline'] ?? '')), 0, 180, 'UTF-8'),
                    'partnerTaglineEn' => mb_substr(trim((string) ($_POST['partnerTaglineEn'] ?? '')), 0, 180, 'UTF-8'),
                    'partnerCtaLabel' => mb_substr(trim((string) ($_POST['partnerCtaLabel'] ?? '')), 0, 60, 'UTF-8'),
                    'isPublished' => isset($_POST['isPublished']),
                ];
                $err = null;
                $domain = null;
                if (mb_strlen($input['title'], 'UTF-8') < 3 || mb_strlen($input['title'], 'UTF-8') > 180) {
                    $err = 'Geef een geldige titel op (3 tot 180 tekens).';
                } elseif (!array_key_exists($input['category'], happy_valid_categories())) {
                    $err = 'Kies een geldige categorie.';
                } elseif (!in_array($input['district'], happy_valid_districts(), true)) {
                    $err = 'Kies een geldig stadsdeel.';
                } elseif (mb_strlen($input['description'], 'UTF-8') < 20 || mb_strlen($input['description'], 'UTF-8') > 800) {
                    $err = 'Geef een beschrijving op van 20 tot 800 tekens.';
                } elseif ($input['titleEn'] !== '' && mb_strlen($input['titleEn'], 'UTF-8') > 180) {
                    $err = 'Engelse titel mag maximaal 180 tekens zijn.';
                } elseif ($input['descriptionEn'] !== '' && mb_strlen($input['descriptionEn'], 'UTF-8') > 800) {
                    $err = 'Engelse beschrijving mag maximaal 800 tekens zijn.';
                } elseif ($input['officialDomain'] !== '') {
                    $cleanDom = preg_replace('#^https?://#i', '', $input['officialDomain']) ?? '';
                    $cleanDom = rtrim(explode('/', $cleanDom)[0], '.');
                    if (!happy_is_valid_public_domain($cleanDom)) {
                        $err = 'Vul alleen een geldige domeinnaam in (bijv. almere.nl).';
                    } else {
                        $domain = $cleanDom;
                    }
                }
                if ($err !== null) {
                    render_layout('Vermelding bewerken', view_admin_entry_form($entryId, $input, $err), ['noindex' => true]);
                    exit;
                }
                repo_admin_update_entry(
                    $pdo,
                    (int) $user['id'],
                    $entryId,
                    $input['title'],
                    $input['category'],
                    $input['district'],
                    $input['description'],
                    $domain,
                    $input['isPublished'],
                    $input['titleEn'],
                    $input['descriptionEn'],
                    $input
                );
                $rawTags = isset($_POST['guideTags']) && is_array($_POST['guideTags']) ? $_POST['guideTags'] : [];
                repo_set_entry_tags($pdo, (string) $existing['slug'], $rawTags);
                happy_map_locate_missing($pdo);
                happy_flash_set('status', 'Wijzigingen voor "' . $input['title'] . '" zijn opgeslagen.');
                happy_redirect('/admin/plekken');
            }
        }

        if (preg_match('#^/admin/plekken/(\d+)/zichtbaarheid$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $newState = repo_admin_toggle_published($pdo, (int) $user['id'], (int) $m[1]);
            if ($newState !== null) {
                happy_flash_set('status', $newState ? 'Vermelding staat weer live op HappyAlmere.' : 'Vermelding is verborgen (niet meer zichtbaar in gids of sitemap).');
            }
            happy_redirect('/admin/plekken');
        }

        if (preg_match('#^/admin/plekken/(\d+)/eigenaar-loskoppelen$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            if (repo_admin_unlink_owner($pdo, (int) $user['id'], (int) $m[1])) {
                happy_flash_set('status', 'Geverifieerde eigenaar is losgekoppeld van deze vermelding.');
            }
            happy_redirect('/admin/plekken');
        }
    }

    // 13. Admin Events Management (/admin/agenda — strictly Admin role)
    if (str_starts_with($path, '/admin/agenda')) {
        require_portal_enabled($cfg);
        $user = require_auth($path);
        if ($user['role'] !== 'admin') {
            send_403();
        }

        if ($path === '/admin/agenda' && $method === 'GET') {
            $events = repo_admin_list_events($pdo);
            render_layout('Beheer agenda', view_admin_events($events, happy_flash_get('status')), ['noindex' => true]);
            exit;
        }

        if ($path === '/admin/agenda/nieuw') {
            if ($method === 'GET') {
                render_layout('Activiteit toevoegen', view_event_submit_form('/admin/agenda/nieuw', true, [], null), ['noindex' => true]);
                exit;
            }
            if ($method === 'POST') {
                require_csrf_or_400();
                [$input, $columns, $err] = happy_event_input($pdo, $_POST);
                if ($err !== null) {
                    render_layout('Activiteit toevoegen', view_event_submit_form('/admin/agenda/nieuw', true, $input, $err), ['noindex' => true]);
                    exit;
                }
                $evSlug = repo_create_event($pdo, (int) $user['id'], $columns, 'approved');
                happy_flash_set('status', 'Activiteit direct gepubliceerd op /agenda/' . $evSlug);
                happy_redirect('/admin/agenda');
            }
        }

        if (preg_match('#^/admin/agenda/(\d+)/bewerken$#', $path, $m) && ($method === 'GET' || $method === 'POST')) {
            $event = repo_find_event($pdo, (int) $m[1]);
            if ($event === null) {
                send_404();
            }
            $input = happy_event_form_values($event);
            $err = null;
            if ($method === 'POST') {
                require_csrf_or_400();
                [$input, $columns, $err] = happy_event_input($pdo, $_POST);
                if ($err === null) {
                    repo_admin_update_event($pdo, (int) $user['id'], (int) $event['id'], $columns);
                    happy_flash_set('status', 'Activiteit "' . $columns['title'] . '" is opgeslagen.');
                    happy_redirect('/admin/agenda');
                }
            }
            render_layout('Activiteit bewerken', view_event_submit_form($path, true, $input, $err, $event), ['noindex' => true]);
            exit;
        }

        if (preg_match('#^/admin/agenda/(\d+)/status$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $newStatus = strtolower(trim((string) ($_POST['newStatus'] ?? '')));
            $reason = mb_substr(trim((string) ($_POST['moderatorNote'] ?? '')), 0, 400, 'UTF-8');
            if (repo_admin_set_event_status($pdo, (int) $user['id'], (int) $m[1], $newStatus, $reason)) {
                if ($newStatus !== 'hidden') {
                    happy_mail_decision($pdo, 'event', (int) $m[1], $newStatus === 'approved');
                }
                happy_flash_set('status', 'Status bijgewerkt naar: ' . happy_status_label($newStatus));
            }
            happy_redirect('/admin/agenda');
        }
    }

    // 13b. Admin system status: database schema versions (/admin/systeem — strictly Admin role)
    if ($path === '/admin/systeem' && $method === 'GET') {
        require_portal_enabled($cfg);
        $user = require_auth('/admin/systeem');
        if ($user['role'] !== 'admin') {
            send_403();
        }
        render_layout('Systeemstatus', view_admin_system(happy_expected_schema_versions(), repo_applied_schema_versions($pdo), happy_mail_enabled(), happy_flash_get('status'), happy_flash_get('error'), happy_map_status($pdo), happy_photos_available($pdo)), ['noindex' => true]);
        exit;
    }

    if ($path === '/admin/systeem/kaart' && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/admin/systeem');
        if ($user['role'] !== 'admin') {
            send_403();
        }
        require_csrf_or_400();
        $located = happy_map_locate_missing($pdo);
        if ($located['failed']) {
            happy_flash_set('error', 'De adressendienst van PDOK gaf geen antwoord. Probeer het later opnieuw.');
        }
        if (!$located['failed'] || $located['found'] + $located['unknown'] > 0) {
            happy_flash_set('status', $located['found'] . ' adres(sen) op de kaart gezet, ' . $located['unknown'] . ' adres(sen) niet gevonden.');
        }
        happy_redirect('/admin/systeem');
    }

    if ($path === '/admin/systeem/testmail' && $method === 'POST') {
        require_portal_enabled($cfg);
        $user = require_auth('/admin/systeem');
        if ($user['role'] !== 'admin') {
            send_403();
        }
        require_csrf_or_400();
        if (happy_mail_send((string) $user['email'], 'Testmail van HappyAlmere', "Hallo,\n\nDit is een testmail. De e-mailinstellingen van HappyAlmere werken.\n")) {
            happy_flash_set('status', 'De mailserver heeft de testmail geaccepteerd. Controleer je inbox en de map met ongewenste e-mail.');
        } else {
            happy_flash_set('error', 'De testmail kon niet worden verstuurd. De reden staat in het PHP-foutenlogboek, op de regel met "mail not sent".');
        }
        happy_redirect('/admin/systeem');
    }

    // 14. Admin Privacy-First Cookieless Insights (/admin/statistieken — strictly Admin role)
    if ($path === '/admin/statistieken' && $method === 'GET') {
        require_portal_enabled($cfg);
        $user = require_auth('/admin/statistieken');
        if ($user['role'] !== 'admin') {
            send_403();
        }
        $rawDays = isset($_GET['days']) ? (int) $_GET['days'] : 30;
        $days = in_array($rawDays, [7, 30, 90], true) ? $rawDays : 30;
        $summary = repo_admin_insights_summary($pdo, $days);
        render_layout('Cookieless statistieken', view_admin_insights($summary), ['noindex' => true]);
        exit;
    }

    // 15. R4 Admin Local Partner Manager (/admin/partners — strictly Admin role)
    if (str_starts_with($path, '/admin/partners')) {
        require_portal_enabled($cfg);
        $user = require_auth($path);
        if ($user['role'] !== 'admin') {
            send_403();
        }

        if ($path === '/admin/partners' && $method === 'GET') {
            $orders = repo_admin_list_partner_orders($pdo);
            render_layout('Beheer lokale partners', view_admin_partners($orders, happy_flash_get('status'), repo_invoices_by_order($pdo, $orders), happy_invoices_enabled($pdo), repo_partner_payment_alerts($pdo)), ['noindex' => true]);
            exit;
        }

        if (preg_match('#^/admin/partners/(\d+)/activeren$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            if (repo_admin_activate_partner_order($pdo, (int) $m[1], (int) $user['id'])) {
                happy_issue_invoice_safely($pdo, (int) $m[1], 'invoice');
                happy_flash_set('status', 'Partnerpakket gemarkeerd als betaald en direct geactiveerd op HappyAlmere.');
            } else {
                $order = $pdo->prepare('SELECT * FROM partner_orders WHERE id = ?');
                $order->execute([(int) $m[1]]);
                $order = $order->fetch();
                happy_flash_set('status', 'Niet geactiveerd: ' . (($order ? repo_partner_activation_problem($pdo, $order) : null) ?? 'deze bestelling bestaat niet.'));
            }
            happy_redirect('/admin/partners');
        }

        if (preg_match('#^/admin/partners/factuur/(\d+)\.pdf$#', $path, $m) && $method === 'GET') {
            $invoice = repo_invoice_data($pdo, (int) $m[1], null);
            if ($invoice === null) {
                send_404();
            }
            happy_send_invoice_pdf($invoice);
        }

        // Before payment (bank transfer), or when issuing after payment or cancellation failed.
        if (preg_match('#^/admin/partners/(\d+)/(factuur|creditfactuur)$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            $number = happy_issue_invoice($pdo, (int) $m[1], $m[2] === 'factuur' ? 'invoice' : 'credit');
            happy_flash_set('status', $number !== null ? 'Klaar: ' . $m[2] . ' ' . $number . '.' : 'Er kon geen ' . $m[2] . ' worden gemaakt voor deze bestelling.');
            happy_redirect('/admin/partners');
        }

        if (preg_match('#^/admin/partners/(\d+)/annuleren$#', $path, $m) && $method === 'POST') {
            require_csrf_or_400();
            if (repo_admin_cancel_partner_order($pdo, (int) $m[1], (int) $user['id'])) {
                happy_issue_invoice_safely($pdo, (int) $m[1], 'credit');
                happy_flash_set('status', 'Partnerpakket is geannuleerd (en de partnerstatus is bijgewerkt).');
            }
            happy_redirect('/admin/partners');
        }
    }

    // 16. Optional Mollie / iDEAL Webhook (fail-closed 503 when mollie_api_key is unset)
    if ($path === '/webhooks/mollie' && $method === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        if (!happy_mollie_enabled()) {
            http_response_code(503);
            echo json_encode(['status' => 'disabled', 'message' => 'Mollie webhook not configured']);
            exit;
        }
        $paymentId = trim((string) ($_POST['id'] ?? ''));
        if (!preg_match('/^tr_[A-Za-z0-9]{6,40}$/', $paymentId)) {
            http_response_code(400);
            echo json_encode(['status' => 'invalid_payment_id']);
            exit;
        }
        try {
            $result = happy_mollie_handle_webhook($pdo, $paymentId);
        } catch (Throwable $e) {
            // Answer non-200 so Mollie retries the webhook later.
            error_log('[happyalmere] Mollie webhook ' . $paymentId . ': ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['status' => 'retry']);
            exit;
        }
        http_response_code(200);
        echo json_encode(['status' => $result === 'ignored' ? 'ignored' : 'ok']);
        exit;
    }

    send_404();
} catch (Throwable $e) {
    // F4: never swallow an error silently. Log a correlation id, the request
    // line and the exception (class, message, file:line), but no request body,
    // e-mail address or session data, so the log stays free of personal data.
    error_log(sprintf(
        '[happyalmere][%s] %s %s: %s: %s at %s:%d',
        bin2hex(random_bytes(4)),
        $method ?? '-',
        $path ?? '-',
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));
    http_response_code(500);
    happy_send_security_headers(false, true);
    render_layout(
        'Tijdelijk niet beschikbaar',
        '<section class="wrap section"><div class="not-found-card"><p class="eyebrow page-eyebrow">500 · Technische melding</p><h1>Even geduld</h1><p class="muted">HappyAlmere kan op dit moment geen verbinding maken met de database. Probeer het zo meteen opnieuw.</p><div class="page-actions"><a class="button" href="/">Opnieuw proberen</a></div></div></section>',
        ['noindex' => true]
    );
    exit;
}
