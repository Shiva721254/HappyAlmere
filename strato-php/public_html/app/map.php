<?php
declare(strict_types=1);

/**
 * Map of Almere, drawn by our own server as SVG: no JavaScript, no map provider, so no visitor data
 * leaves the site. The background is made from open government data by tools/build-map-background.py.
 *
 * Map coordinates: 1 unit is 10 metres, (0,0) is the north-west corner.
 * discovery_entries.location_key holds the address the coordinates belong to. When the address changes,
 * the key no longer matches and the old point disappears until the new address has been looked up.
 */
const HAPPY_MAP_WEST = 5.06;
const HAPPY_MAP_NORTH = 52.45;
const HAPPY_MAP_WIDTH = 2310;
const HAPPY_MAP_HEIGHT = 1540;
const HAPPY_MAP_MAX_ZOOM = 4;

/** @return array{0: float, 1: float} */
function happy_map_point(float $lat, float $lon): array
{
    return [round(($lon - HAPPY_MAP_WEST) * 6795.6, 1), round((HAPPY_MAP_NORTH - $lat) * 11125, 1)];
}

function happy_map_address_key(?string $street, ?string $postal): string
{
    return trim((string) $street) === '' ? '' : trim((string) $street) . '|' . str_replace(' ', '', strtoupper((string) $postal));
}

