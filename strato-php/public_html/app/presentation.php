<?php
declare(strict_types=1);

/**
 * Presentation helpers matching HappyCity.Web DiscoveryPresentation & _VenueIcon.
 */

function happy_valid_categories(): array
{
    if (function_exists('happy_is_en') && happy_is_en()) {
        return [
            'activiteiten' => 'Activities',
            'besparen' => 'Save Money',
            'eten' => 'Food & Drink',
            'diensten' => 'Services',
            'winkelen' => 'Shopping',
        ];
    }
    return [
        'activiteiten' => 'Activiteiten',
        'besparen' => 'Besparen',
        'eten' => 'Eten & drinken',
        'diensten' => 'Diensten',
        'winkelen' => 'Winkelen',
    ];
}

function happy_valid_districts(): array
{
    return [
        'Almere Stad',
        'Almere Haven',
        'Almere Buiten',
        'Almere Poort',
        'Almere Hout',
        'Almere Oosterwold',
        'Almere (stadsbreed)',
    ];
}

function happy_district_display_name(?string $district): string
{
    $d = trim((string) ($district ?? ''));
    if (happy_is_en() && strcasecmp($d, 'Almere (stadsbreed)') === 0) {
        return 'Almere (citywide)';
    }
    return $d;
}

function happy_category_display_name(?string $category): string
{
    $key = strtolower(trim((string) ($category ?? '')));
    $map = happy_valid_categories();
    return $map[$key] ?? (string) ($category ?? '');
}

function happy_category_art_class(?string $category): string
{
    return match (strtolower(trim((string) ($category ?? '')))) {
        'activiteiten' => 'art-activiteiten',
        'eten' => 'art-eten',
        'besparen' => 'art-besparen',
        'diensten' => 'art-diensten',
        'winkelen' => 'art-winkelen',
        default => 'art-default',
    };
}

function happy_is_valid_public_domain(?string $domain): bool
{
    if ($domain === null) {
        return false;
    }
    $domain = strtolower(trim($domain));
    $len = strlen($domain);
    if ($len < 4 || $len > 100) {
        return false;
    }
    $labels = explode('.', $domain);
    if (count($labels) < 2) {
        return false;
    }
    foreach ($labels as $label) {
        if ($label === '' || strlen($label) > 63) {
            return false;
        }
        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label)) {
            return false;
        }
    }
    $tld = $labels[count($labels) - 1];
    return (bool) preg_match('/^[a-z]{2,24}$/', $tld);
}

function happy_extract_source(?string $description): array
{
    $trimmed = trim((string) ($description ?? ''));
    if ($trimmed === '') {
        return ['clean' => '', 'domain' => null, 'url' => null];
    }

    $markers = [' Bron: ', ' Source: '];
    $pos = false;
    $usedMarker = '';
    foreach ($markers as $marker) {
        $p = strripos($trimmed, $marker);
        if ($p !== false && $p > 0 && ($pos === false || $p > $pos)) {
            $pos = $p;
            $usedMarker = $marker;
        }
    }
    if ($pos === false) {
        return ['clean' => $trimmed, 'domain' => null, 'url' => null];
    }

    $candidate = trim(substr($trimmed, $pos + strlen($usedMarker)));
    if (str_ends_with($candidate, '.')) {
        $candidate = substr($candidate, 0, -1);
    }

    $candidateLower = strtolower($candidate);
    if (!happy_is_valid_public_domain($candidateLower)) {
        return ['clean' => $trimmed, 'domain' => null, 'url' => null];
    }

    $clean = rtrim(substr($trimmed, 0, $pos));
    return [
        'clean' => $clean,
        'domain' => $candidateLower,
        'url' => 'https://' . $candidateLower,
    ];
}

function happy_osm_directions_url(array $item): string
{
    $parts = [];
    $street = trim((string) ($item['street_address'] ?? ''));
    $postal = trim((string) ($item['postal_code'] ?? ''));
    if ($street !== '') {
        $parts[] = $street;
        if ($postal !== '') {
            $parts[] = $postal;
        }
    } else {
        $parts[] = trim((string) ($item['title'] ?? ''));
    }
    $parts[] = 'Almere';
    $parts[] = 'Netherlands';
    return 'https://www.openstreetmap.org/search?query=' . rawurlencode(implode(', ', array_filter($parts)));
}

