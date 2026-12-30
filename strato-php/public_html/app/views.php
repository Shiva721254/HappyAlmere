<?php
declare(strict_types=1);

/**
 * Zero-JS, WCAG-friendly HTML5 views matching HappyAlmere R1/R2/R3 design 1:1.
 */

function render_layout(string $title, string $contentHtml, array $opts = []): void
{
    $cfg = happy_load_config();
    $user = happy_current_user();
    $loc = happy_locale();
    $isEn = $loc === 'en';
    $allowIndexing = (bool) ($cfg['allow_indexing'] ?? false) && empty($opts['noindex']);
    $description = (string) ($opts['description'] ?? t('default_meta_desc'));
    $robotsMeta = $allowIndexing ? 'index,follow' : 'noindex,nofollow';
    $portalOn = (bool) ($cfg['portal_enabled'] ?? true);
    $cssVer = @filemtime(__DIR__ . '/../assets/css/site.css') ?: 1;
    $canonicalUrl = null;
    if (empty($opts['noindex']) && !empty($opts['canonical_path']) && is_string($opts['canonical_path'])) {
        $canonicalUrl = rtrim((string) $cfg['site_url'], '/') . $opts['canonical_path'];
    }
    $routeKey = isset($opts['route_key']) && is_string($opts['route_key']) ? $opts['route_key'] : null;
    $routeSlug = isset($opts['route_slug']) && is_string($opts['route_slug']) ? $opts['route_slug'] : null;
    $alternates = empty($opts['noindex']) ? happy_alternate_links($routeKey, $routeSlug) : [];
    $otherLoc = $isEn ? 'nl' : 'en';
    $switchHref = $alternates[$otherLoc] ?? (($cfg['alternate_urls'][$otherLoc] ?? '') ?: null);
    ?>
<!doctype html>
<html lang="<?= e($loc) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="<?= e($robotsMeta) ?>">
    <meta name="description" content="<?= e($description) ?>">
    <?php if ($canonicalUrl !== null): ?>
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <?php endif; ?>
    <?php foreach ($alternates as $langCode => $altHref): ?>
    <link rel="alternate" hreflang="<?= e($langCode) ?>" href="<?= e($altHref) ?>">
    <?php endforeach; ?>
    <?php if (!empty($alternates['nl'])): ?>
    <link rel="alternate" hreflang="x-default" href="<?= e($alternates['nl']) ?>">
    <?php endif; ?>
    <meta property="og:site_name" content="HappyAlmere">
    <meta property="og:locale" content="<?= $isEn ? 'en_US' : 'nl_NL' ?>">
    <meta property="og:locale:alternate" content="<?= $isEn ? 'nl_NL' : 'en_US' ?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($title) ?> | HappyAlmere">
    <meta property="og:description" content="<?= e($description) ?>">
    <title><?= e($title) ?> | HappyAlmere</title>
    <meta name="theme-color" content="#2d5a3d">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="HappyAlmere">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="stylesheet" href="/assets/css/site.css?v=<?= (int) $cssVer ?>">
</head>
<body>
    <a class="skip" href="#main"><?= e(t('skip_to_content')) ?></a>
    <header class="header">
        <div class="wrap nav">
            <a class="brand" href="/">happy<span>almere.</span></a>
            <nav aria-label="<?= e(t('nav_label')) ?>">
                <a href="/?category=activiteiten"><?= e(t('nav_discover')) ?></a>
                <a href="<?= e(happy_route_path('guides')) ?>"><?= e(t('nav_guides')) ?></a>
                <a href="<?= e(happy_route_path('map')) ?>"><?= e(t('nav_map')) ?></a>
                <a href="<?= e(happy_route_path('events')) ?>"><?= e(t('nav_events')) ?></a>
                <a href="/?category=besparen"><?= e(t('nav_savings')) ?></a>
                <a href="/?category=diensten"><?= e(t('nav_services')) ?></a>
                <a class="nav-cta" href="<?= e(happy_route_path('business')) ?>"><?= e(t('nav_business')) ?></a>
                <?php if ($portalOn): ?>
                    <?php if ($user !== null): ?>
                        <a href="/portal"><?= e(t('nav_portal')) ?></a>
                        <?php if ($user['role'] === 'admin'): ?>
                            <a href="/admin/moderatie"><?= e(t('nav_moderation')) ?></a>
                        <?php endif; ?>
                        <a class="nav-account" href="/account"><?= e(t('nav_account')) ?></a>
                    <?php else: ?>
                        <a class="nav-account" href="/account/login"><?= e(t('nav_login')) ?></a>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($switchHref !== null): ?>
                    <a class="nav-lang" href="<?= e($switchHref) ?>" hreflang="<?= e($otherLoc) ?>" aria-label="<?= e(t('lang_switch_aria')) ?>"><?= e(t('lang_switch_label')) ?></a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <main id="main">
        <?= $contentHtml ?>
    </main>
    <footer>
        <div class="wrap footer">
            <div class="footer-brand">
                <strong>HappyAlmere</strong>
                <span class="footer-meta"><?= e(t('site_tagline')) ?></span>
            </div>
            <div class="footer-links">
                <a href="<?= e(happy_route_path('guides')) ?>"><?= e(t('nav_guides')) ?></a>
                <a href="<?= e(happy_route_path('map')) ?>"><?= e(t('nav_map')) ?></a>
                <a href="<?= e(happy_route_path('events')) ?>"><?= e(t('nav_events')) ?></a>
                <a href="<?= e(happy_route_path('about')) ?>"><?= e(t('footer_about')) ?></a>
                <a href="<?= e(happy_route_path('business')) ?>"><?= e(t('footer_business')) ?></a>
                <a href="/privacy"><?= e(t('footer_privacy')) ?></a>
                <a href="/voorwaarden"><?= e(t('footer_terms')) ?></a>
                <a href="<?= e(happy_route_path('responsibility')) ?>"><?= e(t('footer_responsibility')) ?></a>
            </div>
        </div>
    </footer>
</body>
</html>
    <?php
}

function render_card_html(array $item): string
{
    $locItem = happy_localized_entry($item);
    $src = happy_extract_source($locItem['description'] ?? '');
    $artClass = happy_category_art_class($item['category'] ?? '');
    $catLabel = happy_category_display_name($item['category'] ?? '');
    $iconKey = happy_resolve_icon_key($item);
    $svg = happy_render_venue_icon_svg($iconKey);
    $slug = (string) ($item['slug'] ?? '');
    $detailUrl = '/ontdek/' . rawurlencode($slug);
    $isPartner = happy_is_active_partner($item);

    ob_start();
    ?>
<article class="card">
    <div class="art <?= e($artClass) ?>" aria-hidden="true">
        <span class="art-badge" data-icon="<?= e($iconKey) ?>"><?= $svg ?></span>
    </div>
    <div class="card-body">
        <div class="card-meta">
            <p class="eyebrow"><?= e(happy_district_display_name($item['district'])) ?> · <?= e($catLabel) ?></p>
            <?php if ($isPartner): ?>
                <span class="status-pill status-approved"><?= e(t('partner_badge')) ?></span>
            <?php else: ?>
                <span class="card-badge"><?= e($src['domain'] ?? t('card_local')) ?></span>
            <?php endif; ?>
        </div>
        <h3><a class="card-link" href="<?= e($detailUrl) ?>"><?= e($locItem['title']) ?></a></h3>
        <p><?= e($src['clean']) ?></p>
        <div class="card-footer">
            <a class="card-more" href="<?= e($detailUrl) ?>"><?= e(t('card_more')) ?></a>
        </div>
    </div>
</article>
    <?php
    return (string) ob_get_clean();
}