/** Published listings with their point, or null as point when the exact place is unknown. */
function repo_map_entries(PDO $pdo, ?string $category = null, ?string $slug = null): array
{
    if (!happy_schema_has($pdo, '20_map_locations')) {
        return [];
    }
    $sql = 'SELECT slug, category, title, title_en, description, description_en, district, street_address, postal_code, latitude, longitude, location_key '
        . 'FROM discovery_entries WHERE is_published = 1 AND city_slug = ?';
    $params = [happy_city_slug()];
    foreach (['category' => $category, 'slug' => $slug] as $column => $value) {
        if ($value !== null) {
            $sql .= ' AND ' . $column . ' = ?';
            $params[] = $value;
        }
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY title ASC');
    $stmt->execute($params);
    return array_map(static function (array $row): array {
        $known = $row['latitude'] !== null && $row['longitude'] !== null
            && $row['location_key'] === happy_map_address_key($row['street_address'], $row['postal_code']);
        $point = $known ? happy_map_point((float) $row['latitude'], (float) $row['longitude']) : null;
        $inside = $point !== null && $point[0] >= 0 && $point[0] <= HAPPY_MAP_WIDTH && $point[1] >= 0 && $point[1] <= HAPPY_MAP_HEIGHT;
        return ['point' => $inside ? $point : null] + happy_localized_entry($row);
    }, $stmt->fetchAll());
}

/**
 * The part of the map to show, always inside the map.
 * @return array{x: float, y: float, w: float, h: float, z: int}
 */
function happy_map_view(int $zoom, float $centerX, float $centerY): array
{
    $z = max(0, min(HAPPY_MAP_MAX_ZOOM, $zoom));
    $w = HAPPY_MAP_WIDTH / 2 ** $z;
    $h = HAPPY_MAP_HEIGHT / 2 ** $z;
    return [
        'x' => round(max(0, min(HAPPY_MAP_WIDTH - $w, $centerX - $w / 2)), 1),
        'y' => round(max(0, min(HAPPY_MAP_HEIGHT - $h, $centerY - $h / 2)), 1),
        'w' => $w,
        'h' => $h,
        'z' => $z,
    ];
}

/** The closest view that holds all points. */
function happy_map_view_around(array $points): array
{
    if ($points === []) {
        return happy_map_view(0, HAPPY_MAP_WIDTH / 2, HAPPY_MAP_HEIGHT / 2);
    }
    $xs = array_column($points, 0);
    $ys = array_column($points, 1);
    $z = HAPPY_MAP_MAX_ZOOM;
    while ($z > 0 && ((max($xs) - min($xs)) * 1.2 > HAPPY_MAP_WIDTH / 2 ** $z || (max($ys) - min($ys)) * 1.2 > HAPPY_MAP_HEIGHT / 2 ** $z)) {
        $z--;
    }
    return happy_map_view($z, (max($xs) + min($xs)) / 2, (max($ys) + min($ys)) / 2);
}

/** Joins places whose markers would overlap in this view. Each group is ['point' => ..., 'items' => [...]]. */
function happy_map_groups(array $entries, array $view): array
{
    $reach = $view['w'] * 0.05;
    $groups = [];
    foreach ($entries as $entry) {
        [$x, $y] = $entry['point'];
        foreach ($groups as &$group) {
            if (hypot($group['point'][0] - $x, $group['point'][1] - $y) < $reach) {
                $group['items'][] = $entry;
                continue 2;
            }
        }
        unset($group);
        $groups[] = ['point' => [$x, $y], 'items' => [$entry]];
    }
    unset($group);
    return $groups;
}

/** Background pictures for a view: one for the whole city, or the detailed squares that are visible. */
function happy_map_images(array $view): array
{
    $file = static fn(string $name): string => '/assets/map/' . $name . '?v=' . (int) @filemtime(__DIR__ . '/../assets/map/' . $name);
    if ($view['z'] < 3) {
        return [['href' => $file('base.svg'), 'x' => 0, 'y' => 0, 'w' => HAPPY_MAP_WIDTH, 'h' => HAPPY_MAP_HEIGHT]];
    }
    $w = HAPPY_MAP_WIDTH / 8;
    $h = HAPPY_MAP_HEIGHT / 8;
    $images = [];
    for ($col = (int) floor($view['x'] / $w); $col < 8 && $col * $w < $view['x'] + $view['w']; $col++) {
        for ($row = (int) floor($view['y'] / $h); $row < 8 && $row * $h < $view['y'] + $view['h']; $row++) {
            $images[] = ['href' => $file('d-' . $col . '-' . $row . '.svg'), 'x' => $col * $w - 0.3, 'y' => $row * $h - 0.3, 'w' => $w + 0.6, 'h' => $h + 0.6];
        }
    }
    return $images;
}

function happy_map_url(array $query): string
{
    $query = array_filter($query, static fn($v): bool => $v !== null && $v !== '');
    return happy_route_path('map') . ($query === [] ? '' : '?' . http_build_query($query));
}

/** Query values for a view: zoom level and centre. */
function happy_map_position(int $zoom, float $x, float $y): array
{
    return ['z' => max(0, min(HAPPY_MAP_MAX_ZOOM, $zoom)), 'x' => (int) round($x), 'y' => (int) round($y)];
}

/**
 * @param array $filter query values that links on the map keep
 * @param bool $links false for a picture with markers only
 */
function render_map_svg(array $entries, array $view, string $label, array $filter = [], bool $links = true): string
{
    $inView = array_values(array_filter($entries, static fn(array $en): bool => $en['point'] !== null
        && $en['point'][0] >= $view['x'] && $en['point'][0] <= $view['x'] + $view['w']
        && $en['point'][1] >= $view['y'] && $en['point'][1] <= $view['y'] + $view['h']));
    $r = round($view['w'] * 0.02, 1);
    ob_start();
    ?>
<svg class="map" xmlns="http://www.w3.org/2000/svg" viewBox="<?= $view['x'] ?> <?= $view['y'] ?> <?= $view['w'] ?> <?= $view['h'] ?>" role="<?= $links ? 'group' : 'img' ?>" aria-label="<?= e($label) ?>">
    <?php foreach (happy_map_images($view) as $img): ?>
        <image href="<?= e($img['href']) ?>" x="<?= $img['x'] ?>" y="<?= $img['y'] ?>" width="<?= $img['w'] ?>" height="<?= $img['h'] ?>" aria-hidden="true"/>
    <?php endforeach; ?>
    <?php foreach (happy_map_groups($inView, $view) as $group): ?>
        <?php
        [$x, $y] = $group['point'];
        $count = count($group['items']);
        $names = implode(', ', array_column($group['items'], 'title'));
        // At the closest zoom the list below the map tells joined places apart.
        $href = match (true) {
            $count === 1 => '/ontdek/' . rawurlencode((string) $group['items'][0]['slug']),
            $view['z'] >= HAPPY_MAP_MAX_ZOOM => happy_map_url($filter + happy_map_position($view['z'], $x, $y)) . '#kaartlijst',
            default => happy_map_url($filter + happy_map_position($view['z'] + 1, $x, $y)),
        };
        $name = $count === 1 ? $names : t('map_group', ['count' => (string) $count, 'names' => $names]);
        ?>
        <<?= $links ? 'a href="' . e($href) . '" aria-label="' . e($name) . '"' : 'g' ?> class="map-pin <?= $count === 1 ? 'is-' . e((string) $group['items'][0]['category']) : 'is-group' ?>">
            <title><?= e($name) ?></title>
            <circle cx="<?= $x ?>" cy="<?= $y ?>" r="<?= $r ?>"/>
            <?php if ($count > 1): ?>
                <text x="<?= $x ?>" y="<?= $y ?>" font-size="<?= round($r * 1.15, 1) ?>" text-anchor="middle" dominant-baseline="central"><?= $count ?></text>
            <?php else: ?>
                <circle class="map-dot" cx="<?= $x ?>" cy="<?= $y ?>" r="<?= round($r * 0.35, 1) ?>"/>
            <?php endif; ?>
        </<?= $links ? 'a' : 'g' ?>>
    <?php endforeach; ?>
</svg>
    <?php
    return (string) ob_get_clean();
}

function view_map(array $entries, array $view, ?string $category, ?string $district): string
{
    $placed = array_values(array_filter($entries, static fn(array $en): bool => $en['point'] !== null));
    $listed = $district === null ? $entries : array_values(array_filter($entries, static fn(array $en): bool => strcasecmp((string) $en['district'], $district) === 0));
    $filter = ['category' => $category, 'district' => $district];
    $cx = $view['x'] + $view['w'] / 2;
    $cy = $view['y'] + $view['h'] / 2;
    $go = static fn(int $z, float $x, float $y): string => happy_map_url($filter + happy_map_position($z, $x, $y));
    $byDistrict = [];
    foreach ($listed as $entry) {
        $byDistrict[(string) $entry['district']][] = $entry;
    }
    ksort($byDistrict);
    ob_start();
    ?>
<section class="wrap section">
    <p class="eyebrow page-eyebrow"><?= e(t('map_eyebrow')) ?></p>
    <h1><?= e(t('map_h1')) ?></h1>
    <p class="lead"><?= e(t('map_lead')) ?></p>
    <div class="categories">
        <?php foreach (happy_valid_categories() as $slug => $label): ?>
            <a class="map-key is-<?= e($slug) ?><?= $category === $slug ? ' is-active' : '' ?>" <?= $category === $slug ? 'aria-current="true"' : '' ?> href="<?= e(happy_map_url(['category' => $slug, 'district' => $district])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        <a class="<?= $category === null ? 'is-active' : '' ?>" <?= $category === null ? 'aria-current="true"' : '' ?> href="<?= e(happy_map_url(['district' => $district])) ?>"><?= e(t('cat_all')) ?></a>
    </div>
    <div class="districts" role="region" aria-label="<?= e(t('district_label')) ?>">
        <span class="districts-label"><?= e(t('district_label')) ?></span>
        <a class="<?= $district === null ? 'is-active' : '' ?>" href="<?= e(happy_map_url(['category' => $category])) ?>"><?= e(t('district_all')) ?></a>
        <?php foreach (happy_district_catalog() as $dist): ?>
            <a class="<?= $district === $dist['name'] ? 'is-active' : '' ?>" href="<?= e(happy_map_url(['category' => $category, 'district' => $dist['name']])) ?>"><?= e($dist['name']) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="map-frame">
        <?= render_map_svg($placed, $view, t('map_h1'), $filter) ?>
    </div>
    <nav class="map-controls" aria-label="<?= e(t('map_controls')) ?>">
        <?php if ($view['z'] < HAPPY_MAP_MAX_ZOOM): ?><a class="button-secondary" href="<?= e($go($view['z'] + 1, $cx, $cy)) ?>"><?= e(t('map_zoom_in')) ?></a><?php endif; ?>
        <?php if ($view['z'] > 0): ?>
            <a class="button-secondary" href="<?= e($go($view['z'] - 1, $cx, $cy)) ?>"><?= e(t('map_zoom_out')) ?></a>
            <?php foreach (['west' => [-1, 0], 'north' => [0, -1], 'south' => [0, 1], 'east' => [1, 0]] as $side => [$dx, $dy]): ?>
                <a class="button-secondary" href="<?= e($go($view['z'], $cx + $dx * $view['w'] / 2, $cy + $dy * $view['h'] / 2)) ?>"><?= e(t('map_' . $side)) ?></a>
            <?php endforeach; ?>
        <?php endif; ?>
    </nav>
    <p class="muted"><?= e(t('map_credit')) ?></p>
</section>
<section class="wrap section" id="kaartlijst">
    <h2><?= e(t('map_list_h2')) ?></h2>
    <p class="muted"><?= e(t('map_list_lead')) ?></p>
    <?php foreach ($byDistrict as $name => $items): ?>
        <h3><?= e(happy_district_display_name((string) $name)) ?></h3>
        <ul class="map-list">
            <?php foreach ($items as $item): ?>
                <li><a href="/ontdek/<?= rawurlencode((string) $item['slug']) ?>"><?= e((string) $item['title']) ?></a><?php if ($item['point'] !== null): ?>, <?= e((string) $item['street_address']) ?><?php else: ?> <span class="muted">(<?= e(t('map_no_point')) ?>)</span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
</section>
    <?php
    return (string) ob_get_clean();
}

/** Small map on a listing page; empty when the exact place is unknown. */
function view_detail_map(?array $entry): string
{
    if ($entry === null || $entry['point'] === null) {
        return '';
    }
    [$x, $y] = $entry['point'];
    return '<div class="map-frame map-small">' . render_map_svg([$entry], happy_map_view(4, $x, $y), t('map_place', ['name' => (string) $entry['title']]), [], false)
        . '</div><p class="muted"><a href="' . e(happy_map_url(happy_map_position(3, $x, $y))) . '">' . e(t('map_nearby')) . '</a> · ' . e(t('map_credit')) . '</p>';
}

/**
 * Looks up one address at PDOK (Kadaster), the official Dutch address register: free, no account.
 * Only the public address of a listing is sent. Returns [lat, lon], false when the address does not
 * exist, or null when the service did not answer.
 */
function happy_geocode(string $street, string $postal): array|false|null
{
    $postal = str_replace(' ', '', strtoupper($postal));
    if (!preg_match_all('/\d+/', $street, $numbers) || !preg_match('/^[1-9]\d{3}[A-Z]{2}$/', $postal)) {
        return false;
    }
    $base = (string) (happy_load_config()['geocoder_url'] ?? 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free');
    $url = $base . '?' . http_build_query(['q' => $postal . ' ' . implode(' ', $numbers[0]), 'rows' => 10, 'fl' => 'straatnaam,postcode,huisnummer,centroide_ll', 'fq' => 'type:adres']);
    $raw = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 4, 'header' => "Accept: application/json\r\n"]]));
    $docs = $raw === false ? null : (json_decode($raw, true)['response']['docs'] ?? null);
    if (!is_array($docs)) {
        error_log('[happyalmere] address lookup failed: no usable answer');
        return null;
    }
    foreach ($docs as $doc) {
        // A street name can end in a number: in "Markerkant 10 30" the house number is 30. So skip the
        // official street name before reading the number.
        $name = (string) ($doc['straatnaam'] ?? '');
        $rest = $name !== '' && stripos($street, $name) === 0 ? substr($street, strlen($name)) : $street;
        // The service also returns near matches; accept only this postal code and house number.
        if (($doc['postcode'] ?? '') === $postal && preg_match('/\d+/', $rest, $number) && (int) ($doc['huisnummer'] ?? 0) === (int) $number[0]
            && preg_match('/^POINT\(([\d.]+) ([\d.]+)\)$/', (string) ($doc['centroide_ll'] ?? ''), $m)) {
            return [(float) $m[2], (float) $m[1]];
        }
    }
    return false;
}