function happy_valid_tip_types(): array
{
    if (happy_is_en()) {
        return [
            'hours' => 'Address or opening hours changed',
            'website' => 'Official website link is outdated',
            'closed' => 'Place is permanently closed',
            'update' => 'General improvement or correction',
        ];
    }
    return [
        'hours' => 'Adres of openingstijden gewijzigd',
        'website' => 'Officiële website klopt niet meer',
        'closed' => 'Plek is permanent gesloten',
        'update' => 'Algemene verbetering of aanvulling',
    ];
}

function happy_partner_catalog(): array
{
    return [
        'supporter' => [
            'name_nl' => 'Lokale Partner',
            'name_en' => 'Local Supporter',
            'monthly_eur' => 9,
            'prices_cents' => [3 => 2700, 12 => 9900],
        ],
        'featured' => [
            'name_nl' => 'Stadsdeel Partner (Uitgelicht)',
            'name_en' => 'Featured District Partner',
            'monthly_eur' => 19,
            'prices_cents' => [3 => 5700, 12 => 19900],
        ],
    ];
}

function happy_active_partner_tier(array $item): string
{
    $tier = strtolower(trim((string) ($item['partner_tier'] ?? 'free')));
    if (!in_array($tier, ['supporter', 'featured'], true)) {
        return 'free';
    }
    $until = trim((string) ($item['partner_until'] ?? ''));
    if ($until !== '' && $until < gmdate('Y-m-d')) {
        return 'free';
    }
    return $tier;
}

/** Last day of a period of some months. 30 November plus 3 months is 28 February, not 2 March. */
function happy_partner_period_end(string $from, int $months): string
{
    $start = new DateTimeImmutable($from);
    $end = $start->modify('+' . $months . ' months');
    return ($end->format('d') === $start->format('d') ? $end : $end->modify('last day of previous month'))->format('Y-m-d');
}

function happy_is_active_partner(array $item): bool
{
    return happy_active_partner_tier($item) !== 'free';
}

function happy_partner_status_label(string $status): string
{
    return match (strtolower($status)) {
        'requested' => 'Aangevraagd · wacht op betaling',
        'paid' => 'Betaald & actief',
        'cancelled' => 'Geannuleerd',
        default => $status,
    };
}

function happy_resolve_icon_key(array $item): string
{
    $text = mb_strtolower(
        ($item['slug'] ?? '') . ' ' . ($item['title'] ?? '') . ' ' . ($item['description'] ?? ''),
        'UTF-8'
    );

    $rules = [
        'theater' => ['theater', 'kunstlinie', 'corrosia', 'glasbak', 'podium', 'film'],
        'jungle' => ['jungle', 'dierenpark', 'botanische', 'dieren'],
        'bird' => ['oostvaarder', 'verrekijker', 'vogel', 'natuurbeleving'],
        'pool' => ['zwembad', 'zwemmen', 'vrijbuiter'],
        'repair' => ['repair', 'repareren', 'reparatie', 'huis en tuin'],
        'recycle' => ['kringloop', 'upcycle', 'circulair', 'tweedehands'],
        'book' => ['bibliotheek', 'boekhandel', 'boeken'],
        'community' => ['voedselbank', 'leergeld', 'welzijn', 'mantelzorg', 'vrijwilliger', 'schoor', 'vmca'],
        'civic' => ['gemeente', 'stadhuis', 'burgerzaken'],
        'market' => ['boerenmarkt', 'weekmarkt', 'warenmarkt', 'streekproduct'],
        'home' => ['woonboulevard', 'doemere', 'meubels', 'woninginrichting'],
        'coffee' => ['brasserie', 'café', 'cafe', 'koffie', 'borrel', 'poortdok', 'harmonie'],
        'dining' => ['restaurant', 'diner', 'lunch', 'lunchen'],
        'forest' => ['kemphaan', 'boswandeling', 'wandeling', 'wandel', 'landgoed'],
    ];

    foreach ($rules as $icon => $needles) {
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                return $icon;
            }
        }
    }

    return match (strtolower(trim((string) ($item['category'] ?? '')))) {
        'eten' => 'dining',
        'besparen' => 'recycle',
        'diensten' => 'community',
        'winkelen' => 'shop',
        default => 'sun',
    };
}