function view_home(array $items, array $districts, ?string $category, ?string $district, ?string $query, array $flags = [], ?array $widenedFrom = null): string
{
    $widenedLabels = [];
    if ($widenedFrom !== null) {
        if (!empty($widenedFrom['category'])) {
            $widenedLabels[] = happy_category_display_name((string) $widenedFrom['category']);
        }
        if (!empty($widenedFrom['district'])) {
            $widenedLabels[] = happy_district_display_name((string) $widenedFrom['district']);
        }
        foreach (['free' => 'badge_free', 'family' => 'badge_family', 'accessible' => 'badge_accessible'] as $flag => $labelKey) {
            if (!empty($widenedFrom['flags'][$flag])) {
                $widenedLabels[] = t($labelKey);
            }
        }
    }
    $isFree = !empty($flags['free']);
    $isFamily = !empty($flags['family']);
    $isAcc = !empty($flags['accessible']);
    $hasFilter = ($category !== null && $category !== '') || ($district !== null && $district !== '') || ($query !== null && $query !== '') || $isFree || $isFamily || $isAcc;
    $count = count($items);
    $baseFilterParams = [
        'category' => $category,
        'district' => $district,
        'q' => $query,
        'free' => $isFree ? '1' : null,
        'family' => $isFamily ? '1' : null,
        'accessible' => $isAcc ? '1' : null,
    ];
    $catButtons = [
        'activiteiten' => '☀ ' . happy_category_display_name('activiteiten'),
        'besparen' => '€ ' . happy_category_display_name('besparen'),
        'eten' => '♨ ' . happy_category_display_name('eten'),
        'diensten' => '⌂ ' . happy_category_display_name('diensten'),
        'winkelen' => '◇ ' . happy_category_display_name('winkelen'),
    ];
    $quickTerms = happy_quick_search_terms();

    ob_start();
    ?>
<section class="hero">
    <div class="wrap hero-inner">
        <p class="eyebrow"><?= e(t('hero_eyebrow')) ?></p>
        <h1><?= e(t('hero_h1_line1')) ?><br><?= e(t('hero_h1_line2')) ?></h1>
        <p class="hero-lead"><?= e(t('hero_lead')) ?></p>
        <form method="get" action="/" class="search" role="search">
            <label for="q"><?= e(t('search_label')) ?></label>
            <?php if ($category !== null && $category !== ''): ?>
                <input type="hidden" name="category" value="<?= e($category) ?>">
            <?php endif; ?>
            <?php if ($district !== null && $district !== ''): ?>
                <input type="hidden" name="district" value="<?= e($district) ?>">
            <?php endif; ?>
            <div class="search-controls">
                <input id="q" name="q" maxlength="100" value="<?= e($query) ?>"
                       aria-describedby="search-help" placeholder="<?= e(t('search_placeholder')) ?>">
                <button type="submit"><?= e(t('search_btn')) ?></button>
            </div>
            <p id="search-help"><?= e(t('search_help')) ?></p>
        </form>
        <div class="quick-searches" aria-label="<?= e(t('quick_label')) ?>">
            <span class="quick-label"><?= e(t('quick_label')) ?></span>
            <?php foreach ($quickTerms as $term): ?>
                <a href="/?q=<?= rawurlencode($term) ?>"><?= e($term) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="wrap section section-categories">
    <div class="section-head">
        <h2><?= e(t('section_mood')) ?></h2>
        <?php if ($hasFilter): ?>
            <a class="reset-link" href="/"><?= e(t('filter_clear')) ?></a>
        <?php endif; ?>
    </div>
    <div class="categories">
        <?php foreach ($catButtons as $slug => $label): ?>
            <a class="<?= $category === $slug ? 'is-active' : '' ?>"
               href="<?= e(happy_build_query_url(['category' => $slug, 'district' => $district, 'q' => $query])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        <a class="<?= !$hasFilter ? 'is-active' : '' ?>" href="/"><?= e(t('cat_all')) ?></a>
    </div>
    <?php if (count($districts) > 1): ?>
        <div class="districts" role="region" aria-label="<?= e(t('district_label')) ?>">
            <span class="districts-label"><?= e(t('district_label')) ?></span>
            <a class="<?= ($district === null || $district === '') ? 'is-active' : '' ?>"
               href="<?= e(happy_build_query_url(['category' => $category, 'q' => $query])) ?>"><?= e(t('district_all')) ?></a>
            <?php foreach ($districts as $d): ?>
                <a class="<?= ($district !== null && strcasecmp($district, $d) === 0) ? 'is-active' : '' ?>"
                   href="<?= e(happy_build_query_url(array_merge($baseFilterParams, ['district' => $d]))) ?>"><?= e(happy_district_display_name($d)) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="districts" role="region" aria-label="<?= e(t('practical_label')) ?>">
        <span class="districts-label"><?= e(t('practical_label')) ?></span>
        <a class="<?= $isFree ? 'is-active' : '' ?>"
           href="<?= e(happy_build_query_url(array_merge($baseFilterParams, ['free' => $isFree ? null : '1']))) ?>"><?= e(t('badge_free')) ?></a>
        <a class="<?= $isFamily ? 'is-active' : '' ?>"
           href="<?= e(happy_build_query_url(array_merge($baseFilterParams, ['family' => $isFamily ? null : '1']))) ?>"><?= e(t('badge_family')) ?></a>
        <a class="<?= $isAcc ? 'is-active' : '' ?>"
           href="<?= e(happy_build_query_url(array_merge($baseFilterParams, ['accessible' => $isAcc ? null : '1']))) ?>"><?= e(t('badge_accessible')) ?></a>
    </div>
</section>

<section class="wrap section">
    <div class="section-head">
        <h2><?= e(t('section_discover')) ?></h2>
        <span class="tag"><?= $count ?> <?= e($count === 1 ? t('spot_singular') : t('spot_plural')) ?></span>
    </div>
    <p class="muted provenance"><?= e(t('provenance')) ?></p>
    <?php if ($widenedFrom !== null): ?>
        <div class="active-filter search-widened" role="status">
            <p><?= e(t('search_widened', ['q' => (string) $query, 'filters' => implode(', ', $widenedLabels)])) ?></p>
        </div>
    <?php endif; ?>
    <?php if (($category !== null && $category !== '') || ($district !== null && $district !== '')): ?>
        <div class="active-filter">
            <p>
                <?php if ($category && $district): ?>
                    <?= e(t('selected_both', ['cat' => happy_category_display_name($category), 'dist' => $district])) ?>
                <?php elseif ($category): ?>
                    <?= e(t('selected_cat', ['cat' => happy_category_display_name($category)])) ?>
                <?php else: ?>
                    <?= e(t('selected_dist', ['dist' => $district])) ?>
                <?php endif; ?>
            </p>
            <a href="/"><?= e(t('show_all')) ?></a>
        </div>
    <?php endif; ?>
    <div class="cards">
        <?php foreach ($items as $item): ?>
            <?= render_card_html($item) ?>
        <?php endforeach; ?>
    </div>
    <?php if ($count === 0): ?>
        <div class="empty-state">
            <p><?= e(t('empty_search')) ?></p>
            <a class="button" href="/"><?= e(t('view_all_spots')) ?></a>
        </div>
    <?php endif; ?>
</section>

<section class="wrap section">
    <div class="section-head">
        <h2><?= e(t('guides_home_h2')) ?></h2>
        <a class="reset-link" href="<?= e(happy_route_path('guides')) ?>"><?= e(t('guides_all_link')) ?></a>
    </div>
    <div class="info-grid">
        <?php foreach (happy_guide_catalog() as $g): ?>
            <article class="info-card">
                <h2><a class="card-link" href="<?= e(happy_route_path('guide', null, $g['tag'])) ?>"><?= e(happy_is_en() ? $g['name_en'] : $g['name_nl']) ?> →</a></h2>
                <p><?= e(happy_is_en() ? $g['meta_en'] : $g['meta_nl']) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="wrap section">
    <div class="section-head">
        <h2><?= e(t('home_districts_h2')) ?></h2>
        <span class="tag">6</span>
    </div>
    <div class="info-grid">
        <?php foreach (happy_district_catalog() as $dist): ?>
            <article class="info-card">
                <h2><a class="card-link" href="<?= e(happy_route_path('district', null, $dist['slug'])) ?>"><?= e($dist['name']) ?> →</a></h2>
                <p><?= e(happy_is_en() ? $dist['meta_en'] : $dist['meta_nl']) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="wrap section">
    <div class="business-banner">
        <div>
            <h2><?= e(t('biz_banner_h2')) ?></h2>
            <p><?= e(t('biz_banner_p')) ?></p>
        </div>
        <a class="button" href="<?= e(happy_route_path('business')) ?>"><?= e(t('biz_banner_cta')) ?></a>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_detail(array $item, array $related, bool $isFavorite, ?string $tipStatus = null, string $extras = ''): string
{
    $cfg = happy_load_config();
    $portalOn = (bool) ($cfg['portal_enabled'] ?? true);
    $user = happy_current_user();
    $locItem = happy_localized_entry($item);
    $src = happy_extract_source($locItem['description'] ?? '');
    $artClass = happy_category_art_class($item['category'] ?? '');
    $catLabel = happy_category_display_name($item['category'] ?? '');
    $iconKey = happy_resolve_icon_key($item);
    $svg = happy_render_venue_icon_svg($iconKey);
    $slug = (string) $item['slug'];
    $baseUrl = rtrim((string) ($cfg['site_url'] ?? 'https://happyalmere.nl'), '/');
    $detailCanonical = $baseUrl . '/ontdek/' . rawurlencode($slug);
    $distSlug = happy_slugify((string) ($item['district'] ?? ''));
    $distHub = happy_find_district_by_slug($distSlug);
    $distUrl = $distHub !== null
        ? happy_route_path('district', null, $distHub['slug'])
        : happy_build_query_url(['district' => $item['district']]);
    $street = trim((string) ($item['street_address'] ?? ''));
    $postal = trim((string) ($item['postal_code'] ?? ''));
    $hours = happy_is_en()
        ? trim((string) (($item['opening_hours_note_en'] ?? '') ?: ($item['opening_hours_note'] ?? '')))
        : trim((string) ($item['opening_hours_note'] ?? ''));
    $osmUrl = happy_osm_directions_url($item);
    $tipToken = happy_public_tip_token($slug);
    $tipTypes = happy_valid_tip_types();
    $isPartner = happy_is_active_partner($item);
    $partnerTagline = $isPartner
        ? (happy_is_en()
            ? trim((string) (($item['partner_tagline_en'] ?? '') ?: ($item['partner_tagline'] ?? '')))
            : trim((string) ($item['partner_tagline'] ?? '')))
        : '';
    $partnerCta = ($isPartner && !empty($item['partner_cta_label']))
        ? trim((string) $item['partner_cta_label']) . ' ↗'
        : null;

    ob_start();
    ?>
<section class="wrap section detail-page">
    <nav class="detail-breadcrumb" aria-label="<?= e(t('breadcrumb_label')) ?>" itemscope itemtype="https://schema.org/BreadcrumbList">
        <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
            <a itemprop="item" href="/"><span itemprop="name"><?= e(t('breadcrumb_back')) ?></span></a>
            <meta itemprop="position" content="1">
        </span>
        <span aria-hidden="true">·</span>
        <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
            <a itemprop="item" href="<?= e(happy_build_query_url(['category' => $item['category']])) ?>"><span itemprop="name"><?= e($catLabel) ?></span></a>
            <meta itemprop="position" content="2">
        </span>
        <span aria-hidden="true">·</span>
        <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
            <a itemprop="item" href="<?= e($distUrl) ?>"><span itemprop="name"><?= e($item['district']) ?></span></a>
            <meta itemprop="position" content="3">
        </span>
    </nav>

    <article class="detail-card" itemscope itemtype="https://schema.org/Place">
        <meta itemprop="url" content="<?= e($detailCanonical) ?>">
        <?php if ($src['url'] !== null): ?>
            <meta itemprop="sameAs" content="<?= e($src['url']) ?>">
        <?php endif; ?>
        <div class="detail-art <?= e($artClass) ?>" aria-hidden="true">
            <span class="art-badge detail-art-badge" data-icon="<?= e($iconKey) ?>"><?= $svg ?></span>
        </div>
        <div class="detail-body">
            <div class="detail-meta">
                <a class="detail-pill" href="<?= e($distUrl) ?>"><?= e($item['district']) ?></a>
                <a class="detail-pill" href="<?= e(happy_build_query_url(['category' => $item['category']])) ?>"><?= e($catLabel) ?></a>
                <?php if ($isPartner): ?>
                    <span class="status-pill status-approved"><?= e(t('partner_badge')) ?></span>
                <?php endif; ?>
                <?php if (!empty($item['owner_verified_at'])): ?>
                    <span class="status-pill status-approved"><?= e(t('verified_owner_badge')) ?></span>
                <?php endif; ?>
                <?php if (!empty($item['is_free_entry'])): ?>
                    <span class="detail-pill"><?= e(t('badge_free')) ?></span>
                <?php endif; ?>
                <?php if (!empty($item['is_family_friendly'])): ?>
                    <span class="detail-pill"><?= e(t('badge_family')) ?></span>
                <?php endif; ?>
                <?php if (!empty($item['is_wheelchair_accessible'])): ?>
                    <span class="detail-pill"><?= e(t('badge_accessible')) ?></span>
                <?php endif; ?>
            </div>
            <h1 itemprop="name"><?= e($locItem['title']) ?></h1>
            <?php if ($partnerTagline !== ''): ?>
                <p class="eyebrow page-eyebrow"><?= e($partnerTagline) ?></p>
            <?php endif; ?>
            <p class="detail-description" itemprop="description"><?= e($src['clean']) ?></p>
            <div itemprop="address" itemscope itemtype="https://schema.org/PostalAddress">
                <?php if ($street !== ''): ?>
                    <meta itemprop="streetAddress" content="<?= e($street) ?>">
                <?php endif; ?>
                <?php if ($postal !== ''): ?>
                    <meta itemprop="postalCode" content="<?= e($postal) ?>">
                <?php endif; ?>
                <meta itemprop="addressLocality" content="Almere">
                <meta itemprop="addressRegion" content="Flevoland">
                <meta itemprop="addressCountry" content="NL">
            </div>
            <?php if ($street !== '' || $hours !== ''): ?>
                <div class="detail-notice">
                    <?php if ($street !== ''): ?>
                        <p><strong><?= e(t('detail_address')) ?>:</strong> <?= e($street) ?><?= $postal !== '' ? ', ' . e($postal) : '' ?>, Almere</p>
                    <?php endif; ?>
                    <?php if ($hours !== ''): ?>
                        <p class="muted"><strong><?= e(t('detail_hours')) ?>:</strong> <?= e($hours) ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?= $extras ?>
            <?php if ($tipStatus === 'ok'): ?>
                <div class="alert-success" role="status"><?= e(t('tip_saved')) ?></div>
            <?php elseif ($tipStatus === 'short'): ?>
                <div class="alert-error" role="alert"><?= e(t('tip_msg_label')) ?></div>
            <?php elseif ($tipStatus === 'limit'): ?>
                <div class="alert-error" role="alert">Te veel meldingen kort achter elkaar. Probeer het over enkele minuten opnieuw.</div>
            <?php endif; ?>
            <div class="detail-notice">
                <p class="muted"><?= e(t($isPartner ? 'detail_notice_partner' : 'detail_notice')) ?></p>
                <p class="detail-correction">
                    <?= e(t('detail_correction_lead')) ?>
                    <?php if ($portalOn): ?>
                        <a href="/portal/claim/<?= rawurlencode($slug) ?>"><?= e(t('detail_claim_link')) ?></a> ·
                    <?php endif; ?>
                    <a href="/privacy#correctie"><?= e(t('detail_report_link')) ?></a> ·
                    <a href="<?= e(happy_route_path('responsibility')) ?>#melden"><?= e(t('report_illegal_link')) ?></a>
                </p>
                <?php if ($tipToken !== ''): ?>
                <details class="tip-details">
                    <summary><?= e(t('tip_summary')) ?></summary>
                    <p class="muted"><?= e(t('tip_lead')) ?></p>
                    <form method="post" action="/ontdek/<?= rawurlencode($slug) ?>/tip" class="stack-form">
                        <input type="hidden" name="_tip_token" value="<?= e($tipToken) ?>">
                        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp-field" aria-hidden="true">
                        <div class="form-field">
                            <label for="tipType"><?= e(t('tip_type_label')) ?></label>
                            <select id="tipType" name="tipType">
                                <?php foreach ($tipTypes as $tk => $tl): ?>
                                    <option value="<?= e($tk) ?>"><?= e($tl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="tipMessage"><?= e(t('tip_msg_label')) ?></label>
                            <textarea id="tipMessage" name="tipMessage" required minlength="10" maxlength="600" aria-describedby="tipMessage-hint"></textarea>
                            <span class="field-hint" id="tipMessage-hint"><?= e(t('tip_privacy_hint')) ?></span>
                        </div>
                        <button type="submit" class="button-secondary"><?= e(t('tip_submit_btn')) ?></button>
                    </form>
                </details>
                <?php endif; ?>
            </div>
            <div class="detail-actions">
                <?php if ($src['url'] !== null && $src['domain'] !== null): ?>
                    <a class="button" href="/go/<?= rawurlencode($slug) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($partnerCta ?? t('detail_official_btn', ['domain' => $src['domain']])) ?></a>
                    <a class="button-secondary" href="<?= e($osmUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('detail_directions_btn')) ?></a>
                    <a class="button-secondary" href="<?= e($distUrl) ?>"><?= e(t('detail_more_in_dist', ['dist' => $item['district']])) ?></a>
                <?php else: ?>
                    <a class="button" href="<?= e($osmUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('detail_directions_btn')) ?></a>
                    <a class="button-secondary" href="<?= e($distUrl) ?>"><?= e(t('detail_more_in_dist', ['dist' => $item['district']])) ?></a>
                <?php endif; ?>

                <?php if ($portalOn): ?>
                    <?php if ($user !== null): ?>
                        <form method="post" action="/account/favoriet/<?= rawurlencode($slug) ?>" class="favorite-form">
                            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
                            <input type="hidden" name="returnUrl" value="/ontdek/<?= e($slug) ?>">
                            <button type="submit" class="btn-favorite <?= $isFavorite ? 'is-saved' : '' ?>">
                                <?= e($isFavorite ? t('detail_fav_saved') : t('detail_fav_save')) ?>
                            </button>
                        </form>
                    <?php else: ?>
                        <a class="btn-favorite" href="/account/login?returnUrl=<?= rawurlencode('/ontdek/' . $slug) ?>"><?= e(t('detail_fav_login')) ?></a>
                    <?php endif; ?>
                <?php endif; ?>
                <a class="reset-link" href="/"><?= e(t('detail_all_spots')) ?></a>
            </div>
        </div>
    </article>
</section>

<?php if (count($related) > 0): ?>
<section class="wrap section">
    <div class="section-head">
        <h2><?= e(t('detail_related_h2', ['cat' => $catLabel])) ?></h2>
        <a class="reset-link" href="<?= e(happy_build_query_url(['category' => $item['category']])) ?>"><?= e(t('detail_view_all')) ?></a>
    </div>
    <div class="cards detail-related">
        <?php foreach ($related as $rel): ?>
            <?= render_card_html($rel) ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
    <?php
    return (string) ob_get_clean();
}

function view_over(): string
{
    if (happy_is_en()) {
        return <<<'HTML'
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">About us</p>
    <h1>About HappyAlmere</h1>
    <p class="lead">HappyAlmere is an independent, calm city guide for everyone living, working, or visiting Almere — including internationals and expats. Without banners, tracking, or clutter, you can browse trusted local spots by category and neighborhood.</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Covering every district</h2>
            <p>From Almere Stad and Almere Haven to Buiten, Poort, Hout, and Oosterwold: we bring local places together so you can quickly discover what is nearby.</p>
        </article>
        <article class="info-card">
            <h2>Independent and fair</h2>
            <p>Listings are editorially curated in clear, neutral language. Nobody can pay for a higher place in the search results, and there are no hidden ads or scraped directories. A business with a paid partner package is always labelled as a partner.</p>
        </article>
        <article class="info-card">
            <h2>Privacy from day one</h2>
            <p>The site runs with zero tracking cookies, ad networks, or heavy JavaScript. That keeps HappyAlmere fast on every phone while respecting your privacy.</p>
        </article>
    </div>
    <h2>How we keep listings accurate</h2>
    <p>Local places evolve: opening hours shift, new initiatives open, and venues sometimes close. Always check the official website before visiting for up-to-date hours and prices.</p>
    <p>Missing a great local spot in Almere, spotted an error, or want to update or remove a listing as an owner? Email us at <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a> or read our <a href="/privacy#correctie">correction &amp; privacy policy</a>.</p>
    <div class="page-actions">
        <a class="button" href="/">Explore Almere</a>
        <a class="reset-link" href="/business">Information for businesses</a>
    </div>
</section>
HTML;
    }

    return <<<'HTML'
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Over ons</p>
    <h1>Over HappyAlmere</h1>
    <p class="lead">HappyAlmere is een onafhankelijke, rustige stadsgids voor iedereen die woont, werkt of op bezoek is in Almere. Zonder banners, tracking of ruis vind je per categorie en stadsdeel snel lokale plekken die de moeite waard zijn.</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Voor alle stadsdelen</h2>
            <p>Van Almere Stad en Almere Haven tot Buiten, Poort, Hout en Oosterwold: we brengen lokale plekken overzichtelijk bij elkaar zodat je sneller ontdekt wat er in jouw buurt is.</p>
        </article>
        <article class="info-card">
            <h2>Onafhankelijk en eerlijk</h2>
            <p>Vermeldingen worden redactioneel geselecteerd en in eigen, helder Nederlands beschreven. Niemand kan een hogere plek in de zoekresultaten kopen en er zijn geen verborgen advertenties of gekopieerde bedrijvengidsen. Een ondernemer met een betaald partnerpakket is altijd herkenbaar als partner.</p>
        </article>
        <article class="info-card">
            <h2>Privacy vanaf dag één</h2>
            <p>De website werkt zonder trackingcookies, advertentienetwerken of zware scripts. Zo blijft HappyAlmere snel op elke telefoon en respecteert de gids jouw privacy.</p>
        </article>
    </div>
    <h2>Hoe we inhoud actueel houden</h2>
    <p>Lokale plekken veranderen: openingstijden wijzigen, nieuwe initiatieven openen hun deuren en soms stopt een locatie. Controleer voor vertrek altijd de officiële website van een aanbieder voor de meest actuele tijden en prijzen.</p>
    <p>Mis je een mooie plek in Almere, zie je een fout of wil je als eigenaar een vermelding laten aanpassen of verwijderen? Mail ons gerust via <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a> of bekijk ons <a href="/privacy#correctie">correctie- en privacybeleid</a>.</p>
    <div class="page-actions">
        <a class="button" href="/">Ontdek Almere</a>
        <a class="reset-link" href="/ondernemers">Informatie voor ondernemers</a>
    </div>
</section>
HTML;
}

function view_business(): string
{
    $cfg = happy_load_config();
    $portalOn = (bool) ($cfg['portal_enabled'] ?? true);
    $phone = happy_phone_link();
    if ($phone !== '') {
        $phone = '<p>' . (happy_is_en() ? 'Prefer to call? ' : 'Liever bellen? ') . $phone . '</p>';
    }
    if (happy_is_en()) {
        $cta = $portalOn
            ? '<a class="button" href="/portal/aanmelden">Submit your spot via portal</a><a class="button-secondary" href="/">Back to overview</a>'
            : '<a class="button" href="/">Back to overview</a>';
        return <<<HTML
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Local businesses</p>
    <h1>For businesses in Almere</h1>
    <p class="lead">HappyAlmere helps Dutch and international residents quickly find local shops, dining, services, and community initiatives across every district of Almere — independently and without banners.</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Fair local discovery</h2>
            <p>Visitors browse by category, district, and keyword. Search results appear on relevance; nobody can pay for a higher place in them. A paid highlight on a district page is always labelled as a partner.</p>
        </article>
        <article class="info-card">
            <h2>Free updates or removal</h2>
            <p>Need to update or remove your listing? Email <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a> or submit a request directly through the portal.</p>
        </article>
        <article class="info-card">
            <h2>No subscriptions or spam</h2>
            <p>Editorial listings are completely free with no automatic contracts or hidden fees.</p>
        </article>
    </div>
    <h2>Optional Local Partner Support</h2>
    <p>Basic editorial listings are always free. Local businesses that want extra visibility — while helping keep HappyAlmere free for residents, without banners or tracking — can optionally choose a transparent Local Partner package:</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Free Listing — €0</h2>
            <p>Full bilingual listing (.nl &amp; .com), verified owner badge, and 30-day cookieless click insights in your portal.</p>
        </article>
        <article class="info-card">
            <h2>Local Supporter — €9/mo (€99/yr) excl. VAT</h2>
            <p>Transparent ★ Local partner badge, custom NL/EN highlight tagline, custom website button label, and priority updates.</p>
        </article>
        <article class="info-card">
            <h2>Featured District Partner — €19/mo (€199/yr) excl. VAT</h2>
            <p>Everything in Local Supporter plus a clearly labeled featured highlight at the top of your Almere District Hub.</p>
        </article>
    </div>
    <p>You choose 3 or 12 months and pay in advance. A package never renews by itself. Read the <a href="/voorwaarden">terms of sale (in Dutch)</a>.</p>
    <h2>Frequently asked questions</h2>
    <div class="faq-list">
        <article class="faq-item">
            <h3>Does a listing on HappyAlmere cost money?</h3>
            <p>No. Editorial listings are completely free with no strings attached.</p>
        </article>
        <article class="faq-item">
            <h3>How do I submit a new spot or edit?</h3>
            <p>Create a free account and submit your place via the business portal, or email <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a>.</p>
        </article>
    </div>
    {$phone}
    <div class="page-actions">
        {$cta}
        <a class="reset-link" href="/privacy#correctie">Correction &amp; privacy policy</a>
    </div>
</section>
HTML;
    }

    $cta = $portalOn
        ? '<a class="button" href="/portal/aanmelden">Plek aanmelden via portaal</a><a class="button-secondary" href="/">Terug naar overzicht</a>'
        : '<a class="button" href="/">Terug naar overzicht</a>';

    return <<<HTML
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Lokale ondernemers</p>
    <h1>Voor ondernemers in Almere</h1>
    <p class="lead">HappyAlmere helpt inwoners en bezoekers snel lokale ondernemers, horeca, diensten en initiatieven in alle stadsdelen van Almere te vinden — overzichtelijk, onafhankelijk en zonder banners.</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Eerlijke vindbaarheid</h2>
            <p>Bezoekers zoeken op categorie, stadsdeel en trefwoord. Zoekresultaten worden op relevantie getoond; niemand kan daarin een hogere plek kopen. Een betaalde uitgelichte plek op een stadsdeelpagina is altijd herkenbaar als partner.</p>
        </article>
        <article class="info-card">
            <h2>Gratis aanpassen of verwijderen</h2>
            <p>Kloppen je gegevens niet meer of wil je een vermelding laten aanpassen of verwijderen? Mail ons op <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a> of dien direct een verzoek in via het portaal.</p>
        </article>
        <article class="info-card">
            <h2>Geen abonnementen of spam</h2>
            <p>Vermeldingen zijn redactioneel en volledig kosteloos. Geen automatische contracten of verborgen kosten.</p>
        </article>
    </div>
    <h2>Optioneel: Steun HappyAlmere als Lokale Partner</h2>
    <p>Een vermelding op HappyAlmere is altijd gratis. Wil je als Almeerse ondernemer extra opvallen én bijdragen zodat de stadsgids voor inwoners gratis blijft, zonder banners of tracking? Kies optioneel voor een transparant partnerpakket:</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Gratis Vermelding — €0</h2>
            <p>Volledige tweetalige vermelding (.nl &amp; .com), geverifieerde eigenaarsbadge en 30-dagen cookieless klikstatistieken in je portaal.</p>
        </article>
        <article class="info-card">
            <h2>Lokale Partner — €9/mnd (€99/jaar) excl. btw</h2>
            <p>Transparante ★ Lokale partner badge, eigen NL/EN highlight-slogan, eigen website-knoptekst en voorrang bij tekstupdates.</p>
        </article>
        <article class="info-card">
            <h2>Stadsdeel Partner — €19/mnd (€199/jaar) excl. btw</h2>
            <p>Alles van Lokale Partner plus een duidelijk gelabelde uitgelichte plek bovenaan jouw eigen stadsdeelpagina (/wijk/... &amp; /district/...).</p>
        </article>
    </div>
    <p>Je kiest 3 of 12 maanden en betaalt vooraf. Een pakket wordt nooit automatisch verlengd. Lees de <a href="/voorwaarden">algemene voorwaarden</a>.</p>
    <h2>Veelgestelde vragen</h2>
    <div class="faq-list">
        <article class="faq-item">
            <h3>Kost een vermelding op HappyAlmere geld?</h3>
            <p>Nee. Vermeldingen zijn redactioneel en volledig kosteloos. Je zit nergens aan vast.</p>
        </article>
        <article class="faq-item">
            <h3>Hoe meld ik een nieuwe plek of wijziging aan?</h3>
            <p>Maak gratis een account aan en dien je plek in via het ondernemersportaal, of mail naar <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a>.</p>
        </article>
        <article class="faq-item">
            <h3>Komen er later extra mogelijkheden voor ondernemers?</h3>
            <p>We gaan graag in gesprek met Almeerse ondernemers om te horen wat echt helpt — altijd met behoud van rust, transparantie en privacy voor bezoekers.</p>
        </article>
    </div>
    {$phone}
    <div class="page-actions">
        {$cta}
        <a class="reset-link" href="/privacy#correctie">Correctie- en privacybeleid</a>
    </div>
</section>
HTML;
}

/**
 * Privacy notice (AVG art. 13). P2 (G07): names the controller, purposes, legal bases, retention
 * periods, processors and the right to complain to the Autoriteit Persoonsgegevens. Controller
 * details come from config (controller_name, controller_address, controller_kvk); an empty value
 * is left out rather than shown as a placeholder.
 */
function view_privacy(): string
{
    $cfg = happy_load_config();
    $isEn = happy_is_en();
    $name = trim((string) ($cfg['controller_name'] ?? '')) ?: 'HappyAlmere';
    $controller = '<strong>' . e($name) . '</strong>';
    $address = trim((string) ($cfg['controller_address'] ?? ''));
    if ($address !== '') {
        $controller .= '<br>' . e($address);
    }
    $kvk = trim((string) ($cfg['controller_kvk'] ?? ''));
    if ($kvk !== '') {
        $controller .= '<br>' . ($isEn ? 'Chamber of Commerce (KvK) no. ' : 'KvK-nummer ') . e($kvk);
    }
    $vatId = trim((string) ($cfg['company_vat_id'] ?? ''));
    if ($vatId !== '') {
        $controller .= '<br>' . ($isEn ? 'VAT ID ' : 'Btw-identificatienummer ') . e($vatId);
    }
    $phone = happy_phone_link();
    if ($phone !== '') {
        $phone = '<br>' . ($isEn ? 'Phone: ' : 'Telefoon: ') . $phone;
    }
    $auditMonths = max(1, (int) ($cfg['audit_retention_months'] ?? 12));
    $tipMonths = max(1, (int) ($cfg['tip_retention_months'] ?? 12));
    [$inactiveMonths, $warningDays, $unconfirmedDays, $declinedMonths] = [HAPPY_INACTIVE_MONTHS, HAPPY_INACTIVE_WARNING_DAYS, HAPPY_UNCONFIRMED_DAYS, HAPPY_DECLINED_MONTHS];

    if ($isEn) {
        $rows = [
            ['Account (e-mail address, hashed password, role, last sign-in, whether the address is confirmed, encrypted two-step login key of administrators)', 'Your account, favourites and business portal', 'Contract (Art. 6(1)(b) GDPR)', "Until you delete your account, or after {$inactiveMonths} months without signing in; we e-mail you {$warningDays} days before. Without a confirmed e-mail address: {$unconfirmedDays} days"],
            ['Password reset link (only an irreversible code of the link)', 'Letting you choose a new password', 'Contract', 'Valid for 60 minutes, deleted after use or within about a day'],
            ['Favourites, business submissions, claims and listing changes', 'The features you use', 'Contract', "Deleted together with your account; a declined submission or claim {$declinedMonths} months after the decision"],
            ['Events you submit', 'The public events calendar', 'Contract', 'The event can stay after you delete your account, without a link to you'],
            ['Photos you add to your listing (we remove location and camera data; every photo is checked before it is shown)', 'Showing your business to visitors', 'Contract; for people in the photo: legitimate interest (Art. 6(1)(f))', 'Until you delete the photo or your account; a declined photo is erased at once'],
            ['Partner orders and invoices (company name, address, VAT number, e-mail address, amount, invoice number, Mollie payment id)', 'Partner packages and bookkeeping', 'Contract and legal obligation (Art. 6(1)(b) and (c))', '7 years (Dutch tax law); kept after account deletion'],
            ['Anonymous correction tips', 'Keeping listings accurate', 'Legitimate interest (Art. 6(1)(f))', $tipMonths . ' months after they are handled'],
            ['Security log (which account did what, without e-mail addresses)', 'Security and accountability', 'Legitimate interest', $auditMonths . ' months'],
            ['Abuse protection (an irreversible code, a keyed hash, of your IP address)', 'Stopping password guessing and spam', 'Legitimate interest', '24 hours'],
            ['Session cookie (only after you sign in)', 'Keeping you signed in', 'Strictly necessary', 'Until you sign out, after 30 minutes of inactivity, or after 12 hours'],
            ['Web server logs at our host (IP address, page, browser)', 'Hosting security', 'Legitimate interest', '6 weeks; error logs 5 days (set by our hosting provider STRATO)'],
            ['Backups (a copy of the database)', 'Recovery after a failure', 'Legitimate interest', 'At most about 3 months; deleted data disappears from them within that time'],
        ];
        $tableRows = '';
        foreach ($rows as $r) {
            $tableRows .= '<tr><td>' . e($r[0]) . '</td><td>' . e($r[1]) . '</td><td>' . e($r[2]) . '</td><td>' . e($r[3]) . '</td></tr>';
        }
        return <<<HTML
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Privacy &amp; transparency</p>
    <h1>Privacy and data protection</h1>
    <p class="lead">HappyAlmere is built on data minimization: we collect as little data as possible, set zero tracking cookies, and never sell personal data.</p>
    <h2>Who is responsible</h2>
    <p>The controller for the personal data on this website is:<br>{$controller}<br>E-mail: <a href="mailto:privacy@happyalmere.nl">privacy@happyalmere.nl</a>{$phone}</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>No tracking or ad networks</h2>
            <p>This website uses zero advertising cookies, third-party analytics trackers, or external scripts. Our security policy technically blocks all scripts. Only when you sign in do we set a strictly necessary session cookie.</p>
        </article>
        <article class="info-card">
            <h2>Searching on HappyAlmere</h2>
            <p>Search terms, categories, and districts are processed on the server to display matching spots and are not stored with your name. Please do not enter personal data into the search field.</p>
        </article>
        <article class="info-card">
            <h2>Security &amp; your account</h2>
            <p>Passwords are stored securely hashed. You can permanently delete your account and all saved favorites anytime from My Account.</p>
        </article>
    </div>
    <h2>What we process, why, and for how long</h2>
    <table class="data-table">
        <thead><tr><th scope="col">Data</th><th scope="col">Purpose</th><th scope="col">Legal basis</th><th scope="col">Retention</th></tr></thead>
        <tbody>{$tableRows}</tbody>
    </table>
    <h2>Who else processes your data</h2>
    <p><strong>STRATO GmbH</strong> (Germany) hosts this website, its database and e-mail on our behalf, under a data processing agreement. When you pay for a partner package online, <strong>Mollie B.V.</strong> (Amsterdam) handles the payment; Mollie receives your payment details and is itself responsible for them. STRATO stores the data in data centres in Germany. We draw the map of Almere ourselves, so looking at it sends nothing to a map provider. To place a listing on the map, our server looks up its public address at PDOK, the address service of the Dutch government. We do not sell or share personal data for marketing.</p>
    <h2>Your GDPR rights</h2>
    <p>Under the General Data Protection Regulation (GDPR / AVG), you have the right to access, rectify, erase, restrict and object to the processing of your personal data, and to receive it in a usable format. Contact <a href="mailto:privacy@happyalmere.nl">privacy@happyalmere.nl</a>; we respond within one month. Under My Account you can download your data and delete your account yourself; invoices that tax law requires us to keep are then kept without a link to your account.</p>
    <p>If you are not satisfied with how we handle your data, you have the right to lodge a complaint with the Dutch Data Protection Authority, the <a href="https://autoriteitpersoonsgegevens.nl/" rel="noopener noreferrer">Autoriteit Persoonsgegevens</a>.</p>
    <h2>Reporting a security problem</h2>
    <p>Found a vulnerability? Please report it to the contact in our <a href="/.well-known/security.txt">security.txt</a> file.</p>
    <section id="correctie" class="correction-box">
        <h2>Request a correction or removal</h2>
        <p>Are you the owner or representative of a listed place in Almere, is a description outdated, or would you like a listing removed? Email <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a> with the name or URL of the listing.</p>
        <p class="muted">We process corrections and removal requests free of charge, typically within 5 business days.</p>
    </section>
    <p class="muted">Last updated: December 2026.</p>
    <div class="page-actions">
        <a class="button" href="/">Back to overview</a>
        <a class="reset-link" href="/about">About HappyAlmere</a>
    </div>
</section>
HTML;
    }

    $rows = [
        ['Account (e-mailadres, versleuteld wachtwoord, rol, laatste inlog, of het adres is bevestigd, versleutelde sleutel voor tweestapslogin van beheerders)', 'Je account, favorieten en ondernemersportaal', 'Overeenkomst (art. 6 lid 1 sub b AVG)', "Tot je je account verwijdert, of na {$inactiveMonths} maanden zonder inloggen; je krijgt {$warningDays} dagen vooraf een e-mail. Zonder bevestigd e-mailadres: {$unconfirmedDays} dagen"],
        ['Herstellink voor je wachtwoord (alleen een onomkeerbare code van de link)', 'Je een nieuw wachtwoord laten kiezen', 'Overeenkomst', '60 minuten geldig, na gebruik of binnen ongeveer een dag verwijderd'],
        ['Favorieten, aanmeldingen, claims en wijzigingen van plekken', 'De functies die je gebruikt', 'Overeenkomst', "Samen met je account verwijderd; een afgewezen aanmelding of claim {$declinedMonths} maanden na de beslissing"],
        ['Activiteiten die je instuurt', 'De openbare agenda', 'Overeenkomst', 'De activiteit kan blijven staan nadat je je account verwijdert, zonder koppeling aan jou'],
        ['Foto\'s die je bij je plek plaatst (we verwijderen locatie- en cameragegevens; elke foto wordt gecontroleerd voordat hij zichtbaar is)', 'Je zaak laten zien aan bezoekers', 'Overeenkomst; voor mensen op de foto: gerechtvaardigd belang (art. 6 lid 1 sub f)', 'Tot je de foto of je account verwijdert; een afgewezen foto wordt meteen gewist'],
        ['Partnerbestellingen en facturen (bedrijfsnaam, adres, btw-nummer, e-mailadres, bedrag, factuurnummer, Mollie-betaalkenmerk)', 'Partnerpakketten en boekhouding', 'Overeenkomst en wettelijke plicht (art. 6 lid 1 sub b en c)', '7 jaar (fiscale bewaarplicht); blijft bewaard na verwijderen van je account'],
        ['Anonieme correctietips', 'Vermeldingen actueel houden', 'Gerechtvaardigd belang (art. 6 lid 1 sub f)', $tipMonths . ' maanden na verwerking'],
        ['Beveiligingslogboek (welk account wat deed, zonder e-mailadressen)', 'Beveiliging en verantwoording', 'Gerechtvaardigd belang', $auditMonths . ' maanden'],
        ['Misbruikbescherming (onomkeerbare code, een hash met geheime sleutel, van je IP-adres)', 'Wachtwoordraden en spam tegengaan', 'Gerechtvaardigd belang', '24 uur'],
        ['Sessiecookie (alleen na inloggen)', 'Ingelogd blijven', 'Strikt noodzakelijk', 'Tot je uitlogt, na 30 minuten inactiviteit of na 12 uur'],
        ['Webserverlogs bij onze hostingpartij (IP-adres, pagina, browser)', 'Beveiliging van de hosting', 'Gerechtvaardigd belang', '6 weken; foutlogs 5 dagen (ingesteld door onze hostingpartij STRATO)'],
        ['Back-ups (een kopie van de database)', 'Herstel na een storing', 'Gerechtvaardigd belang', 'Hooguit ongeveer 3 maanden; verwijderde gegevens verdwijnen er binnen die tijd uit'],
    ];
    $tableRows = '';
    foreach ($rows as $r) {
        $tableRows .= '<tr><td>' . e($r[0]) . '</td><td>' . e($r[1]) . '</td><td>' . e($r[2]) . '</td><td>' . e($r[3]) . '</td></tr>';
    }
    return <<<HTML
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Privacy &amp; transparantie</p>
    <h1>Privacy en gegevensbescherming</h1>
    <p class="lead">HappyAlmere is gebouwd volgens het principe van dataminimalisatie: we verzamelen zo min mogelijk gegevens, plaatsen geen trackingcookies en verkopen nooit data.</p>
    <h2>Wie is verantwoordelijk</h2>
    <p>Verwerkingsverantwoordelijke voor de persoonsgegevens op deze website is:<br>{$controller}<br>E-mail: <a href="mailto:privacy@happyalmere.nl">privacy@happyalmere.nl</a>{$phone}</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Geen tracking of advertentienetwerken</h2>
            <p>Deze website gebruikt geen advertentiecookies, analytische trackers van derden of externe scripts. Ons beveiligingsbeleid blokkeert scripts zelfs technisch. Alleen wanneer je zelf inlogt plaatsen we een strikt noodzakelijke sessiecookie.</p>
        </article>
        <article class="info-card">
            <h2>Zoeken op HappyAlmere</h2>
            <p>Zoektermen, categorieën en stadsdelen worden op de server gebruikt om passende resultaten te tonen en worden niet aan jouw naam gekoppeld opgeslagen. Voer geen persoonsgegevens in het zoekveld in.</p>
        </article>
        <article class="info-card">
            <h2>Beveiliging &amp; eigen account</h2>
            <p>Wachtwoorden worden veilig versleuteld opgeslagen. Je kunt je account en opgeslagen favorieten op elk moment direct verwijderen via Mijn account.</p>
        </article>
    </div>
    <h2>Welke gegevens, waarom en hoe lang</h2>
    <table class="data-table">
        <thead><tr><th scope="col">Gegevens</th><th scope="col">Doel</th><th scope="col">Grondslag</th><th scope="col">Bewaartermijn</th></tr></thead>
        <tbody>{$tableRows}</tbody>
    </table>
    <h2>Wie verwerkt je gegevens nog meer</h2>
    <p><strong>STRATO GmbH</strong> (Duitsland) host deze website, de database en e-mail in onze opdracht, op basis van een verwerkersovereenkomst. Betaal je een partnerpakket online, dan verwerkt <strong>Mollie B.V.</strong> (Amsterdam) de betaling; Mollie ontvangt je betaalgegevens en is daar zelf verantwoordelijk voor. STRATO slaat de gegevens op in datacenters in Duitsland. De kaart van Almere tekenen we zelf: als je die bekijkt, gaat er niets naar een kaartaanbieder. Om een vermelding op de kaart te zetten, zoekt onze server het openbare adres ervan op bij PDOK, de adressendienst van de overheid. We verkopen of delen geen persoonsgegevens voor marketing.</p>
    <h2>Jouw rechten onder de AVG (GDPR)</h2>
    <p>Onder de Algemene Verordening Gegevensbescherming (AVG) heb je recht op inzage, rectificatie, verwijdering, beperking van en bezwaar tegen de verwerking van je persoonsgegevens, en op ontvangst van je gegevens in een bruikbaar formaat. Neem contact op via <a href="mailto:privacy@happyalmere.nl">privacy@happyalmere.nl</a>; we reageren binnen een maand. Via Mijn account download je zelf je gegevens en verwijder je zelf je account; facturen die we volgens de belastingwet moeten bewaren, blijven dan bewaard zonder koppeling aan je account.</p>
    <p>Ben je niet tevreden over hoe we met je gegevens omgaan, dan heb je het recht een klacht in te dienen bij de <a href="https://autoriteitpersoonsgegevens.nl/" rel="noopener noreferrer">Autoriteit Persoonsgegevens</a>.</p>
    <h2>Beveiligingsprobleem melden</h2>
    <p>Heb je een kwetsbaarheid gevonden? Meld die bij het contact in ons <a href="/.well-known/security.txt">security.txt</a>-bestand.</p>
    <section id="correctie" class="correction-box">
        <h2>Correctie of verwijdering aanvragen</h2>
        <p>Ben je eigenaar of vertegenwoordiger van een vermelde plek in Almere, klopt een beschrijving niet meer of wil je een vermelding laten verwijderen? Stuur een e-mail naar <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a> met de naam of webadres (URL) van de vermelding.</p>
        <p class="muted">Wij verwerken correcties en verwijderingsverzoeken kosteloos en doorgaans binnen 5 werkdagen.</p>
    </section>
    <p class="muted">Laatst bijgewerkt: december 2026.</p>
    <div class="page-actions">
        <a class="button" href="/">Terug naar overzicht</a>
        <a class="reset-link" href="/over">Over HappyAlmere</a>
    </div>
</section>
HTML;
}

function view_not_found(): string
{
    $eyebrow = e(t('not_found_eyebrow'));
    $h1 = e(t('not_found_h1'));
    $p = e(t('not_found_p'));
    $cta = e(t('not_found_cta'));
    $act = e(t('not_found_act'));
    $about = e(t('footer_about'));
    $aboutPath = e(happy_route_path('about'));
    return <<<HTML
<section class="wrap section">
    <div class="not-found-card">
        <p class="eyebrow page-eyebrow">{$eyebrow}</p>
        <h1>{$h1}</h1>
        <p class="muted">{$p}</p>
        <div class="page-actions">
            <a class="button" href="/">{$cta}</a>
            <a class="reset-link" href="/?category=activiteiten">{$act}</a>
            <a class="reset-link" href="{$aboutPath}">{$about}</a>
        </div>
    </div>
</section>
HTML;
}

function view_access_denied(): string
{
    $eyebrow = e(t('forbidden_eyebrow'));
    $h1 = e(t('forbidden_h1'));
    $p = e(t('forbidden_p'));
    $cta = e(t('not_found_cta'));
    $acct = e(t('forbidden_account'));
    return <<<HTML
<section class="wrap section">
    <div class="not-found-card">
        <p class="eyebrow page-eyebrow">{$eyebrow}</p>
        <h1>{$h1}</h1>
        <p class="muted">{$p}</p>
        <div class="page-actions">
            <a class="button" href="/">{$cta}</a>
            <a class="reset-link" href="/account">{$acct}</a>
        </div>
    </div>
</section>
HTML;
}

function view_login(?string $error, ?string $status, string $email, string $returnUrl, bool $canReset = false): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow"><?= e(t('login_eyebrow')) ?></p>
        <h1><?= e(t('login_title')) ?></h1>
        <p class="muted"><?= e(t('login_lead')) ?></p>
        <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/account/login" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="returnUrl" value="<?= e($returnUrl) ?>">
            <div class="form-field">
                <label for="email"><?= e(t('field_email')) ?></label>
                <input id="email" name="email" type="email" required autocomplete="email" maxlength="190" value="<?= e($email) ?>">
            </div>
            <div class="form-field">
                <label for="passphrase"><?= e(t('field_password')) ?></label>
                <input id="passphrase" name="passphrase" type="password" required autocomplete="current-password" maxlength="128">
            </div>
            <button type="submit" class="button"><?= e(t('login_title')) ?></button>
        </form>
        <div class="page-actions">
            <?php if ($canReset): ?><a class="reset-link" href="/account/wachtwoord-vergeten"><?= e(t('login_forgot_link')) ?></a><?php endif; ?>
            <a class="reset-link" href="/account/register?returnUrl=<?= rawurlencode($returnUrl) ?>"><?= e(t('login_register_link')) ?></a>
        </div>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_login_code(?string $error): string
{
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow">Inloggen · stap 2 van 2</p>
        <h1>Vul je code in</h1>
        <p class="muted">Open de authenticator-app op je telefoon en vul de 6 cijfers bij HappyAlmere in. Geen telefoon bij de hand? Gebruik een van je herstelcodes.</p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/account/login/code" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
            <div class="form-field">
                <label for="code">Code of herstelcode</label>
                <input id="code" name="code" type="text" required autocomplete="one-time-code" maxlength="30" autocapitalize="none" spellcheck="false">
            </div>
            <button type="submit" class="button">Inloggen</button>
        </form>
        <div class="page-actions"><a class="reset-link" href="/account/login">Opnieuw beginnen</a></div>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_two_factor_setup(?string $error, string $secret, string $email): string
{
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow">Beveiliging</p>
        <h1>Tweestapslogin instellen</h1>
        <p class="muted">Als beheerder log je in met je wachtwoord én een code van je telefoon. Zo komt iemand die alleen je wachtwoord kent er niet in.</p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <ol class="setup-steps">
            <li>Installeer een authenticator-app, bijvoorbeeld Google Authenticator of Microsoft Authenticator.</li>
            <li>Voeg in de app een account toe en scan deze QR-code.
                <?= happy_qr_svg(happy_totp_uri($secret, $email), 'QR-code voor je authenticator-app') ?>
                Kun je niet scannen? Typ dan deze sleutel over: <code><?= e(implode(' ', str_split($secret, 4))) ?></code></li>
            <li>Vul je wachtwoord en de 6 cijfers uit de app in.</li>
        </ol>
        <form method="post" action="/account/tweestaps" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
            <div class="form-field">
                <label for="cur-pass">Huidig wachtwoord</label>
                <input id="cur-pass" name="currentPassphrase" type="password" required autocomplete="current-password" maxlength="128">
            </div>
            <div class="form-field">
                <label for="code">Code uit de app</label>
                <input id="code" name="code" type="text" required autocomplete="one-time-code" inputmode="numeric" maxlength="7">
            </div>
            <button type="submit" class="button">Inschakelen</button>
        </form>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_recovery_codes(array $codes): string
{
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow">Beveiliging</p>
        <h1>Bewaar je herstelcodes</h1>
        <div class="alert-success" role="status">Tweestapslogin staat aan.</div>
        <p>Met een herstelcode log je in als je je telefoon kwijt bent. Elke code werkt één keer. Bewaar ze in een wachtwoordmanager of op papier: <strong>je ziet ze alleen nu</strong>.</p>
        <ul class="recovery-codes">
            <?php foreach ($codes as $code): ?><li><code><?= e($code) ?></code></li><?php endforeach; ?>
        </ul>
        <div class="page-actions"><a class="button" href="/account">Ik heb ze bewaard</a></div>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_two_factor_manage(?string $error, int $codesLeft): string
{
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow">Beveiliging</p>
        <h1>Tweestapslogin staat aan</h1>
        <p class="muted">Je hebt nog <?= $codesLeft ?> herstelcode<?= $codesLeft === 1 ? '' : 's' ?>. Krijg je een nieuwe telefoon? Schakel tweestapslogin dan uit en stel het op de nieuwe telefoon opnieuw in.</p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/account/tweestaps" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
            <div class="form-field">
                <label for="cur-pass">Huidig wachtwoord</label>
                <input id="cur-pass" name="currentPassphrase" type="password" required autocomplete="current-password" maxlength="128">
            </div>
            <div class="form-field">
                <label for="code">Code uit de app of herstelcode</label>
                <input id="code" name="code" type="text" required autocomplete="one-time-code" maxlength="30" autocapitalize="none" spellcheck="false">
            </div>
            <div class="page-actions">
                <button type="submit" name="action" value="codes" class="button-secondary">Nieuwe herstelcodes maken</button>
                <button type="submit" name="action" value="off" class="button-danger">Uitschakelen</button>
            </div>
        </form>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_forgot_password(?string $error, bool $sent, string $email): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow"><?= e(t('login_eyebrow')) ?></p>
        <h1><?= e(t('forgot_title')) ?></h1>
        <?php if ($sent): ?>
            <div class="alert-success" role="status"><?= e(t('forgot_sent')) ?></div>
        <?php else: ?>
            <p class="muted"><?= e(t('forgot_lead')) ?></p>
            <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="/account/wachtwoord-vergeten" class="stack-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <div class="form-field">
                    <label for="email"><?= e(t('field_email')) ?></label>
                    <input id="email" name="email" type="email" required autocomplete="email" maxlength="190" value="<?= e($email) ?>">
                </div>
                <button type="submit" class="button"><?= e(t('forgot_btn')) ?></button>
            </form>
        <?php endif; ?>
        <div class="page-actions">
            <a class="reset-link" href="/account/login"><?= e(t('forgot_back')) ?></a>
        </div>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

/** With a token: the confirm button. Without: explanation and a new message on request. */
function view_confirm_email(string $email, ?string $token, ?string $status, ?string $error): string
{
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow"><?= e(t('login_eyebrow')) ?></p>
        <h1><?= e(t('confirm_title')) ?></h1>
        <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <p class="muted"><?= e(t($token === null ? 'confirm_lead' : 'confirm_ask', ['email' => $email])) ?></p>
        <form method="post" action="/account/email-bevestigen" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
            <?php if ($token !== null): ?><input type="hidden" name="token" value="<?= e($token) ?>"><?php endif; ?>
            <button type="submit" class="button"><?= e(t($token === null ? 'confirm_resend' : 'confirm_btn')) ?></button>
        </form>
        <?php if ($token === null): ?>
            <p class="muted"><?= e(t('confirm_wrong')) ?></p>
            <div class="page-actions"><a class="reset-link" href="/account"><?= e(t('nav_account')) ?></a></div>
        <?php endif; ?>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_confirm_notice(PDO $pdo, array $user): string
{
    return happy_must_confirm_email($pdo, $user)
        ? '<div class="wrap section"><p class="alert-error" role="note">' . e(t('confirm_notice')) . ' <a href="/account/email-bevestigen">' . e(t('confirm_title')) . '</a></p></div>'
        : '';
}

function view_reset_password(?string $error, string $token): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow"><?= e(t('login_eyebrow')) ?></p>
        <h1><?= e(t('reset_title')) ?></h1>
        <p class="muted"><?= e(t('reset_lead')) ?></p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/account/wachtwoord-herstellen" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="form-field">
                <label for="new-pass"><?= e(t('account_pw_new')) ?></label>
                <input id="new-pass" name="newPassphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128" aria-describedby="new-pass-hint">
                <span class="field-hint" id="new-pass-hint"><?= e(t('password_hint')) ?></span>
            </div>
            <div class="form-field">
                <label for="cnf-pass"><?= e(t('account_pw_cnf')) ?></label>
                <input id="cnf-pass" name="confirmPassphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
            </div>
            <button type="submit" class="button"><?= e(t('reset_btn')) ?></button>
        </form>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_register(?string $error, string $email, string $returnUrl): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow"><?= e(t('register_eyebrow')) ?></p>
        <h1><?= e(t('register_title')) ?></h1>
        <p class="muted"><?= e(t('register_lead')) ?></p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/account/register" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="returnUrl" value="<?= e($returnUrl) ?>">
            <div class="form-field">
                <label for="email"><?= e(t('field_email')) ?></label>
                <input id="email" name="email" type="email" required autocomplete="email" maxlength="190" value="<?= e($email) ?>">
            </div>
            <div class="form-field">
                <label for="passphrase"><?= e(t('field_password')) ?></label>
                <input id="passphrase" name="passphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
                <span class="field-hint"><?= e(t('password_hint')) ?></span>
            </div>
            <div class="form-field">
                <label for="confirmPassphrase"><?= e(t('field_confirm_password')) ?></label>
                <input id="confirmPassphrase" name="confirmPassphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
            </div>
            <?= happy_rules_hint(happy_is_en() ? 'By creating an account' : 'Door een account te maken') ?>
            <button type="submit" class="button"><?= e(t('register_title')) ?></button>
        </form>
        <div class="page-actions">
            <a class="reset-link" href="/account/login?returnUrl=<?= rawurlencode($returnUrl) ?>"><?= e(t('register_login_link')) ?></a>
        </div>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_account(array $user, array $favorites, ?string $status, ?string $error): string
{
    $csrf = happy_csrf_token();
    $favCount = count($favorites);
    ob_start();
    ?>
<section class="wrap section">
    <div class="account-header">
        <div>
            <p class="eyebrow page-eyebrow"><?= e($user['role'] === 'admin' ? t('account_role_admin') : t('account_role_user')) ?></p>
            <h1><?= e(t('login_eyebrow')) ?></h1>
            <p class="muted"><?= e($user['email']) ?></p>
        </div>
        <div class="page-actions">
            <a class="button" href="/portal"><?= e(t('portal_title')) ?></a>
            <?php if ($user['role'] === 'admin'): ?>
                <a class="button-secondary" href="/account/tweestaps">Tweestapslogin</a>
                <a class="button-secondary" href="/admin/moderatie"><?= e(t('account_mod_queue')) ?></a>
                <a class="button-secondary" href="/admin/plekken"><?= e(t('account_manage_spots')) ?></a>
                <a class="button-secondary" href="/admin/agenda"><?= e(t('events_manage')) ?></a>
                <a class="button-secondary" href="/admin/statistieken"><?= e(t('insights_manage')) ?></a>
                <a class="button-secondary" href="/admin/partners"><?= e(t('partner_manage')) ?></a>
            <?php endif; ?>
            <a class="button-secondary" href="/"><?= e(t('section_discover')) ?></a>
            <form method="post" action="/account/logout" class="inline-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <button type="submit" class="button-secondary"><?= e(t('account_logout')) ?></button>
            </form>
        </div>
    </div>

    <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <section class="section">
        <div class="section-head">
            <h2><?= e(t('account_fav_h2')) ?></h2>
            <span class="tag"><?= $favCount ?></span>
        </div>
        <?php if ($favCount === 0): ?>
            <div class="empty-state">
                <p><?= e(t('account_fav_empty')) ?></p>
                <a class="button" href="/"><?= e(t('account_fav_cta')) ?></a>
            </div>
        <?php else: ?>
            <div class="cards detail-related">
                <?php foreach ($favorites as $item): ?>
                    <div class="favorite-card-wrap">
                        <?= render_card_html($item) ?>
                        <form method="post" action="/account/favoriet/<?= rawurlencode($item['slug']) ?>" class="favorite-remove-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="returnUrl" value="/account">
                            <button type="submit" class="link-button"><?= e(t('account_fav_remove')) ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="account-grid">
        <article class="info-card">
            <h2><?= e(t('account_pw_h2')) ?></h2>
            <form method="post" action="/account/wachtwoord" class="stack-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <div class="form-field">
                    <label for="cur-pass"><?= e(t('account_pw_cur')) ?></label>
                    <input id="cur-pass" name="currentPassphrase" type="password" required autocomplete="current-password" maxlength="128">
                </div>
                <div class="form-field">
                    <label for="new-pass"><?= e(t('account_pw_new')) ?></label>
                    <input id="new-pass" name="newPassphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
                    <span class="field-hint"><?= e(t('password_hint')) ?></span>
                </div>
                <div class="form-field">
                    <label for="cnf-pass"><?= e(t('account_pw_cnf')) ?></label>
                    <input id="cnf-pass" name="confirmPassphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
                </div>
                <button type="submit" class="button"><?= e(t('account_pw_save')) ?></button>
            </form>
        </article>

        <article class="info-card">
            <h2><?= e(t('account_export_h2')) ?></h2>
            <p class="muted"><?= e(t('account_export_p')) ?></p>
            <form method="post" action="/account/gegevens" class="stack-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <div class="form-field">
                    <label for="export-pass"><?= e(t('account_del_label')) ?></label>
                    <input id="export-pass" name="exportPassphrase" type="password" required autocomplete="current-password" maxlength="128">
                </div>
                <button type="submit" class="button"><?= e(t('account_export_btn')) ?></button>
            </form>
        </article>

        <article class="info-card danger-box">
            <h2><?= e(t('account_del_h2')) ?></h2>
            <p class="muted"><?= e(t('account_del_p')) ?></p>
            <form method="post" action="/account/verwijderen" class="stack-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <div class="form-field">
                    <label for="del-pass"><?= e(t('account_del_label')) ?></label>
                    <input id="del-pass" name="confirmPassphrase" type="password" required autocomplete="current-password" maxlength="128">
                </div>
                <button type="submit" class="button-danger"><?= e(t('account_del_btn')) ?></button>
            </form>
        </article>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_portal(array $submissions, array $claims, array $ownedListings, array $orders, ?string $status, array $edits = [], bool $canEdit = false, array $invoices = [], array $events = [], bool $canPhoto = false): string
{
    $csrf = happy_csrf_token();
    $ownedCount = count($ownedListings);
    $orderCount = count($orders);
    ob_start();
    ?>
<section class="wrap section">
    <div class="account-header">
        <div>
            <p class="eyebrow page-eyebrow"><?= e(t('portal_eyebrow')) ?></p>
            <h1><?= e(t('portal_title')) ?></h1>
            <p class="muted"><?= e(t('portal_lead')) ?></p>
        </div>
        <div class="page-actions">
            <a class="button" href="/portal/aanmelden"><?= e(t('portal_new_btn')) ?></a>
            <a class="button-secondary" href="/portal/partner"><?= e(t('portal_partner_cta')) ?></a>
            <a class="button-secondary" href="/portal/agenda/nieuw"><?= e(t('events_submit_cta')) ?></a>
            <a class="button-secondary" href="/account"><?= e(t('nav_account')) ?></a>
        </div>
    </div>

    <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>

    <section class="section">
        <div class="section-head">
            <h2><?= e(t('portal_owned_h2')) ?></h2>
            <span class="tag"><?= $ownedCount ?></span>
        </div>
        <p class="muted"><?= e(t('portal_owned_lead')) ?></p>
        <?php if ($ownedCount === 0): ?>
            <p class="muted"><?= e(t('portal_owned_empty')) ?></p>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($ownedListings as $own): ?>
                    <?php
                    $ownTitle = happy_is_en() && !empty($own['title_en']) ? $own['title_en'] : $own['title'];
                    $vTotal = (int) ($own['total_views'] ?? 0);
                    $vNl = (int) ($own['nl_views'] ?? 0);
                    $vEn = (int) ($own['en_views'] ?? 0);
                    $clicks = (int) ($own['total_clicks'] ?? 0);
                    $ctr = $vTotal > 0 ? number_format(($clicks / $vTotal) * 100, 1) : '0.0';
                    ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e($own['district']) ?> · <?= e(happy_category_display_name($own['category'])) ?></span>
                            <span class="status-pill status-approved"><?= e(t('verified_owner_badge')) ?></span>
                        </div>
                        <h3><?= e($ownTitle) ?></h3>
                        <p>
                            <strong><?= $vTotal ?></strong> views (NL: <?= $vNl ?> / EN: <?= $vEn ?>) ·
                            <strong><?= $clicks ?></strong> website kliks (<?= e($ctr) ?>% CTR · 30d)
                        </p>
                        <div class="page-actions">
                            <a class="reset-link" href="/ontdek/<?= rawurlencode((string) $own['slug']) ?>">Bekijk live vermelding →</a>
                            <?php if ($canEdit): ?>
                                <a class="reset-link" href="/portal/plek/<?= rawurlencode((string) $own['slug']) ?>/bewerken">Vermelding bewerken</a>
                            <?php else: ?>
                                <a class="reset-link" href="/portal/claim/<?= rawurlencode((string) $own['slug']) ?>">Tekstwijziging doorgeven</a>
                            <?php endif; ?>
                            <?php if ($canPhoto): ?><a class="reset-link" href="/portal/plek/<?= rawurlencode((string) $own['slug']) ?>/fotos">Foto's</a><?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?= view_portal_listing_edits($edits) ?>
    <?= view_portal_events($events) ?>

    <section class="section">
        <div class="section-head">
            <h2>Mijn aangemelde plekken</h2>
            <span class="tag"><?= count($submissions) ?> <?= count($submissions) === 1 ? 'aanmelding' : 'aanmeldingen' ?></span>
        </div>
        <?php if (count($submissions) === 0): ?>
            <div class="empty-state">
                <p>Je hebt nog geen plekken aangemeld.</p>
                <a class="button" href="/portal/aanmelden">Eerste plek aanmelden</a>
            </div>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($submissions as $sub): ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e($sub['district']) ?> · <?= e(happy_category_display_name($sub['category'])) ?></span>
                            <span class="status-pill status-<?= e($sub['status']) ?>"><?= e(happy_status_label($sub['status'])) ?></span>
                        </div>
                        <h3><?= e($sub['title']) ?></h3>
                        <p><?= e($sub['description']) ?></p>
                        <?php if (!empty($sub['official_domain'])): ?>
                            <p class="muted">Website: <?= e($sub['official_domain']) ?></p>
                        <?php endif; ?>
                        <?= view_submission_details($sub) ?>
                        <?php if (!empty($sub['moderator_note'])): ?>
                            <p class="mod-note">Redactienotitie: <?= e($sub['moderator_note']) ?></p>
                        <?php endif; ?>
                        <div class="page-actions">
                            <?php if ($sub['status'] === 'approved' && !empty($sub['published_slug'])): ?>
                                <a class="reset-link" href="/ontdek/<?= rawurlencode($sub['published_slug']) ?>">Bekijk live vermelding →</a>
                            <?php endif; ?>
                            <?php if ($sub['status'] === 'pending'): ?>
                                <form method="post" action="/portal/aanmelding/<?= (int) $sub['id'] ?>/intrekken" class="inline-form">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <button type="submit" class="link-button">Aanmelding intrekken</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="section">
        <div class="section-head">
            <h2>Mijn claims &amp; wijzigingsverzoeken</h2>
            <span class="tag"><?= count($claims) ?> <?= count($claims) === 1 ? 'verzoek' : 'verzoeken' ?></span>
        </div>
        <?php if (count($claims) === 0): ?>
            <p class="muted">Geen lopende claims. Open een bestaande vermelding in Almere om een eigenaarsclaim of tekstwijziging in te dienen.</p>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($claims as $claim): ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e($claim['entry_slug']) ?> · <?= e($claim['claimant_role']) ?></span>
                            <span class="status-pill status-<?= e($claim['status']) ?>"><?= e(happy_status_label($claim['status'])) ?></span>
                        </div>
                        <p><?= e($claim['proposed_changes']) ?></p>
                        <?php if (!empty($claim['moderator_note'])): ?>
                            <p class="mod-note">Redactienotitie: <?= e($claim['moderator_note']) ?></p>
                        <?php endif; ?>
                        <?php if ($claim['status'] === 'pending'): ?>
                            <form method="post" action="/portal/claim/<?= (int) $claim['id'] ?>/intrekken" class="inline-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <button type="submit" class="link-button">Verzoek intrekken</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="section">
        <div class="section-head">
            <h2><?= e(t('portal_orders_h2')) ?></h2>
            <span class="tag"><?= $orderCount ?></span>
        </div>
        <?php if ($orderCount === 0): ?>
            <p class="muted"><?= e(t('portal_orders_empty')) ?></p>
            <div class="page-actions">
                <a class="button-secondary" href="/portal/partner"><?= e(t('portal_partner_cta')) ?></a>
            </div>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($orders as $ord): ?>
                    <?php $eur = number_format(((int) $ord['amount_cents']) / 100, 2, ',', '.'); ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e((string) $ord['invoice_reference']) ?> · <?= e((string) $ord['tier']) ?> (<?= (int) $ord['billing_months'] ?> mnd · €<?= e($eur) ?>)</span>
                            <span class="status-pill status-<?= e($ord['status'] === 'paid' ? 'approved' : ($ord['status'] === 'cancelled' ? 'rejected' : 'pending')) ?>"><?= e(happy_partner_status_label((string) $ord['status'])) ?></span>
                        </div>
                        <h3><?= e((string) $ord['entry_title']) ?></h3>
                        <?php if (!empty($ord['activated_until'])): ?>
                            <p class="muted">Actief t/m <?= e((string) $ord['activated_until']) ?></p>
                        <?php endif; ?>
                        <?= view_invoice_links($invoices[(int) $ord['id']] ?? [], '/portal/factuur/') ?>
                        <?php if ($ord['status'] === 'requested' && happy_mollie_enabled()): ?>
                            <?php $gross = number_format(happy_partner_gross_cents((int) $ord['amount_cents']) / 100, 2, ',', '.'); ?>
                            <form method="post" action="/portal/partner/<?= (int) $ord['id'] ?>/betalen" class="page-actions">
                                <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
                                <button type="submit" class="button">Nu betalen · €<?= e($gross) ?> incl. <?= (int) happy_vat_rate_percent() ?>% btw (iDEAL via Mollie)</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>
    <?php
    return (string) ob_get_clean();
}

/** Address and opening hours of a submission, when filled in. */
function view_submission_details(array $sub): string
{
    $address = implode(', ', array_filter([$sub['street_address'] ?? '', $sub['postal_code'] ?? '']));
    return ($address !== '' ? '<p class="muted">Adres: ' . e($address) . '</p>' : '')
        . (!empty($sub['opening_hours_note']) ? '<p class="muted">Openingstijden: ' . e((string) $sub['opening_hours_note']) . '</p>' : '');
}

function view_portal_submit(array $input, ?string $error, bool $withDetails = false): string
{
    $csrf = happy_csrf_token();
    $cats = happy_valid_categories();
    $districts = happy_valid_districts();
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card portal-form-card">
        <p class="eyebrow page-eyebrow">Ondernemersportaal</p>
        <h1>Nieuwe plek in Almere aanmelden</h1>
        <p class="muted">Vul feitelijke, heldere informatie in. Na redactionele goedkeuring verschijnt jouw plek gratis op HappyAlmere.</p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/portal/aanmelden" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="form-field">
                <label for="title">Naam van de plek of onderneming</label>
                <input id="title" name="title" type="text" required minlength="3" maxlength="140" value="<?= e($input['title'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="category">Categorie</label>
                <select id="category" name="category" required>
                    <?php foreach ($cats as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= ($input['category'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="district">Stadsdeel in Almere</label>
                <select id="district" name="district" required>
                    <?php foreach ($districts as $dist): ?>
                        <option value="<?= e($dist) ?>" <?= ($input['district'] ?? '') === $dist ? 'selected' : '' ?>><?= e($dist) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="description">Korte feitelijke beschrijving</label>
                <textarea id="description" name="description" required minlength="20" maxlength="600" aria-describedby="description-hint"><?= e($input['description'] ?? '') ?></textarea>
                <span class="field-hint" id="description-hint">Beschrijf wat bezoekers hier vinden (min. 20 tekens, geen reclamekreet). Noem geen namen, telefoonnummers of andere persoonsgegevens.</span>
            </div>
            <div class="form-field">
                <label for="officialDomain">Officiële website (optioneel, alleen domeinnaam)</label>
                <input id="officialDomain" name="officialDomain" type="text" maxlength="100" placeholder="bijvoorbeeld: mijnplekalmere.nl" value="<?= e($input['officialDomain'] ?? '') ?>">
            </div>
            <?php if ($withDetails): ?>
                <div class="form-field">
                    <label for="streetAddress">Straat en huisnummer (optioneel)</label>
                    <input id="streetAddress" name="streetAddress" type="text" maxlength="160" aria-describedby="streetAddress-hint" value="<?= e($input['streetAddress'] ?? '') ?>">
                    <span class="field-hint" id="streetAddress-hint">Het adres dat bezoekers mogen zien. Vul geen privéadres in.</span>
                </div>
                <div class="form-field">
                    <label for="postalCode">Postcode (optioneel)</label>
                    <input id="postalCode" name="postalCode" type="text" maxlength="7" placeholder="bijvoorbeeld: 1315 TA" value="<?= e($input['postalCode'] ?? '') ?>">
                </div>
                <div class="form-field">
                    <label for="openingHoursNote">Openingstijden (optioneel)</label>
                    <input id="openingHoursNote" name="openingHoursNote" type="text" maxlength="220" placeholder="bijvoorbeeld: di t/m za 09:00 - 17:00" value="<?= e($input['openingHoursNote'] ?? '') ?>">
                </div>
            <?php endif; ?>
            <div class="form-field">
                <label for="contactNote">Opmerking voor de redactie (optioneel, niet publiek)</label>
                <input id="contactNote" name="contactNote" type="text" maxlength="300" aria-describedby="contactNote-hint" value="<?= e($input['contactNote'] ?? '') ?>">
                <span class="field-hint" id="contactNote-hint">Vul geen persoonsgegevens van anderen in. Wij nemen contact op via het e-mailadres van je account.</span>
            </div>
            <?= happy_rules_hint(happy_is_en() ? 'By sending this in' : 'Door dit in te dienen') ?>
            <div class="page-actions">
                <button type="submit" class="button">Aanmelding indienen</button>
                <a class="reset-link" href="/portal">Annuleren</a>
            </div>
        </form>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_portal_claim(array $entry, array $input, ?string $error): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card portal-form-card">
        <p class="eyebrow page-eyebrow">Claim of wijziging</p>
        <h1><?= e($entry['title']) ?></h1>
        <p class="muted">Ben je eigenaar of vertegenwoordiger van deze plek in <?= e($entry['district']) ?>? Geef hieronder aan wat er aangepast mag worden.</p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/portal/claim/<?= rawurlencode($entry['slug']) ?>" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="form-field">
                <label for="claimantRole">Jouw rol</label>
                <input id="claimantRole" name="claimantRole" type="text" required minlength="2" maxlength="80" placeholder="Bijv. Eigenaar, Medewerker, Vrijwilliger" value="<?= e($input['claimantRole'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="proposedChanges">Gewenste wijziging of toelichting</label>
                <textarea id="proposedChanges" name="proposedChanges" required minlength="15" maxlength="800" aria-describedby="proposedChanges-hint"><?= e($input['proposedChanges'] ?? '') ?></textarea>
                <span class="field-hint" id="proposedChanges-hint">Noem geen persoonsgegevens van anderen, zoals namen of telefoonnummers.</span>
            </div>
            <?= happy_rules_hint(happy_is_en() ? 'By sending this in' : 'Door dit in te dienen') ?>
            <div class="page-actions">
                <button type="submit" class="button">Verzoek indienen</button>
                <a class="reset-link" href="/ontdek/<?= rawurlencode($entry['slug']) ?>">Terug naar vermelding</a>
            </div>
        </form>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_admin_moderation(array $pendingSubs, array $pendingClaims, array $pendingTips, array $auditEvents, ?string $status, array $listingEdits = [], array $photos = []): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="account-header">
        <div>
            <p class="eyebrow page-eyebrow">Beheerder · Redactie</p>
            <h1>Moderatie-wachtrij</h1>
            <p class="muted">Beoordeel ingediende plekken en wijzigingsverzoeken. Goedgekeurde aanmeldingen verschijnen direct op HappyAlmere.</p>
        </div>
        <div class="page-actions">
            <a class="button" href="/admin/plekken">Beheer alle plekken</a>
            <a class="button-secondary" href="/admin/agenda">Beheer agenda</a>
            <a class="button-secondary" href="/admin/statistieken">Statistieken</a>
            <a class="button-secondary" href="/admin/partners">Partners</a>
            <a class="button-secondary" href="/admin/systeem">Systeem</a>
            <a class="button-secondary" href="/portal">Ondernemersportaal</a>
            <a class="button-secondary" href="/account">Mijn account</a>
        </div>
    </div>

    <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>

    <section class="section">
        <div class="section-head">
            <h2>Nieuwe aanmeldingen in behandeling</h2>
            <span class="tag"><?= count($pendingSubs) ?></span>
        </div>
        <?php if (count($pendingSubs) === 0): ?>
            <p class="muted">Geen openstaande aanmeldingen op dit moment.</p>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($pendingSubs as $sub): ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e($sub['district']) ?> · <?= e(happy_category_display_name($sub['category'])) ?></span>
                            <span class="status-pill status-pending">In behandeling</span>
                        </div>
                        <h3><?= e($sub['title']) ?></h3>
                        <p><?= e($sub['description']) ?></p>
                        <?php if (!empty($sub['official_domain'])): ?>
                            <p class="muted">Website: <?= e($sub['official_domain']) ?></p>
                        <?php endif; ?>
                        <?= view_submission_details($sub) ?>
                        <?php if (!empty($sub['contact_note'])): ?>
                            <p class="muted">Opmerking indiener: <?= e($sub['contact_note']) ?></p>
                        <?php endif; ?>
                        <div class="mod-actions">
                            <form method="post" action="/admin/moderatie/aanmelding/<?= (int) $sub['id'] ?>/goedkeuren" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="text" name="moderatorNote" maxlength="400" placeholder="Optionele notitie bij goedkeuring">
                                <button type="submit" class="button">Goedkeuren &amp; publiceren</button>
                            </form>
                            <form method="post" action="/admin/moderatie/aanmelding/<?= (int) $sub['id'] ?>/afwijzen" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="text" name="moderatorNote" maxlength="400" required placeholder="Reden van afwijzing (zichtbaar voor indiener)">
                                <button type="submit" class="button-danger">Afwijzen</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="section">
        <div class="section-head">
            <h2>Eigenaarsclaims &amp; wijzigingsverzoeken</h2>
            <span class="tag"><?= count($pendingClaims) ?></span>
        </div>
        <?php if (count($pendingClaims) === 0): ?>
            <p class="muted">Geen openstaande claims op dit moment.</p>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($pendingClaims as $claim): ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e($claim['entry_slug']) ?> · <?= e($claim['claimant_role']) ?></span>
                            <span class="status-pill status-pending">In behandeling</span>
                        </div>
                        <p><?= e($claim['proposed_changes']) ?></p>
                        <?php $isOwner = $claim['owner_user_id'] !== null && (int) $claim['owner_user_id'] === (int) $claim['user_id']; ?>
                        <p class="muted">Verzoek van <?= e($claim['sender_email']) ?>. Huidige eigenaar: <?= $claim['owner_user_id'] === null ? 'geen' : ($isOwner ? 'de indiener zelf' : e($claim['owner_email'])) ?>.</p>
                        <div class="mod-actions">
                            <?php if (!$isOwner): ?>
                            <form method="post" action="/admin/moderatie/claim/<?= (int) $claim['id'] ?>/goedkeuren" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <?php if ($claim['owner_user_id'] !== null): ?>
                                    <label><input type="checkbox" name="replaceOwner" value="1" required> Vervang de huidige eigenaar</label>
                                <?php endif; ?>
                                <input type="text" name="moderatorNote" maxlength="400" aria-label="Notitie bij goedkeuring" placeholder="Notitie bij goedkeuring">
                                <button type="submit" class="button">Goedkeuren als eigenaar</button>
                            </form>
                            <?php endif; ?>
                            <form method="post" action="/admin/moderatie/claim/<?= (int) $claim['id'] ?>/verwerkt" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="text" name="moderatorNote" maxlength="400" aria-label="Notitie bij de verwerkte wijziging" placeholder="Notitie bij de wijziging">
                                <button type="submit" class="button-secondary">Alleen wijziging verwerkt</button>
                            </form>
                            <form method="post" action="/admin/moderatie/claim/<?= (int) $claim['id'] ?>/afwijzen" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="text" name="moderatorNote" maxlength="400" required placeholder="Reden van afwijzing (zichtbaar voor indiener)">
                                <button type="submit" class="button-danger">Afwijzen</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?= view_moderation_listing_edits($listingEdits) ?>
    <?= view_moderation_photos($photos) ?>

    <section class="section">
        <div class="section-head">
            <h2>Snelle correctietips van bezoekers</h2>
            <span class="tag"><?= count($pendingTips) ?></span>
        </div>
        <?php if (count($pendingTips) === 0): ?>
            <p class="muted">Geen openstaande correctietips op dit moment.</p>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($pendingTips as $tip): ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><a href="/ontdek/<?= rawurlencode((string) $tip['entry_slug']) ?>"><?= e((string) $tip['entry_title']) ?></a> · <?= e((string) $tip['tip_type']) ?></span>
                            <span class="status-pill status-pending">Anonieme tip</span>
                        </div>
                        <p><?= e((string) $tip['message']) ?></p>
                        <div class="mod-actions">
                            <form method="post" action="/admin/moderatie/tip/<?= (int) $tip['id'] ?>/verwerkt" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="text" name="moderatorNote" maxlength="400" placeholder="Optionele redactionele notitie">
                                <button type="submit" class="button">Markeer verwerkt</button>
                            </form>
                            <form method="post" action="/admin/moderatie/tip/<?= (int) $tip['id'] ?>/afwijzen" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="text" name="moderatorNote" maxlength="400" placeholder="Reden (optioneel)">
                                <button type="submit" class="button-danger">Afwijzen</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="section">
        <div class="section-head">
            <h2>Recent auditlogboek</h2>
            <span class="tag"><?= count($auditEvents) ?></span>
        </div>
        <?php if (count($auditEvents) === 0): ?>
            <p class="muted">Nog geen auditgebeurtenissen.</p>
        <?php else: ?>
            <div class="audit-list">
                <?php foreach ($auditEvents as $ev): ?>
                    <div class="audit-row">
                        <span class="audit-action"><?= e($ev['action']) ?></span>
                        <span class="audit-summary"><?= e($ev['summary']) ?></span>
                        <span class="audit-time"><?= e((string) $ev['created_at']) ?> UTC</span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_admin_entries(array $entries, ?string $query, string $visibility, ?string $status): string
{
    $csrf = happy_csrf_token();
    $count = count($entries);
    ob_start();
    ?>
<section class="wrap section">
    <div class="account-header">
        <div>
            <p class="eyebrow page-eyebrow">Beheerder · Inhoudsbeheer</p>
            <h1>Beheer Almeerse plekken</h1>
            <p class="muted">Voeg nieuwe plekken toe, pas teksten aan bij correctieverzoeken of verberg een vermelding met één klik.</p>
        </div>
        <div class="page-actions">
            <a class="button" href="/admin/plekken/nieuw">+ Nieuwe plek toevoegen</a>
            <a class="button-secondary" href="/admin/moderatie">Moderatie-wachtrij</a>
            <a class="button-secondary" href="/account">Mijn account</a>
        </div>
    </div>

    <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>

    <form method="get" action="/admin/plekken" class="mod-form" role="search">
        <input type="text" name="q" maxlength="100" value="<?= e($query) ?>" placeholder="Zoek op titel, slug, wijk of categorie">
        <select name="status" aria-label="Filter op zichtbaarheid">
            <option value="all" <?= $visibility === 'all' ? 'selected' : '' ?>>Alle statussen</option>
            <option value="published" <?= $visibility === 'published' ? 'selected' : '' ?>>Alleen live</option>
            <option value="hidden" <?= $visibility === 'hidden' ? 'selected' : '' ?>>Alleen verborgen</option>
        </select>
        <button type="submit" class="button">Filteren</button>
        <?php if (($query !== null && $query !== '') || $visibility !== 'all'): ?>
            <a class="reset-link" href="/admin/plekken">Reset</a>
        <?php endif; ?>
    </form>

    <section class="section">
        <div class="section-head">
            <h2>Vermeldingen</h2>
            <span class="tag"><?= $count ?> <?= $count === 1 ? 'plek' : 'plekken' ?></span>
        </div>

        <?php if ($count === 0): ?>
            <p class="muted">Geen vermeldingen gevonden voor dit filter.</p>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($entries as $entry): ?>
                    <?php
                        $isPub = ((int) $entry['is_published']) === 1;
                        $src = happy_extract_source($entry['description'] ?? '');
                    ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e($entry['district']) ?> · <?= e(happy_category_display_name($entry['category'])) ?></span>
                            <span class="status-pill <?= $isPub ? 'status-approved' : 'status-withdrawn' ?>"><?= $isPub ? 'Live' : 'Verborgen' ?></span>
                        </div>
                        <h3><?= e($entry['title']) ?></h3>
                        <p><?= e($src['clean']) ?></p>
                        <p class="muted">Slug: <code>/ontdek/<?= e($entry['slug']) ?></code><?= $src['domain'] ? ' · Bron: ' . e($src['domain']) : '' ?></p>
                        <div class="page-actions">
                            <a class="button-secondary" href="/admin/plekken/<?= (int) $entry['id'] ?>/bewerken">Bewerken</a>
                            <?php if ($isPub): ?>
                                <a class="reset-link" href="/ontdek/<?= rawurlencode($entry['slug']) ?>">Bekijk live →</a>
                            <?php endif; ?>
                            <form method="post" action="/admin/plekken/<?= (int) $entry['id'] ?>/zichtbaarheid" class="inline-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <button type="submit" class="link-button"><?= $isPub ? 'Verbergen (unpublish)' : 'Weer live zetten' ?></button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_admin_entry_form(?int $entryId, array $input, ?string $error): string
{
    $csrf = happy_csrf_token();
    $cats = happy_valid_categories();
    $districts = happy_valid_districts();
    $isEdit = $entryId !== null;
    $action = $isEdit ? '/admin/plekken/' . $entryId . '/bewerken' : '/admin/plekken/nieuw';
    $checked = !array_key_exists('isPublished', $input) || !empty($input['isPublished']);
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card portal-form-card">
        <p class="eyebrow page-eyebrow">Beheerder · Inhoudsbeheer</p>
        <h1><?= $isEdit ? 'Vermelding bewerken' : 'Nieuwe plek toevoegen' ?></h1>
        <p class="muted">Wijzigingen worden direct opgeslagen en gelogd in het auditlogboek.</p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e($action) ?>" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="form-field">
                <label for="title">Naam van de plek</label>
                <input id="title" name="title" type="text" required minlength="3" maxlength="180" value="<?= e($input['title'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="category">Categorie</label>
                <select id="category" name="category" required>
                    <?php foreach ($cats as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= ($input['category'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="district">Stadsdeel in Almere</label>
                <select id="district" name="district" required>
                    <?php foreach ($districts as $dist): ?>
                        <option value="<?= e($dist) ?>" <?= ($input['district'] ?? '') === $dist ? 'selected' : '' ?>><?= e($dist) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="description">Feitelijke Nederlandse beschrijving</label>
                <textarea id="description" name="description" required minlength="20" maxlength="800"><?= e($input['description'] ?? '') ?></textarea>
                <span class="field-hint">Zonder "Bron: ..." — vul het officiële domein apart in hieronder.</span>
            </div>
            <div class="form-field">
                <label for="titleEn">Engelse titel (optioneel voor happyalmere.com)</label>
                <input id="titleEn" name="titleEn" type="text" maxlength="180" placeholder="Laat leeg om de Nederlandse naam te gebruiken" value="<?= e($input['titleEn'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="descriptionEn">Engelse beschrijving (optioneel voor happyalmere.com)</label>
                <textarea id="descriptionEn" name="descriptionEn" maxlength="800" placeholder="Factual English summary (without Source: ...)"><?= e($input['descriptionEn'] ?? '') ?></textarea>
            </div>
            <div class="form-field">
                <label for="officialDomain">Officiële website (optioneel, alleen domeinnaam)</label>
                <input id="officialDomain" name="officialDomain" type="text" maxlength="100" placeholder="bijvoorbeeld: almere.nl" value="<?= e($input['officialDomain'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="streetAddress">Straat en huisnummer (optioneel, voor route &amp; Schema.org)</label>
                <input id="streetAddress" name="streetAddress" type="text" maxlength="160" placeholder="bijvoorbeeld: Esplanade 10" value="<?= e($input['streetAddress'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="postalCode">Postcode (optioneel)</label>
                <input id="postalCode" name="postalCode" type="text" maxlength="16" placeholder="bijvoorbeeld: 1315 TA" value="<?= e($input['postalCode'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="openingHoursNote">Openingstijden / toegang (NL, optioneel)</label>
                <input id="openingHoursNote" name="openingHoursNote" type="text" maxlength="220" placeholder="bijvoorbeeld: Dagelijks vrij toegankelijk" value="<?= e($input['openingHoursNote'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="openingHoursNoteEn">Opening hours note (EN, optional)</label>
                <input id="openingHoursNoteEn" name="openingHoursNoteEn" type="text" maxlength="220" placeholder="e.g. Open daily" value="<?= e($input['openingHoursNoteEn'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label><input type="checkbox" name="isFreeEntry" value="1" <?= !empty($input['isFreeEntry']) ? 'checked' : '' ?>> Gratis toegang / Free entry</label>
                <label><input type="checkbox" name="isFamilyFriendly" value="1" <?= !empty($input['isFamilyFriendly']) ? 'checked' : '' ?>> Kindvriendelijk / Family-friendly</label>
                <label><input type="checkbox" name="isWheelchairAccessible" value="1" <?= !empty($input['isWheelchairAccessible']) ? 'checked' : '' ?>> Rolstoeltoegankelijk / Wheelchair accessible</label>
            </div>
            <?php if ($isEdit): ?>
                <div class="form-field">
                    <label for="partnerTier">Lokale partner-status (optioneel)</label>
                    <select id="partnerTier" name="partnerTier">
                        <option value="free" <?= ($input['partnerTier'] ?? 'free') === 'free' ? 'selected' : '' ?>>Gratis vermelding (standaard)</option>
                        <option value="supporter" <?= ($input['partnerTier'] ?? '') === 'supporter' ? 'selected' : '' ?>>Lokale Partner (€9/mnd)</option>
                        <option value="featured" <?= ($input['partnerTier'] ?? '') === 'featured' ? 'selected' : '' ?>>Stadsdeel Partner — Uitgelicht (€19/mnd)</option>
                    </select>
                </div>
                <div class="form-field">
                    <label for="partnerUntil">Partner actief t/m (YYYY-MM-DD, optioneel)</label>
                    <input id="partnerUntil" name="partnerUntil" type="date" value="<?= e($input['partnerUntil'] ?? '') ?>">
                </div>
                <div class="form-field">
                    <label for="partnerTagline">Partner highlight-slogan (NL, optioneel)</label>
                    <input id="partnerTagline" name="partnerTagline" type="text" maxlength="180" value="<?= e($input['partnerTagline'] ?? '') ?>">
                </div>
                <div class="form-field">
                    <label for="partnerTaglineEn">Partner highlight tagline (EN, optional)</label>
                    <input id="partnerTaglineEn" name="partnerTaglineEn" type="text" maxlength="180" value="<?= e($input['partnerTaglineEn'] ?? '') ?>">
                </div>
                <div class="form-field">
                    <label for="partnerCtaLabel">Aangepaste website-knoptekst (optioneel, bijv. Reserveer een tafel)</label>
                    <input id="partnerCtaLabel" name="partnerCtaLabel" type="text" maxlength="60" value="<?= e($input['partnerCtaLabel'] ?? '') ?>">
                </div>
                <div class="form-field">
                    <span>Themagidsen (tags voor /gids/* en /guide/*):</span>
                    <?php $curTags = is_array($input['guideTags'] ?? null) ? $input['guideTags'] : []; ?>
                    <?php foreach (happy_guide_catalog() as $gTag => $gMeta): ?>
                        <label>
                            <input type="checkbox" name="guideTags[]" value="<?= e($gTag) ?>" <?= in_array($gTag, $curTags, true) ? 'checked' : '' ?>>
                            <?= e($gMeta['name_nl']) ?> (<?= e($gTag) ?>)
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="form-field">
                <label>
                    <input type="checkbox" name="isPublished" value="1" <?= $checked ? 'checked' : '' ?>>
                    Direct publiek zichtbaar op HappyAlmere (inclusief sitemap.xml)
                </label>
            </div>
            <div class="page-actions">
                <button type="submit" class="button"><?= $isEdit ? 'Wijzigingen opslaan' : 'Plek opslaan' ?></button>
                <a class="reset-link" href="/admin/plekken">Terug naar overzicht</a>
            </div>
        </form>
        <?php if ($isEdit && !empty($input['ownerUserId'])): ?>
            <div class="detail-notice">
                <p class="muted"><strong>Geverifieerde eigenaar gekoppeld</strong> (account #<?= (int) $input['ownerUserId'] ?>, sinds <?= e((string) ($input['ownerVerifiedAt'] ?? '')) ?> UTC).</p>
                <form method="post" action="/admin/plekken/<?= (int) $entryId ?>/eigenaar-loskoppelen" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <button type="submit" class="link-button">Eigenaar loskoppelen</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function render_event_card_html(array $ev): string
{
    $locEv = happy_localized_entry($ev);
    $artClass = happy_category_art_class($ev['category'] ?? '');
    $catLabel = happy_category_display_name($ev['category'] ?? '');
    $iconKey = happy_resolve_icon_key($ev);
    $svg = happy_render_venue_icon_svg($iconKey);
    $detailUrl = happy_route_path('event_detail', null, (string) $ev['slug']);
    $when = happy_format_event_schedule($ev);

    ob_start();
    ?>
<article class="card">
    <div class="art <?= e($artClass) ?>" aria-hidden="true">
        <span class="art-badge" data-icon="<?= e($iconKey) ?>"><?= $svg ?></span>
    </div>
    <div class="card-body">
        <div class="card-meta">
            <p class="eyebrow"><?= e($ev['district']) ?> · <?= e($catLabel) ?></p>
            <span class="card-badge"><?= e(!empty($ev['is_recurring_weekly']) ? (happy_is_en() ? 'Recurring' : 'Terugkerend') : substr((string) $ev['starts_at'], 0, 10)) ?></span>
        </div>
        <h3><a class="card-link" href="<?= e($detailUrl) ?>"><?= e($locEv['title']) ?></a></h3>
        <p class="muted"><strong><?= e($when) ?></strong> · <?= e($ev['venue_name']) ?></p>
        <p><?= e($locEv['description']) ?></p>
        <div class="card-footer">
            <a class="card-more" href="<?= e($detailUrl) ?>"><?= e(t('card_more')) ?></a>
        </div>
    </div>
</article>
    <?php
    return (string) ob_get_clean();
}

function view_events(array $events, array $districts, ?string $category, ?string $district): string
{
    $cfg = happy_load_config();
    $portalOn = (bool) ($cfg['portal_enabled'] ?? true);
    $basePath = happy_route_path('events');
    $upcoming = array_values(array_filter($events, static fn(array $r): bool => empty($r['is_recurring_weekly'])));
    $recurring = array_values(array_filter($events, static fn(array $r): bool => !empty($r['is_recurring_weekly'])));
    $count = count($events);
    $cats = happy_valid_categories();
    $buildEvtUrl = static function (array $p) use ($basePath): string {
        $clean = array_filter($p, static fn($v): bool => $v !== null && $v !== '');
        return $clean === [] ? $basePath : $basePath . '?' . http_build_query($clean);
    };

    ob_start();
    ?>
<section class="hero">
    <div class="wrap hero-inner">
        <p class="eyebrow"><?= e(t('events_eyebrow')) ?></p>
        <h1><?= e(t('events_h1')) ?></h1>
        <p class="hero-lead"><?= e(t('events_lead')) ?></p>
        <?php if ($portalOn): ?>
            <div class="page-actions">
                <a class="button" href="/portal/agenda/nieuw"><?= e(t('events_submit_cta')) ?></a>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="wrap section section-categories">
    <div class="section-head">
        <h2><?= e(t('section_mood')) ?></h2>
        <?php if ($category || $district): ?>
            <a class="reset-link" href="<?= e($basePath) ?>"><?= e(t('filter_clear')) ?></a>
        <?php endif; ?>
    </div>
    <div class="categories">
        <?php foreach ($cats as $slug => $label): ?>
            <a class="<?= $category === $slug ? 'is-active' : '' ?>"
               href="<?= e($buildEvtUrl(['category' => $slug, 'district' => $district])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        <a class="<?= !$category && !$district ? 'is-active' : '' ?>" href="<?= e($basePath) ?>"><?= e(t('cat_all')) ?></a>
    </div>
    <div class="districts" role="region" aria-label="<?= e(t('district_label')) ?>">
        <span class="districts-label"><?= e(t('district_label')) ?></span>
        <a class="<?= !$district ? 'is-active' : '' ?>" href="<?= e($buildEvtUrl(['category' => $category])) ?>"><?= e(t('district_all')) ?></a>
        <?php foreach ($districts as $d): ?>
            <a class="<?= ($district !== null && strcasecmp($district, $d) === 0) ? 'is-active' : '' ?>"
               href="<?= e($buildEvtUrl(['category' => $category, 'district' => $d])) ?>"><?= e(happy_district_display_name($d)) ?></a>
        <?php endforeach; ?>
    </div>
</section>

<?php if (count($upcoming) > 0): ?>
<section class="wrap section">
    <div class="section-head">
        <h2><?= e(t('events_upcoming_h2')) ?></h2>
        <span class="tag"><?= count($upcoming) ?> <?= e(count($upcoming) === 1 ? t('event_singular') : t('event_plural')) ?></span>
    </div>
    <div class="cards detail-related">
        <?php foreach ($upcoming as $ev): ?>
            <?= render_event_card_html($ev) ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="wrap section">
    <div class="section-head">
        <h2><?= e(t('events_recurring_h2')) ?></h2>
        <span class="tag"><?= count($recurring) ?> <?= e(count($recurring) === 1 ? t('event_singular') : t('event_plural')) ?></span>
    </div>
    <?php if ($count === 0): ?>
        <div class="empty-state">
            <p><?= e(t('events_empty')) ?></p>
            <a class="button" href="<?= e($basePath) ?>"><?= e(t('cat_all')) ?></a>
        </div>
    <?php else: ?>
        <div class="cards detail-related">
            <?php foreach ($recurring as $ev): ?>
                <?= render_event_card_html($ev) ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_event_detail(array $ev): string
{
    $cfg = happy_load_config();
    $locEv = happy_localized_entry($ev);
    $artClass = happy_category_art_class($ev['category'] ?? '');
    $catLabel = happy_category_display_name($ev['category'] ?? '');
    $iconKey = happy_resolve_icon_key($ev);
    $svg = happy_render_venue_icon_svg($iconKey);
    $when = happy_format_event_schedule($ev);
    $eventsIndex = happy_route_path('events');
    $canonical = rtrim((string) $cfg['site_url'], '/') . happy_route_path('event_detail', null, (string) $ev['slug']);
    $startIso = happy_event_start_iso($ev);
    $domain = !empty($ev['official_domain']) && happy_is_valid_public_domain((string) $ev['official_domain'])
        ? strtolower((string) $ev['official_domain'])
        : null;

    ob_start();
    ?>
<section class="wrap section detail-page">
    <nav class="detail-breadcrumb" aria-label="<?= e(t('breadcrumb_label')) ?>">
        <a href="<?= e($eventsIndex) ?>"><?= e(t('events_back')) ?></a>
        <span aria-hidden="true">·</span>
        <a href="<?= e($eventsIndex . '?district=' . rawurlencode((string) $ev['district'])) ?>"><?= e($ev['district']) ?></a>
    </nav>

    <article class="detail-card" itemscope itemtype="https://schema.org/Event">
        <meta itemprop="url" content="<?= e($canonical) ?>">
        <meta itemprop="startDate" content="<?= e($startIso) ?>">
        <div class="detail-art <?= e($artClass) ?>" aria-hidden="true">
            <span class="art-badge detail-art-badge" data-icon="<?= e($iconKey) ?>"><?= $svg ?></span>
        </div>
        <div class="detail-body">
            <div class="detail-meta">
                <span class="detail-pill"><?= e($ev['district']) ?></span>
                <span class="detail-pill"><?= e($catLabel) ?></span>
            </div>
            <h1 itemprop="name"><?= e($locEv['title']) ?></h1>
            <p class="muted"><strong><?= e(t('events_when')) ?>:</strong> <?= e($when) ?></p>
            <p class="muted" itemprop="location" itemscope itemtype="https://schema.org/Place">
                <strong><?= e(t('events_venue')) ?>:</strong> <span itemprop="name"><?= e($ev['venue_name']) ?></span>
                <span itemprop="address" itemscope itemtype="https://schema.org/PostalAddress">
                    <meta itemprop="addressLocality" content="Almere">
                    <meta itemprop="addressRegion" content="Flevoland">
                    <meta itemprop="addressCountry" content="NL">
                </span>
            </p>
            <p class="detail-description" itemprop="description"><?= e($locEv['description']) ?></p>
            <div class="detail-notice">
                <p class="muted"><?= e(t('events_notice')) ?></p>
                <p class="detail-correction"><a href="<?= e(happy_route_path('responsibility')) ?>#melden"><?= e(t('report_illegal_link')) ?></a></p>
            </div>
            <div class="detail-actions">
                <?php if ($domain !== null): ?>
                    <a class="button" itemprop="sameAs" href="https://<?= e($domain) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('detail_official_btn', ['domain' => $domain])) ?></a>
                <?php endif; ?>
                <a class="button-secondary" href="<?= e($eventsIndex) ?>"><?= e(t('events_back')) ?></a>
                <a class="reset-link" href="/"><?= e(t('detail_all_spots')) ?></a>
            </div>
        </div>
    </article>
</section>
    <?php
    return (string) ob_get_clean();
}

/** $event is the stored row when an administrator edits an existing event. */
function view_event_submit_form(string $actionPath, bool $isAdmin, array $input, ?string $error, ?array $event = null): string
{
    $csrf = happy_csrf_token();
    $cats = happy_valid_categories();
    $districts = happy_valid_districts();
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card portal-form-card">
        <p class="eyebrow page-eyebrow"><?= $isAdmin ? 'Beheerder · Agenda' : e(t('portal_eyebrow')) ?></p>
        <h1><?= $event !== null ? 'Activiteit bewerken' : ($isAdmin ? 'Nieuwe activiteit toevoegen' : e(t('events_submit_cta'))) ?></h1>
        <p class="muted"><?= $event !== null ? 'Status: ' . e(happy_status_label((string) $event['status'])) . '. Opslaan verandert de status en het webadres niet.' : ($isAdmin ? 'Direct gepubliceerd op /agenda (NL) en /events (EN).' : 'Meld een lokaal evenement, markt of workshop in Almere aan. Na controle verschijnt het gratis in de agenda.') ?></p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="<?= e($actionPath) ?>" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="form-field">
                <label for="title">Titel van de activiteit (NL)</label>
                <input id="title" name="title" type="text" required minlength="3" maxlength="180" value="<?= e($input['title'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="titleEn">English title (optional for happyalmere.com)</label>
                <input id="titleEn" name="titleEn" type="text" maxlength="180" value="<?= e($input['titleEn'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="category">Categorie</label>
                <select id="category" name="category" required>
                    <?php foreach ($cats as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= ($input['category'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="district">Stadsdeel in Almere</label>
                <select id="district" name="district" required>
                    <?php foreach ($districts as $dist): ?>
                        <option value="<?= e($dist) ?>" <?= ($input['district'] ?? '') === $dist ? 'selected' : '' ?>><?= e($dist) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-field">
                <label for="venueName">Locatie / adres in Almere</label>
                <input id="venueName" name="venueName" type="text" required minlength="2" maxlength="160" value="<?= e($input['venueName'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="startsDate">Startdatum (YYYY-MM-DD)</label>
                <input id="startsDate" name="startsDate" type="date" required value="<?= e($input['startsDate'] ?? gmdate('Y-m-d', strtotime('+7 days'))) ?>">
            </div>
            <div class="form-field">
                <label for="startsTime">Starttijd (HH:MM)</label>
                <input id="startsTime" name="startsTime" type="time" required value="<?= e($input['startsTime'] ?? '10:00') ?>">
            </div>
            <div class="form-field">
                <label for="endsTime">Eindtijd (optioneel)</label>
                <input id="endsTime" name="endsTime" type="time" value="<?= e($input['endsTime'] ?? '') ?>">
                <span class="field-hint">Een eindtijd vóór de starttijd telt als de volgende dag.</span>
            </div>
            <div class="form-field">
                <label>
                    <input type="checkbox" name="isRecurring" value="1" <?= !empty($input['isRecurring']) ? 'checked' : '' ?>>
                    Wekelijks / terugkerende activiteit (verloopt niet automatisch)
                </label>
            </div>
            <div class="form-field">
                <label>
                    <input type="checkbox" name="timesVary" value="1" aria-describedby="timesVary-hint" <?= !empty($input['timesVary']) ? 'checked' : '' ?>>
                    De tijden wisselen per keer
                </label>
                <span class="field-hint" id="timesVary-hint">Alleen bij een terugkerende activiteit. De agenda toont dan geen tijd; verwijs in de notitie naar de website.</span>
            </div>
            <div class="form-field">
                <label for="recurrenceNote">Herhalingsnotitie (optioneel, zonder tijden, bijv. "Elke zaterdag")</label>
                <input id="recurrenceNote" name="recurrenceNote" type="text" maxlength="140" value="<?= e($input['recurrenceNote'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="recurrenceNoteEn">Recurrence note in English (optional, without times, e.g. "Every Saturday")</label>
                <input id="recurrenceNoteEn" name="recurrenceNoteEn" type="text" maxlength="140" value="<?= e($input['recurrenceNoteEn'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="description">Beschrijving (NL)</label>
                <textarea id="description" name="description" required minlength="20" maxlength="800"><?= e($input['description'] ?? '') ?></textarea>
            </div>
            <div class="form-field">
                <label for="descriptionEn">English description (optional for happyalmere.com)</label>
                <textarea id="descriptionEn" name="descriptionEn" maxlength="800"><?= e($input['descriptionEn'] ?? '') ?></textarea>
            </div>
            <div class="form-field">
                <label for="officialDomain">Officiële website (optioneel, alleen domeinnaam)</label>
                <input id="officialDomain" name="officialDomain" type="text" maxlength="100" placeholder="bijvoorbeeld: almere.nl" value="<?= e($input['officialDomain'] ?? '') ?>">
            </div>
            <?= $isAdmin ? '' : happy_rules_hint(happy_is_en() ? 'By sending this in' : 'Door dit in te dienen') ?>
            <div class="page-actions">
                <button type="submit" class="button"><?= $event !== null ? 'Wijzigingen opslaan' : ($isAdmin ? 'Opslaan &amp; publiceren' : 'Activiteit indienen') ?></button>
                <a class="reset-link" href="<?= $isAdmin ? '/admin/agenda' : '/portal' ?>">Annuleren</a>
            </div>
        </form>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_admin_events(array $events, ?string $status): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="account-header">
        <div>
            <p class="eyebrow page-eyebrow">Beheerder · Agenda</p>
            <h1>Beheer Almere Agenda</h1>
            <p class="muted">Keur ingediende evenementen goed, bewerk ze of verberg verouderde activiteiten. Verlopen eenmalige activiteiten verdwijnen automatisch uit de publieke agenda.</p>
        </div>
        <div class="page-actions">
            <a class="button" href="/admin/agenda/nieuw">+ Activiteit toevoegen</a>
            <a class="button-secondary" href="/admin/plekken">Beheer plekken</a>
            <a class="button-secondary" href="/admin/moderatie">Moderatie-wachtrij</a>
        </div>
    </div>

    <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>

    <section class="section">
        <div class="section-head">
            <h2>Alle agenda-items</h2>
            <span class="tag"><?= count($events) ?></span>
        </div>
        <div class="portal-list">
            <?php foreach ($events as $ev): ?>
                <article class="info-card portal-item">
                    <div class="card-meta">
                        <span class="eyebrow page-eyebrow"><?= e($ev['district']) ?> · <?= e(happy_category_display_name($ev['category'])) ?> · <?= e(substr((string) $ev['starts_at'], 0, 16)) ?></span>
                        <span class="status-pill status-<?= e($ev['status'] === 'hidden' ? 'withdrawn' : $ev['status']) ?>"><?= e(happy_status_label($ev['status'])) ?></span>
                    </div>
                    <h3><?= e($ev['title']) ?></h3>
                    <p class="muted">In de agenda: <?= e(happy_format_event_schedule($ev)) ?></p>
                    <?php if ($ev['status'] === 'rejected' && !empty($ev['moderator_note'])): ?>
                        <p class="mod-note">Reden van afwijzing: <?= e((string) $ev['moderator_note']) ?></p>
                    <?php endif; ?>
                    <p class="muted"><?= e($ev['venue_name']) ?><?= !empty($ev['is_recurring_weekly']) ? ' · Terugkerend' : (happy_event_is_past($ev) ? ' · Voorbij, niet meer in de agenda' : '') ?></p>
                    <div class="page-actions">
                        <a class="reset-link" href="/admin/agenda/<?= (int) $ev['id'] ?>/bewerken">Bewerken</a>
                        <?php if ($ev['status'] === 'approved'): ?>
                            <?php if (!happy_event_is_past($ev)): ?>
                                <a class="reset-link" href="/agenda/<?= rawurlencode($ev['slug']) ?>">Bekijk live →</a>
                            <?php endif; ?>
                            <form method="post" action="/admin/agenda/<?= (int) $ev['id'] ?>/status" class="inline-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="newStatus" value="hidden">
                                <button type="submit" class="link-button">Verbergen</button>
                            </form>
                        <?php else: ?>
                            <form method="post" action="/admin/agenda/<?= (int) $ev['id'] ?>/status" class="inline-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="newStatus" value="approved">
                                <button type="submit" class="button">Goedkeuren &amp; publiceren</button>
                            </form>
                            <?php if ($ev['status'] === 'pending'): ?>
                                <form method="post" action="/admin/agenda/<?= (int) $ev['id'] ?>/status" class="inline-form">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="newStatus" value="rejected">
                                    <?php if (array_key_exists('moderator_note', $ev)): ?>
                                        <input type="text" name="moderatorNote" maxlength="400" required aria-label="Reden van afwijzing" placeholder="Reden van afwijzing (zichtbaar voor indiener)">
                                    <?php endif; ?>
                                    <button type="submit" class="button-danger">Afwijzen</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_district_hub(array $dist, array $items, array $events, ?string $category): string
{
    $cfg = happy_load_config();
    $isEn = happy_is_en();
    $basePath = happy_route_path('district', null, $dist['slug']);
    $canonical = rtrim((string) $cfg['site_url'], '/') . $basePath;
    $intro = $isEn ? $dist['intro_en'] : $dist['intro_nl'];
    $cats = happy_valid_categories();
    $spotCount = count($items);
    $eventCount = count($events);
    $featuredPartners = array_values(array_filter(
        $items,
        static fn(array $it): bool => happy_active_partner_tier($it) === 'featured'
    ));
    $otherDistricts = array_filter(
        happy_district_catalog(),
        static fn(array $d): bool => $d['slug'] !== $dist['slug']
    );

    ob_start();
    ?>
<div itemscope itemtype="https://schema.org/CollectionPage">
    <meta itemprop="url" content="<?= e($canonical) ?>">
    <section class="hero">
        <div class="wrap hero-inner">
            <nav class="detail-breadcrumb" aria-label="<?= e(t('breadcrumb_label')) ?>" itemscope itemtype="https://schema.org/BreadcrumbList">
                <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                    <a itemprop="item" href="/"><span itemprop="name"><?= e(t('breadcrumb_back')) ?></span></a>
                    <meta itemprop="position" content="1">
                </span>
                <span aria-hidden="true">·</span>
                <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                    <span itemprop="name"><?= e($dist['name']) ?></span>
                    <meta itemprop="position" content="2">
                </span>
            </nav>
            <p class="eyebrow"><?= e(t('district_hub_eyebrow')) ?></p>
            <h1 itemprop="name"><?= e($dist['name']) ?></h1>
            <p class="hero-lead" itemprop="description"><?= e($intro) ?></p>
        </div>
    </section>

    <section class="wrap section section-categories">
        <div class="section-head">
            <h2><?= e(t('section_mood')) ?></h2>
            <?php if ($category !== null): ?>
                <a class="reset-link" href="<?= e($basePath) ?>"><?= e(t('filter_clear')) ?></a>
            <?php endif; ?>
        </div>
        <div class="categories">
            <?php foreach ($cats as $catSlug => $catLabel): ?>
                <a class="<?= $category === $catSlug ? 'is-active' : '' ?>"
                   href="<?= e($basePath . '?category=' . rawurlencode($catSlug)) ?>"><?= e($catLabel) ?></a>
            <?php endforeach; ?>
            <a class="<?= $category === null ? 'is-active' : '' ?>" href="<?= e($basePath) ?>"><?= e(t('cat_all')) ?></a>
        </div>
    </section>

    <?php if (count($featuredPartners) > 0): ?>
    <section class="wrap section">
        <div class="section-head">
            <h2><?= e(t('partner_featured_h2', ['dist' => $dist['name']])) ?></h2>
            <span class="tag"><?= count($featuredPartners) ?></span>
        </div>
        <p class="muted provenance"><?= e(t('partner_featured_note')) ?></p>
        <div class="cards detail-related">
            <?php foreach ($featuredPartners as $fp): ?>
                <?= render_card_html($fp) ?>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <section class="wrap section">
        <div class="section-head">
            <h2><?= e(t('district_hub_spots_h2', ['dist' => $dist['name']])) ?></h2>
            <span class="tag"><?= $spotCount ?> <?= e($spotCount === 1 ? t('spot_singular') : t('spot_plural')) ?></span>
        </div>
        <?php if ($spotCount === 0): ?>
            <div class="empty-state">
                <p><?= e(t('empty_search')) ?></p>
                <a class="button" href="<?= e($basePath) ?>"><?= e(t('cat_all')) ?></a>
            </div>
        <?php else: ?>
            <div class="cards">
                <?php foreach ($items as $item): ?>
                    <?= render_card_html($item) ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($eventCount > 0): ?>
    <section class="wrap section">
        <div class="section-head">
            <h2><?= e(t('district_hub_events_h2', ['dist' => $dist['name']])) ?></h2>
            <span class="tag"><?= $eventCount ?> <?= e($eventCount === 1 ? t('event_singular') : t('event_plural')) ?></span>
        </div>
        <div class="cards detail-related">
            <?php foreach ($events as $ev): ?>
                <?= render_event_card_html($ev) ?>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <section class="wrap section">
        <div class="section-head">
            <h2><?= e(t('district_hub_other_h2')) ?></h2>
            <a class="reset-link" href="/"><?= e(t('detail_all_spots')) ?></a>
        </div>
        <div class="info-grid">
            <?php foreach ($otherDistricts as $other): ?>
                <article class="info-card">
                    <h2><a class="card-link" href="<?= e(happy_route_path('district', null, $other['slug'])) ?>"><?= e($other['name']) ?> →</a></h2>
                    <p><?= e($isEn ? $other['meta_en'] : $other['meta_nl']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</div>
    <?php
    return (string) ob_get_clean();
}

function view_admin_insights(array $summary): string
{
    $days = (int) ($summary['days'] ?? 30);
    $totals = $summary['totals'] ?? [];
    $topEntries = $summary['top_entries'] ?? [];
    $totalViews = (int) ($totals['total_views'] ?? 0);
    $nlViews = (int) ($totals['nl_views'] ?? 0);
    $enViews = (int) ($totals['en_views'] ?? 0);
    $totalClicks = (int) ($totals['total_clicks'] ?? 0);
    $ctr = $totalViews > 0 ? number_format(($totalClicks / $totalViews) * 100, 1) : '0.0';

    ob_start();
    ?>
<section class="wrap section">
    <div class="account-header">
        <div>
            <p class="eyebrow page-eyebrow">Beheerder · Cookieless Insights</p>
            <h1>Privacy-vriendelijke statistieken</h1>
            <p class="muted">100% cookieless dagelijkse totaaltellingen per vermelding (geen cookies, geen IP-adressen, geen persoonsgegevens, bots uitgefilterd). Periode: laatste <?= $days ?> dagen.</p>
        </div>
        <div class="page-actions">
            <a class="button-secondary" href="/admin/plekken">Beheer plekken</a>
            <a class="button-secondary" href="/admin/agenda">Beheer agenda</a>
            <a class="button-secondary" href="/admin/moderatie">Moderatie-wachtrij</a>
            <a class="button-secondary" href="/account">Mijn account</a>
        </div>
    </div>

    <div class="categories">
        <a class="<?= $days === 7 ? 'is-active' : '' ?>" href="/admin/statistieken?days=7">Laatste 7 dagen</a>
        <a class="<?= $days === 30 ? 'is-active' : '' ?>" href="/admin/statistieken?days=30">Laatste 30 dagen</a>
        <a class="<?= $days === 90 ? 'is-active' : '' ?>" href="/admin/statistieken?days=90">Laatste 90 dagen</a>
    </div>

    <div class="info-grid">
        <article class="info-card">
            <h2>Weergaven totaal</h2>
            <p><strong><?= $totalViews ?></strong> paginaweergaven op detailpagina&#39;s</p>
        </article>
        <article class="info-card">
            <h2>Nederlands (.nl)</h2>
            <p><strong><?= $nlViews ?></strong> weergaven via happyalmere.nl</p>
        </article>
        <article class="info-card">
            <h2>Engels (.com)</h2>
            <p><strong><?= $enViews ?></strong> weergaven via happyalmere.com</p>
        </article>
        <article class="info-card">
            <h2>Doorkliks naar ondernemers</h2>
            <p><strong><?= $totalClicks ?></strong> uitgaande kliks (<?= e($ctr) ?>% CTR)</p>
        </article>
    </div>

    <section class="section">
        <div class="section-head">
            <h2>Meest bezochte &amp; aangeklikte plekken</h2>
            <span class="tag"><?= count($topEntries) ?></span>
        </div>
        <?php if (count($topEntries) === 0): ?>
            <p class="muted">Nog geen weergaven of doorkliks geregistreerd in deze periode.</p>
        <?php else: ?>
            <div class="audit-list">
                <?php foreach ($topEntries as $row): ?>
                    <?php
                    $v = (int) ($row['total_views'] ?? 0);
                    $c = (int) ($row['total_clicks'] ?? 0);
                    $nlV = (int) ($row['nl_views'] ?? 0);
                    $enV = (int) ($row['en_views'] ?? 0);
                    ?>
                    <div class="audit-row">
                        <span class="audit-action"><a href="/ontdek/<?= rawurlencode((string) $row['entry_slug']) ?>"><?= e((string) $row['title']) ?></a></span>
                        <span class="audit-summary"><?= e((string) ($row['district'] ?: $row['entry_slug'])) ?> · <?= $v ?> views (NL: <?= $nlV ?> / EN: <?= $enV ?>)</span>
                        <span class="audit-time"><?= $c ?> kliks</span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_portal_partner(array $ownedListings, array $input, ?string $error, bool $withInvoice = false): string
{
    $csrf = happy_csrf_token();
    $selectedSlug = (string) ($input['entrySlug'] ?? '');
    $selectedTier = (string) ($input['tier'] ?? 'supporter');
    $selectedMonths = (int) ($input['billingMonths'] ?? 12);
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card portal-form-card">
        <p class="eyebrow page-eyebrow">Optioneel · Lokale Partner</p>
        <h1>Steun HappyAlmere als Lokale Partner</h1>
        <p class="muted">Basisvermeldingen blijven altijd 100% gratis. Met een transparant partnerpakket valt je vermelding extra op én houd je HappyAlmere vrij van banners en tracking. Je ontvangt een factuurreferentie zonder automatische verlenging.</p>
        <?php if (happy_mollie_enabled()): ?>
            <p class="muted">Na je aanvraag betaal je direct online via Mollie (iDEAL en andere methodes). Prijzen hieronder zijn excl. btw; je betaalt het bedrag incl. <?= (int) happy_vat_rate_percent() ?>% btw. Je partnerstatus wordt actief zodra Mollie de betaling bevestigt.</p>
        <?php endif; ?>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/portal/partner" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="form-field">
                <label for="entrySlug">Vermelding-slug op HappyAlmere</label>
                <?php if (count($ownedListings) > 0 && $selectedSlug === ''): ?>
                    <?php $selectedSlug = (string) $ownedListings[0]['slug']; ?>
                <?php endif; ?>
                <input id="entrySlug" name="entrySlug" type="text" required maxlength="120" placeholder="bijvoorbeeld: kunstlinie-almere" value="<?= e($selectedSlug) ?>">
                <span class="field-hint">De tekst achter /ontdek/ in de URL van jouw plek.</span>
            </div>
            <div class="form-field">
                <label for="tier">Partnerpakket</label>
                <select id="tier" name="tier" required>
                    <option value="supporter" <?= $selectedTier === 'supporter' ? 'selected' : '' ?>>Lokale Partner — €9/mnd (€27 / 3 mnd · €99 / jaar excl. btw)</option>
                    <option value="featured" <?= $selectedTier === 'featured' ? 'selected' : '' ?>>Stadsdeel Partner (Uitgelicht) — €19/mnd (€57 / 3 mnd · €199 / jaar excl. btw)</option>
                </select>
            </div>
            <div class="form-field">
                <label for="billingMonths">Looptijd (geen automatische incasso)</label>
                <select id="billingMonths" name="billingMonths" required>
                    <option value="12" <?= $selectedMonths === 12 ? 'selected' : '' ?>>12 maanden (voordeligste jaartarief)</option>
                    <option value="3" <?= $selectedMonths === 3 ? 'selected' : '' ?>>3 maanden (proefperiode)</option>
                </select>
            </div>
            <div class="form-field">
                <label for="taglineNl">Optionele highlight-slogan (NL, max. 180 tekens)</label>
                <input id="taglineNl" name="taglineNl" type="text" maxlength="180" placeholder="bijv. Ambachtelijke koffie en lunch direct aan het water" value="<?= e($input['taglineNl'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="taglineEn">Optional highlight tagline (EN, max. 180 chars)</label>
                <input id="taglineEn" name="taglineEn" type="text" maxlength="180" placeholder="e.g. Specialty coffee and waterfront lunch" value="<?= e($input['taglineEn'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="ctaLabel">Optionele website-knoptekst (max. 60 tekens)</label>
                <input id="ctaLabel" name="ctaLabel" type="text" maxlength="60" placeholder="bijv. Bekijk menukaart of Reserveer online" value="<?= e($input['ctaLabel'] ?? '') ?>">
            </div>
            <?php if ($withInvoice): ?>
                <h2>Factuurgegevens</h2>
                <?php foreach ([
                    ['billingName', 'Bedrijfsnaam', 'organization', 'Zoals ingeschreven bij de KvK.'],
                    ['billingStreet', 'Straat en huisnummer', 'street-address', ''],
                    ['billingCity', 'Postcode en plaats', '', ''],
                    ['billingVatId', 'Btw-nummer (optioneel)', '', 'Bijvoorbeeld NL123456789B01.'],
                ] as [$field, $label, $autocomplete, $hint]): ?>
                    <div class="form-field">
                        <label for="<?= $field ?>"><?= e($label) ?></label>
                        <input id="<?= $field ?>" name="<?= $field ?>" type="text" maxlength="120"<?= $field !== 'billingVatId' ? ' required' : '' ?><?= $autocomplete !== '' ? ' autocomplete="' . $autocomplete . '"' : '' ?> value="<?= e((string) ($input[$field] ?? '')) ?>">
                        <?php if ($hint !== ''): ?><span class="field-hint"><?= e($hint) ?></span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <div class="form-field">
                <label for="notes"><?= $withInvoice ? 'Opmerking (optioneel)' : 'Factuurgegevens of opmerking (optioneel)' ?></label>
                <textarea id="notes" name="notes" maxlength="200"><?= e($input['notes'] ?? '') ?></textarea>
            </div>
            <div class="form-field">
                <label>
                    <input type="checkbox" name="acceptTerms" value="<?= e(HAPPY_TERMS_VERSION) ?>" required>
                    Ik bestel voor mijn bedrijf of organisatie en ga akkoord met de <a href="/voorwaarden" target="_blank">algemene voorwaarden</a>
                </label>
                <span class="field-hint">Opent in een nieuw tabblad. Je kunt ze ook <a href="/voorwaarden.pdf">als PDF bewaren</a>.</span>
            </div>
            <div class="page-actions">
                <button type="submit" class="button">Partnerpakket aanvragen</button>
                <a class="reset-link" href="/portal">Terug naar portaal</a>
            </div>
        </form>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

/** Shown for a moment before the browser moves on to Mollie; the link works when it does not. */
function view_checkout_handoff(string $url): string
{
    return '<section class="wrap section"><div class="auth-card"><h1>Je gaat naar Mollie</h1>'
        . '<p class="muted">Mollie handelt je betaling af. Gebeurt er niets? Gebruik dan de knop.</p>'
        . '<div class="page-actions"><a class="button" href="' . e($url) . '" rel="noreferrer">Verder naar de betaling</a>'
        . '<a class="reset-link" href="/portal">Terug naar het portaal</a></div></div></section>';
}

/** Download links for the invoice and credit note of one order. */
function view_invoice_links(array $invoices, string $base): string
{
    $links = [];
    foreach ($invoices as $inv) {
        $links[] = '<a href="' . $base . (int) $inv['id'] . '.pdf">' . ($inv['kind'] === 'credit' ? 'Creditfactuur ' : 'Factuur ') . e((string) $inv['invoice_number']) . ' (PDF)</a>';
    }
    return $links === [] ? '' : '<p>' . implode(' · ', $links) . '</p>';
}

function view_admin_partners(array $orders, ?string $status, array $invoices = [], bool $withInvoice = false, array $alerts = []): string
{
    $csrf = happy_csrf_token();
    $activeCount = count(array_filter($orders, static fn(array $o): bool => ($o['status'] ?? '') === 'paid'));
    ob_start();
    ?>
<section class="wrap section">
    <div class="account-header">
        <div>
            <p class="eyebrow page-eyebrow">Beheerder · R4 Lokale Partners</p>
            <h1>Beheer lokale partners &amp; facturen</h1>
            <p class="muted">Activeer betaalde partnerpakketten met één klik (of via optionele Mollie/iDEAL webhook). Verlopen pakketten schakelen automatisch terug naar gratis.</p>
        </div>
        <div class="page-actions">
            <a class="button-secondary" href="/admin/plekken">Beheer plekken</a>
            <a class="button-secondary" href="/admin/statistieken">Statistieken</a>
            <a class="button-secondary" href="/admin/moderatie">Moderatie-wachtrij</a>
            <a class="button-secondary" href="/account">Mijn account</a>
        </div>
    </div>

    <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>

    <?php if ($alerts !== []): ?>
        <section class="section">
            <div class="section-head"><h2>Betalingen die aandacht vragen</h2><span class="tag"><?= count($alerts) ?></span></div>
            <p class="muted">Meldingen van de laatste 30 dagen.</p>
            <?php foreach ($alerts as $alert): ?><div class="alert-error"><?= e((string) $alert['created_at']) ?>: <?= e((string) $alert['summary']) ?></div><?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="section">
        <div class="section-head">
            <h2>Partner-aanvragen &amp; actieve pakketten</h2>
            <span class="tag"><?= count($orders) ?> (<?= $activeCount ?> actief)</span>
        </div>
        <?php if (count($orders) === 0): ?>
            <p class="muted">Nog geen partner-aanvragen ontvangen.</p>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($orders as $ord): ?>
                    <?php $eur = number_format(((int) $ord['amount_cents']) / 100, 2, ',', '.'); ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e((string) $ord['invoice_reference']) ?> · <?= e((string) $ord['tier']) ?> · <?= (int) $ord['billing_months'] ?> mnd · €<?= e($eur) ?></span>
                            <span class="status-pill status-<?= e($ord['status'] === 'paid' ? 'approved' : ($ord['status'] === 'cancelled' ? 'rejected' : 'pending')) ?>"><?= e(happy_partner_status_label((string) $ord['status'])) ?></span>
                        </div>
                        <h3><a href="/ontdek/<?= rawurlencode((string) $ord['entry_slug']) ?>"><?= e((string) $ord['entry_title']) ?></a></h3>
                        <p class="muted">Account: <?= e((string) $ord['user_email']) ?><?= $ord['user_id'] === null ? ' (account verwijderd, factuurgegevens bewaard)' : '' ?><?= !empty($ord['activated_until']) ? ' · Actief t/m ' . e((string) $ord['activated_until']) : '' ?></p>
                        <?php if (!empty($ord['notes'])): ?>
                            <p><?= e((string) $ord['notes']) ?></p>
                        <?php endif; ?>
                        <?php
                        $orderInvoices = $invoices[(int) $ord['id']] ?? [];
                        $kinds = array_column($orderInvoices, 'kind');
                        $hasBilling = trim((string) ($ord['billing_name'] ?? '')) !== '';
                        $offer = null;
                        if ($withInvoice && $ord['status'] !== 'cancelled' && $hasBilling && !in_array('invoice', $kinds, true)) {
                            $offer = 'factuur';
                        } elseif ($withInvoice && $ord['status'] === 'cancelled' && $kinds === ['invoice']) {
                            $offer = 'creditfactuur';
                        }
                        ?>
                        <?php if ($hasBilling): ?>
                            <p class="muted">Factuur aan: <?= e(implode(', ', array_filter([(string) $ord['billing_name'], (string) $ord['billing_street'], (string) $ord['billing_city'], (string) $ord['billing_vat_id']]))) ?></p>
                        <?php elseif ($withInvoice && $ord['status'] !== 'cancelled'): ?>
                            <p class="muted">Factuurgegevens ontbreken (bestelling van vóór de factuurmodule): maak deze factuur zelf.</p>
                        <?php endif; ?>
                        <?php if (!empty($ord['terms_version'])): ?>
                            <p class="muted">Akkoord met voorwaarden, versie <?= e((string) $ord['terms_version']) ?></p>
                        <?php endif; ?>
                        <?= view_invoice_links($orderInvoices, '/admin/partners/factuur/') ?>
                        <?php if ($withInvoice && $ord['status'] !== 'cancelled' && $kinds === ['invoice']): ?>
                            <p class="muted">Annuleren maakt een creditfactuur voor het hele bedrag. Betaal zelf terug wat al is betaald.</p>
                        <?php endif; ?>
                        <div class="page-actions">
                            <?php if ($offer !== null): ?>
                                <form method="post" action="/admin/partners/<?= (int) $ord['id'] ?>/<?= $offer ?>" class="inline-form">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <button type="submit" class="button-secondary"><?= ucfirst($offer) ?> maken</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($ord['status'] === 'requested'): ?>
                                <form method="post" action="/admin/partners/<?= (int) $ord['id'] ?>/activeren" class="inline-form">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <button type="submit" class="button">Markeer betaald &amp; activeer</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($ord['status'] !== 'cancelled'): ?>
                                <form method="post" action="/admin/partners/<?= (int) $ord['id'] ?>/annuleren" class="inline-form">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <button type="submit" class="button-danger">Annuleren / deactiveren</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_guides_index(array $tagCounts): string
{
    $isEn = happy_is_en();
    $guides = happy_guide_catalog();
    ob_start();
    ?>
<section class="hero">
    <div class="wrap hero-inner">
        <p class="eyebrow"><?= e(t('guides_eyebrow')) ?></p>
        <h1><?= e(t('guides_title')) ?></h1>
        <p class="hero-lead"><?= e(t('guides_lead')) ?></p>
    </div>
</section>

<section class="wrap section">
    <div class="info-grid">
        <?php foreach ($guides as $g): ?>
            <?php $cnt = (int) ($tagCounts[$g['tag']] ?? 0); ?>
            <article class="info-card">
                <p class="eyebrow page-eyebrow"><?= $cnt ?> <?= e($cnt === 1 ? t('spot_singular') : t('spot_plural')) ?></p>
                <h2><a class="card-link" href="<?= e(happy_route_path('guide', null, $g['tag'])) ?>"><?= e($isEn ? $g['name_en'] : $g['name_nl']) ?> →</a></h2>
                <p><?= e($isEn ? $g['meta_en'] : $g['meta_nl']) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_guide_detail(array $guide, array $items, array $districts, ?string $district): string
{
    $cfg = happy_load_config();
    $isEn = happy_is_en();
    $basePath = happy_route_path('guide', null, $guide['tag']);
    $guidesIndex = happy_route_path('guides');
    $canonical = rtrim((string) $cfg['site_url'], '/') . $basePath;
    $name = $isEn ? $guide['name_en'] : $guide['name_nl'];
    $intro = $isEn ? $guide['intro_en'] : $guide['intro_nl'];
    $count = count($items);
    $otherGuides = array_filter(
        happy_guide_catalog(),
        static fn(array $g): bool => $g['tag'] !== $guide['tag']
    );

    ob_start();
    ?>
<div itemscope itemtype="https://schema.org/ItemList">
    <meta itemprop="url" content="<?= e($canonical) ?>">
    <meta itemprop="numberOfItems" content="<?= $count ?>">
    <section class="hero">
        <div class="wrap hero-inner">
            <nav class="detail-breadcrumb" aria-label="<?= e(t('breadcrumb_label')) ?>" itemscope itemtype="https://schema.org/BreadcrumbList">
                <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                    <a itemprop="item" href="/"><span itemprop="name"><?= e(t('breadcrumb_back')) ?></span></a>
                    <meta itemprop="position" content="1">
                </span>
                <span aria-hidden="true">·</span>
                <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                    <a itemprop="item" href="<?= e($guidesIndex) ?>"><span itemprop="name"><?= e(t('nav_guides')) ?></span></a>
                    <meta itemprop="position" content="2">
                </span>
                <span aria-hidden="true">·</span>
                <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                    <span itemprop="name"><?= e($name) ?></span>
                    <meta itemprop="position" content="3">
                </span>
            </nav>
            <p class="eyebrow"><?= e(t('guides_eyebrow')) ?></p>
            <h1 itemprop="name"><?= e($name) ?></h1>
            <p class="hero-lead" itemprop="description"><?= e($intro) ?></p>
        </div>
    </section>

    <section class="wrap section section-categories">
        <div class="districts" role="region" aria-label="<?= e(t('district_label')) ?>">
            <span class="districts-label"><?= e(t('district_label')) ?></span>
            <a class="<?= !$district ? 'is-active' : '' ?>" href="<?= e($basePath) ?>"><?= e(t('district_all')) ?></a>
            <?php foreach ($districts as $d): ?>
                <a class="<?= ($district !== null && strcasecmp($district, $d) === 0) ? 'is-active' : '' ?>"
                   href="<?= e($basePath . '?district=' . rawurlencode($d)) ?>"><?= e(happy_district_display_name($d)) ?></a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="wrap section">
        <div class="section-head">
            <h2><?= e($name) ?></h2>
            <span class="tag"><?= $count ?> <?= e($count === 1 ? t('spot_singular') : t('spot_plural')) ?></span>
        </div>
        <?php if ($count === 0): ?>
            <div class="empty-state">
                <p><?= e(t('empty_search')) ?></p>
                <a class="button" href="<?= e($basePath) ?>"><?= e(t('district_all')) ?></a>
            </div>
        <?php else: ?>
            <div class="cards">
                <?php foreach ($items as $pos => $item): ?>
                    <div itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                        <meta itemprop="position" content="<?= $pos + 1 ?>">
                        <meta itemprop="url" content="<?= e(rtrim((string) $cfg['site_url'], '/') . '/ontdek/' . rawurlencode((string) $item['slug'])) ?>">
                        <?= render_card_html($item) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="wrap section">
        <div class="section-head">
            <h2><?= e(t('guides_other_h2')) ?></h2>
            <a class="reset-link" href="<?= e($guidesIndex) ?>"><?= e(t('guides_all_link')) ?></a>
        </div>
        <div class="info-grid">
            <?php foreach ($otherGuides as $og): ?>
                <article class="info-card">
                    <h2><a class="card-link" href="<?= e(happy_route_path('guide', null, $og['tag'])) ?>"><?= e($isEn ? $og['name_en'] : $og['name_nl']) ?> →</a></h2>
                    <p><?= e($isEn ? $og['meta_en'] : $og['meta_nl']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</div>
    <?php
    return (string) ob_get_clean();
}

function view_admin_system(array $expected, ?array $applied, bool $mailEnabled, ?string $status = null, ?string $error = null, ?array $map = null, bool $photos = false): string
{
    $missing = $applied === null ? $expected : array_values(array_diff($expected, array_keys($applied)));
    ob_start();
    ?>
<section class="wrap section">
    <p class="eyebrow page-eyebrow">Beheer · Systeem</p>
    <h1>Systeemstatus</h1>
    <?php if ($status): ?><p class="alert-success" role="status"><?= e($status) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($applied === null): ?>
        <p class="alert-error" role="alert">De tabel <code>schema_migrations</code> bestaat nog niet. Voer alle scripts uit <code>strato-php/sql/</code> opnieuw uit in phpMyAdmin (ze zijn veilig om opnieuw te draaien).</p>
    <?php elseif ($missing === []): ?>
        <p class="alert-success" role="status">Alle <?= count($expected) ?> databasescripts zijn toegepast.</p>
    <?php else: ?>
        <p class="alert-error" role="alert"><?= count($missing) ?> databasescript(s) ontbreken. Voer ze uit in phpMyAdmin, in volgorde.</p>
    <?php endif; ?>
    <table class="data-table">
        <caption>Databasescripts (strato-php/sql)</caption>
        <thead><tr><th scope="col">Script</th><th scope="col">Status</th><th scope="col">Toegepast op (UTC)</th></tr></thead>
        <tbody>
        <?php foreach ($expected as $version): ?>
            <tr>
                <td><code><?= e($version) ?>.sql</code></td>
                <td><?= isset($applied[$version]) ? 'Toegepast' : '<strong>Ontbreekt</strong>' ?></td>
                <td><?= e($applied[$version] ?? '—') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($map !== null): ?>
        <h2>Kaart</h2>
        <p class="muted"><?= $map['on_map'] ?> plekken met een adres staan op de kaart; <?= $map['missing'] ?> adres(sen) moeten nog worden opgezocht.<?php if ($map['unknown'] !== []): ?> Niet gevonden, controleer het adres: <?= e(implode(', ', $map['unknown'])) ?>.<?php endif; ?></p>
        <?php if ($map['missing'] > 0): ?>
            <form method="post" action="/admin/systeem/kaart" class="page-actions">
                <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
                <button type="submit" class="button-secondary">Zoek adressen op (10 per keer)</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <h2>Foto's</h2>
    <?php if ($photos): ?>
        <p class="muted">Eigenaren kunnen foto's insturen, tot <?= happy_photo_max_label() ?> per foto (PHP-geheugenlimiet: <?= e((string) ini_get('memory_limit')) ?>).</p>
    <?php elseif (!happy_photo_formats_supported()): ?>
        <p class="muted">Foto's staan uit: deze server mist de PHP-extensie <code>gd</code> met JPEG, PNG en WebP. Zet die aan bij de PHP-instellingen van STRATO.</p>
    <?php else: ?>
        <p class="muted">Foto's staan uit totdat <code>22_listing_photos.sql</code> is uitgevoerd.</p>
    <?php endif; ?>
    <h2>E-mail</h2>
    <?php if ($mailEnabled): ?>
        <p class="muted">E-mail is ingesteld. Stuur een testmail naar je eigen adres om te controleren of de mailserver de gegevens accepteert.</p>
        <form method="post" action="/admin/systeem/testmail" class="page-actions">
            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
            <button type="submit" class="button-secondary">Stuur testmail</button>
        </form>
    <?php else: ?>
        <p class="muted">E-mail staat uit: vul <code>smtp_host</code>, <code>smtp_user</code>, <code>smtp_password</code> en <code>mail_from</code> in <code>app/config.local.php</code> in. Tot die tijd is "Wachtwoord vergeten?" verborgen en krijgen indieners geen bericht over een beslissing.</p>
    <?php endif; ?>
</section>
    <?php
    return (string) ob_get_clean();
}