/** For the system page: ['on_map' => int, 'missing' => addresses not looked up yet, 'unknown' => titles], or null before SQL 20. */
function happy_map_status(PDO $pdo): ?array
{
    if (!happy_schema_has($pdo, '20_map_locations')) {
        return null;
    }
    $status = ['on_map' => 0, 'missing' => 0, 'unknown' => []];
    foreach ($pdo->query("SELECT title, street_address, postal_code, latitude, location_key FROM discovery_entries WHERE street_address <> '' ORDER BY title") as $row) {
        if ($row['location_key'] !== happy_map_address_key($row['street_address'], $row['postal_code'])) {
            $status['missing']++;
        } elseif ($row['latitude'] === null) {
            $status['unknown'][] = (string) $row['title'];
        } else {
            $status['on_map']++;
        }
    }
    return $status;
}

/**
 * Finds the point of listings with a new or changed address. Never blocks saving a listing: when the
 * service is down the listing simply has no point until the next run.
 * @return array{found: int, unknown: int, failed: bool}
 */
function happy_map_locate_missing(PDO $pdo): array
{
    $result = ['found' => 0, 'unknown' => 0, 'failed' => false];
    if (!happy_schema_has($pdo, '20_map_locations')) {
        return $result;
    }
    $rows = $pdo->query("SELECT id, street_address, postal_code, location_key FROM discovery_entries WHERE street_address <> ''")->fetchAll();
    $save = $pdo->prepare('UPDATE discovery_entries SET latitude = ?, longitude = ?, location_key = ? WHERE id = ?');
    $tried = 0;
    foreach ($rows as $row) {
        $key = happy_map_address_key($row['street_address'], $row['postal_code']);
        if ($row['location_key'] === $key) {
            continue;
        }
        if (++$tried > 10) {
            break;
        }
        $point = happy_geocode((string) $row['street_address'], (string) $row['postal_code']);
        if ($point === null) {
            $result['failed'] = true;
            break;
        }
        $save->execute([$point[0] ?? null, $point[1] ?? null, $key, $row['id']]);
        $result[$point === false ? 'unknown' : 'found']++;
    }
    return $result;
}