function happy_render_venue_icon_svg(string $key): string
{
    $open = '<svg class="venue-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
    $body = match ($key) {
        'theater' => '<path d="M4 5h16v8a6 6 0 0 1-6 6h-4a6 6 0 0 1-6-6V5Z"/><path d="M9 10h.01"/><path d="M15 10h.01"/><path d="M9.5 14a3.5 3.5 0 0 0 5 0"/><path d="M2 5h20"/>',
        'forest' => '<path d="M12 3 6.5 11h3.2L5 17h14l-4.7-6h3.2L12 3Z"/><path d="M12 17v4"/><path d="M8 21h8"/>',
        'jungle' => '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.5 19 2c1 2 2 4.2 2 8 0 5.5-4.8 10-10 10Z"/><path d="M2 21c0-3 1.9-5.4 5.1-6.1C9.5 14.3 12 13 13 12"/>',
        'bird' => '<path d="M16 7h.01"/><path d="M3.4 18H12a8 8 0 0 0 8-8V7a4 4 0 0 0-7.28-2.3L2 20"/><path d="m20 7 2 .5-2 .5"/><path d="M10 18v3"/><path d="M14 17.75V21"/><path d="M7 18a6 6 0 0 0 3.84-10.61"/>',
        'pool' => '<path d="M2 12c2 0 2-2 4-2s2 2 4 2 2-2 4-2 2 2 4 2 2-2 4-2"/><path d="M2 17c2 0 2-2 4-2s2 2 4 2 2-2 4-2 2 2 4 2 2-2 4-2"/><circle cx="15" cy="6" r="2"/><path d="m6 9 4-2 3 2"/>',
        'dining' => '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
        'coffee' => '<path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"/><path d="M6 2v3"/><path d="M10 2v3"/><path d="M14 2v3"/>',
        'recycle' => '<path d="M7 19H4.815a1.83 1.83 0 0 1-1.57-.881 1.785 1.785 0 0 1-.004-1.784L7.196 9.5"/><path d="M11 19h8.2a1.8 1.8 0 0 0 1.55-.89 1.79 1.79 0 0 0 .01-1.78l-2.36-4.08"/><path d="m14 16-3 3 3 3"/><path d="M8.293 13.596 7.196 9.5 3.1 10.598"/><path d="m9.344 5.811 1.093-1.892A1.83 1.83 0 0 1 11.985 3a1.784 1.784 0 0 1 1.546.888l3.943 6.843"/><path d="m13.378 9.633 4.096 1.098 1.097-4.096"/>',
        'book' => '<path d="M2 5.5A2.5 2.5 0 0 1 4.5 3H12v18H4.5A2.5 2.5 0 0 1 2 18.5v-13Z"/><path d="M22 5.5A2.5 2.5 0 0 0 19.5 3H12v18h7.5a2.5 2.5 0 0 0 2.5-2.5v-13Z"/>',
        'community' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
        'repair' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z"/>',
        'civic' => '<path d="M3 21h18"/><path d="M4 10h16"/><path d="M12 3 3 8v2h18V8l-9-5Z"/><path d="M6 10v8"/><path d="M10 10v8"/><path d="M14 10v8"/><path d="M18 10v8"/>',
        'market' => '<path d="M3 9 5 4h14l2 5"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/><path d="M5 12v8h14v-8"/><path d="M10 20v-5h4v5"/>',
        'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/><path d="M9 20v-6h6v6"/>',
        'shop' => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        default => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
    };
    return $open . $body . '</svg>';
}

function happy_slugify(string $title): string
{
    $s = mb_strtolower(trim($title), 'UTF-8');
    $s = strtr($s, [
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
    ]);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    return substr($s !== '' ? $s : 'plek-almere', 0, 96);
}

function happy_build_query_url(array $params): string
{
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== null && $v !== '') {
            $clean[$k] = $v;
        }
    }
    if ($clean === []) {
        return '/';
    }
    return '/?' . http_build_query($clean);
}

function happy_status_label(string $status): string
{
    if (function_exists('happy_is_en') && happy_is_en()) {
        return match ($status) {
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'withdrawn' => 'Withdrawn',
            'hidden' => 'Hidden',
            default => 'Pending',
        };
    }
    return match ($status) {
        'approved' => 'Goedgekeurd',
        'rejected' => 'Afgewezen',
        'withdrawn' => 'Ingetrokken',
        'hidden' => 'Verborgen',
        default => 'In behandeling',
    };
}
