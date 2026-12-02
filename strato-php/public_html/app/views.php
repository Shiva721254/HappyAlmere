<?php
declare(strict_types=1);

/**
 * Zero-JS, WCAG-friendly HTML5 views matching HappyAlmere R1/R2/R3 design 1:1.
 */

function render_layout(string $title, string $contentHtml, array $opts = []): void
{
    $cfg = happy_load_config();
    $user = happy_current_user();
    $allowIndexing = (bool) ($cfg['allow_indexing'] ?? false) && empty($opts['noindex']);
    $description = (string) ($opts['description'] ?? 'Ontdek lokale plekken, activiteiten, horeca, kringloop en diensten in alle stadsdelen van Almere — onafhankelijk, snel en zonder tracking.');
    $robotsMeta = $allowIndexing ? 'index,follow' : 'noindex,nofollow';
    $portalOn = (bool) ($cfg['portal_enabled'] ?? true);
    $cssVer = @filemtime(__DIR__ . '/../assets/css/site.css') ?: 1;
    $canonicalUrl = null;
    if (empty($opts['noindex']) && !empty($opts['canonical_path']) && is_string($opts['canonical_path'])) {
        $canonicalUrl = rtrim((string) $cfg['site_url'], '/') . $opts['canonical_path'];
    }
    ?>
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="<?= e($robotsMeta) ?>">
    <meta name="description" content="<?= e($description) ?>">
    <?php if ($canonicalUrl !== null): ?>
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <?php endif; ?>
    <meta property="og:site_name" content="HappyAlmere">
    <meta property="og:locale" content="nl_NL">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($title) ?> | HappyAlmere">
    <meta property="og:description" content="<?= e($description) ?>">
    <title><?= e($title) ?> | HappyAlmere</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="stylesheet" href="/assets/css/site.css?v=<?= (int) $cssVer ?>">
</head>
<body>
    <a class="skip" href="#main">Direct naar inhoud</a>
    <header class="header">
        <div class="wrap nav">
            <a class="brand" href="/">happy<span>almere.</span></a>
            <nav aria-label="Hoofdnavigatie">
                <a href="/?category=activiteiten">Ontdekken</a>
                <a href="/?category=besparen">Besparen</a>
                <a href="/?category=diensten">Diensten</a>
                <a class="nav-cta" href="/ondernemers">Ondernemers</a>
                <?php if ($portalOn): ?>
                    <?php if ($user !== null): ?>
                        <a href="/portal">Portaal</a>
                        <?php if ($user['role'] === 'admin'): ?>
                            <a href="/admin/moderatie">Moderatie</a>
                        <?php endif; ?>
                        <a class="nav-account" href="/account">Mijn account</a>
                    <?php else: ?>
                        <a class="nav-account" href="/account/login">Inloggen</a>
                    <?php endif; ?>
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
                <span class="footer-meta">Onafhankelijke stadsgids · Almere</span>
            </div>
            <div class="footer-links">
                <a href="/over">Over HappyAlmere</a>
                <a href="/ondernemers">Voor ondernemers</a>
                <a href="/privacy">Privacy</a>
            </div>
        </div>
    </footer>
</body>
</html>
    <?php
}

function render_card_html(array $item): string
{
    $src = happy_extract_source($item['description'] ?? '');
    $artClass = happy_category_art_class($item['category'] ?? '');
    $catLabel = happy_category_display_name($item['category'] ?? '');
    $iconKey = happy_resolve_icon_key($item);
    $svg = happy_render_venue_icon_svg($iconKey);
    $slug = (string) ($item['slug'] ?? '');
    $detailUrl = '/ontdek/' . rawurlencode($slug);

    ob_start();
    ?>
<article class="card">
    <div class="art <?= e($artClass) ?>" aria-hidden="true">
        <span class="art-badge" data-icon="<?= e($iconKey) ?>"><?= $svg ?></span>
    </div>
    <div class="card-body">
        <div class="card-meta">
            <p class="eyebrow"><?= e($item['district']) ?> · <?= e($catLabel) ?></p>
            <span class="card-badge"><?= e($src['domain'] ?? 'Lokaal') ?></span>
        </div>
        <h3><a class="card-link" href="<?= e($detailUrl) ?>"><?= e($item['title']) ?></a></h3>
        <p><?= e($src['clean']) ?></p>
        <div class="card-footer">
            <a class="card-more" href="<?= e($detailUrl) ?>">Bekijk details →</a>
        </div>
    </div>
</article>
    <?php
    return (string) ob_get_clean();
}

function view_home(array $items, array $districts, ?string $category, ?string $district, ?string $query): string
{
    $hasFilter = ($category !== null && $category !== '') || ($district !== null && $district !== '') || ($query !== null && $query !== '');
    $count = count($items);
    $catButtons = [
        'activiteiten' => '☀ Activiteiten',
        'besparen' => '€ Besparen',
        'eten' => '♨ Eten & drinken',
        'diensten' => '⌂ Diensten',
        'winkelen' => '◇ Winkelen',
    ];
    $quickTerms = ['wandelen', 'kringloop', 'theater', 'lunch', 'bibliotheek', 'zwemmen'];

    ob_start();
    ?>
<section class="hero">
    <div class="wrap hero-inner">
        <p class="eyebrow">JOUW STAD. JOUW BUURT.</p>
        <h1>Haal meer uit<br>jouw Almere.</h1>
        <p class="hero-lead">Ontdek lokale plekken, activiteiten en diensten dichtbij huis.</p>
        <form method="get" action="/" class="search" role="search">
            <label for="q">Wat zoek je vandaag?</label>
            <?php if ($category !== null && $category !== ''): ?>
                <input type="hidden" name="category" value="<?= e($category) ?>">
            <?php endif; ?>
            <?php if ($district !== null && $district !== ''): ?>
                <input type="hidden" name="district" value="<?= e($district) ?>">
            <?php endif; ?>
            <div class="search-controls">
                <input id="q" name="q" maxlength="100" value="<?= e($query) ?>"
                       aria-describedby="search-help" placeholder="Bijvoorbeeld: familie, lunch, kringloop, theater">
                <button type="submit">Zoeken</button>
            </div>
            <p id="search-help">Voer geen persoonsgegevens in.</p>
        </form>
        <div class="quick-searches" aria-label="Populaire zoektermen">
            <span class="quick-label">Populair:</span>
            <?php foreach ($quickTerms as $term): ?>
                <a href="/?q=<?= rawurlencode($term) ?>"><?= e($term) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="wrap section section-categories">
    <div class="section-head">
        <h2>Waar heb je zin in?</h2>
        <?php if ($hasFilter): ?>
            <a class="reset-link" href="/">Filter wissen</a>
        <?php endif; ?>
    </div>
    <div class="categories">
        <?php foreach ($catButtons as $slug => $label): ?>
            <a class="<?= $category === $slug ? 'is-active' : '' ?>"
               href="<?= e(happy_build_query_url(['category' => $slug, 'district' => $district, 'q' => $query])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        <a class="<?= !$hasFilter ? 'is-active' : '' ?>" href="/">Alles bekijken</a>
    </div>
    <?php if (count($districts) > 1): ?>
        <div class="districts" role="region" aria-label="Filter op stadsdeel">
            <span class="districts-label">Stadsdeel:</span>
            <a class="<?= ($district === null || $district === '') ? 'is-active' : '' ?>"
               href="<?= e(happy_build_query_url(['category' => $category, 'q' => $query])) ?>">Alle wijken</a>
            <?php foreach ($districts as $d): ?>
                <a class="<?= ($district !== null && strcasecmp($district, $d) === 0) ? 'is-active' : '' ?>"
                   href="<?= e(happy_build_query_url(['category' => $category, 'district' => $d, 'q' => $query])) ?>"><?= e($d) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="wrap section">
    <div class="section-head">
        <h2>Ontdek jouw Almere</h2>
        <span class="tag"><?= $count ?> <?= $count === 1 ? 'plek' : 'plekken' ?></span>
    </div>
    <p class="muted provenance">Onafhankelijk lokaal overzicht voor Almere — zonder reclame of tracking.</p>
    <?php if (($category !== null && $category !== '') || ($district !== null && $district !== '')): ?>
        <div class="active-filter">
            <p>
                <?php if ($category && $district): ?>
                    Geselecteerd: <?= e(happy_category_display_name($category)) ?> · <?= e($district) ?>
                <?php elseif ($category): ?>
                    Geselecteerde categorie: <?= e(happy_category_display_name($category)) ?>
                <?php else: ?>
                    Geselecteerd stadsdeel: <?= e($district) ?>
                <?php endif; ?>
            </p>
            <a href="/">Alles tonen</a>
        </div>
    <?php endif; ?>
    <div class="cards">
        <?php foreach ($items as $item): ?>
            <?= render_card_html($item) ?>
        <?php endforeach; ?>
    </div>
    <?php if ($count === 0): ?>
        <div class="empty-state">
            <p>Geen resultaten. Probeer een andere zoekterm.</p>
            <a class="button" href="/">Alle plekken bekijken</a>
        </div>
    <?php endif; ?>
</section>

<section class="wrap section">
    <div class="business-banner">
        <div>
            <h2>Ondernemer in Almere?</h2>
            <p>Gratis lokale zichtbaarheid in alle stadsdelen — onafhankelijk en zonder advertenties.</p>
        </div>
        <a class="button" href="/ondernemers">Meer informatie</a>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_detail(array $item, array $related, bool $isFavorite): string
{
    $cfg = happy_load_config();
    $portalOn = (bool) ($cfg['portal_enabled'] ?? true);
    $user = happy_current_user();
    $src = happy_extract_source($item['description'] ?? '');
    $artClass = happy_category_art_class($item['category'] ?? '');
    $catLabel = happy_category_display_name($item['category'] ?? '');
    $iconKey = happy_resolve_icon_key($item);
    $svg = happy_render_venue_icon_svg($iconKey);
    $slug = (string) $item['slug'];
    $baseUrl = rtrim((string) ($cfg['site_url'] ?? 'https://happyalmere.nl'), '/');
    $detailCanonical = $baseUrl . '/ontdek/' . rawurlencode($slug);

    ob_start();
    ?>
<section class="wrap section detail-page">
    <nav class="detail-breadcrumb" aria-label="Broodkruimelpad" itemscope itemtype="https://schema.org/BreadcrumbList">
        <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
            <a itemprop="item" href="/"><span itemprop="name">← Terug naar overzicht</span></a>
            <meta itemprop="position" content="1">
        </span>
        <span aria-hidden="true">·</span>
        <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
            <a itemprop="item" href="<?= e(happy_build_query_url(['category' => $item['category']])) ?>"><span itemprop="name"><?= e($catLabel) ?></span></a>
            <meta itemprop="position" content="2">
        </span>
        <span aria-hidden="true">·</span>
        <span itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
            <a itemprop="item" href="<?= e(happy_build_query_url(['district' => $item['district']])) ?>"><span itemprop="name"><?= e($item['district']) ?></span></a>
            <meta itemprop="position" content="3">
        </span>
    </nav>

    <article class="detail-card" itemscope itemtype="https://schema.org/Place">
        <meta itemprop="url" content="<?= e($detailCanonical) ?>">
        <div class="detail-art <?= e($artClass) ?>" aria-hidden="true">
            <span class="art-badge detail-art-badge" data-icon="<?= e($iconKey) ?>"><?= $svg ?></span>
        </div>
        <div class="detail-body">
            <div class="detail-meta">
                <a class="detail-pill" href="<?= e(happy_build_query_url(['district' => $item['district']])) ?>"><?= e($item['district']) ?></a>
                <a class="detail-pill" href="<?= e(happy_build_query_url(['category' => $item['category']])) ?>"><?= e($catLabel) ?></a>
            </div>
            <h1 itemprop="name"><?= e($item['title']) ?></h1>
            <p class="detail-description" itemprop="description"><?= e($src['clean']) ?></p>
            <div itemprop="address" itemscope itemtype="https://schema.org/PostalAddress">
                <meta itemprop="addressLocality" content="Almere">
                <meta itemprop="addressRegion" content="Flevoland">
                <meta itemprop="addressCountry" content="NL">
            </div>
            <div class="detail-notice">
                <p class="muted">Onafhankelijke lokale vermelding zonder betaalde plaatsing of tracking. Controleer altijd actuele openingstijden via de officiële bron.</p>
                <p class="detail-correction">
                    Klopt er iets niet of ben je de eigenaar?
                    <?php if ($portalOn): ?>
                        <a href="/portal/claim/<?= rawurlencode($slug) ?>">Claim of wijzig via het portaal</a> ·
                    <?php endif; ?>
                    <a href="/privacy#correctie">Meld een correctie of verwijdering →</a>
                </p>
            </div>
            <div class="detail-actions">
                <?php if ($src['url'] !== null && $src['domain'] !== null): ?>
                    <a class="button" itemprop="sameAs" href="<?= e($src['url']) ?>" target="_blank" rel="noopener noreferrer">Officiële website (<?= e($src['domain']) ?>) ↗</a>
                    <a class="button-secondary" href="<?= e(happy_build_query_url(['district' => $item['district']])) ?>">Meer in <?= e($item['district']) ?></a>
                <?php else: ?>
                    <a class="button" href="<?= e(happy_build_query_url(['district' => $item['district']])) ?>">Meer in <?= e($item['district']) ?></a>
                <?php endif; ?>

                <?php if ($portalOn): ?>
                    <?php if ($user !== null): ?>
                        <form method="post" action="/account/favoriet/<?= rawurlencode($slug) ?>" class="favorite-form">
                            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
                            <input type="hidden" name="returnUrl" value="/ontdek/<?= e($slug) ?>">
                            <button type="submit" class="btn-favorite <?= $isFavorite ? 'is-saved' : '' ?>">
                                <?= $isFavorite ? '♥ Bewaard in favorieten' : '♡ Bewaar als favoriet' ?>
                            </button>
                        </form>
                    <?php else: ?>
                        <a class="btn-favorite" href="/account/login?returnUrl=<?= rawurlencode('/ontdek/' . $slug) ?>">♡ Log in om te bewaren</a>
                    <?php endif; ?>
                <?php endif; ?>
                <a class="reset-link" href="/">Alle plekken in Almere</a>
            </div>
        </div>
    </article>
</section>

<?php if (count($related) > 0): ?>
<section class="wrap section">
    <div class="section-head">
        <h2>Meer in <?= e($catLabel) ?></h2>
        <a class="reset-link" href="<?= e(happy_build_query_url(['category' => $item['category']])) ?>">Bekijk alles</a>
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
    return <<<'HTML'
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Over ons</p>
    <h1>Over HappyAlmere</h1>
    <p class="lead">HappyAlmere is een onafhankelijke, rustige stadsgids voor iedereen die woont, werkt of op bezoek is in Almere. Zonder advertenties, tracking of ruis vind je per categorie en stadsdeel snel lokale plekken die de moeite waard zijn.</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Voor alle stadsdelen</h2>
            <p>Van Almere Stad en Almere Haven tot Buiten, Poort, Hout en Oosterwold: we brengen lokale plekken overzichtelijk bij elkaar zodat je sneller ontdekt wat er in jouw buurt is.</p>
        </article>
        <article class="info-card">
            <h2>Onafhankelijk en eerlijk</h2>
            <p>Vermeldingen worden redactioneel geselecteerd en in eigen, helder Nederlands beschreven. Er zijn geen betaalde topposities, gesponsorde labels of gekopieerde bedrijvengidsen.</p>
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
    $cta = $portalOn
        ? '<a class="button" href="/portal/aanmelden">Plek aanmelden via portaal</a><a class="button-secondary" href="/">Terug naar overzicht</a>'
        : '<a class="button" href="/">Terug naar overzicht</a>';

    return <<<HTML
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Lokale ondernemers</p>
    <h1>Voor ondernemers in Almere</h1>
    <p class="lead">HappyAlmere helpt inwoners en bezoekers snel lokale ondernemers, horeca, diensten en initiatieven in alle stadsdelen van Almere te vinden — overzichtelijk, onafhankelijk en zonder advertentiedruk.</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Eerlijke vindbaarheid</h2>
            <p>Bezoekers zoeken op categorie, stadsdeel en trefwoord. Resultaten worden op relevantie getoond, zonder betaalde voorrang of verborgen advertenties.</p>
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
    <div class="page-actions">
        {$cta}
        <a class="reset-link" href="/privacy#correctie">Correctie- en privacybeleid</a>
    </div>
</section>
HTML;
}

function view_privacy(): string
{
    return <<<'HTML'
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Privacy &amp; transparantie</p>
    <h1>Privacy en gegevensbescherming</h1>
    <p class="lead">HappyAlmere is gebouwd volgens het principe van dataminimalisatie: we verzamelen zo min mogelijk gegevens, plaatsen geen trackingcookies en verkopen nooit data.</p>
    <div class="info-grid">
        <article class="info-card">
            <h2>Geen tracking of advertenties</h2>
            <p>Deze website gebruikt geen advertentiecookies, analytische trackers van derden of externe scripts. Alleen wanneer je zelf inlogt plaatsen we een strikt noodzakelijke sessiecookie.</p>
        </article>
        <article class="info-card">
            <h2>Zoeken op HappyAlmere</h2>
            <p>Zoektermen, categorieën en stadsdelen worden op de server gebruikt om passende resultaten te tonen. Voer geen persoonsgegevens in het zoekveld in.</p>
        </article>
        <article class="info-card">
            <h2>Beveiliging &amp; eigen account</h2>
            <p>Wachtwoorden worden veilig versleuteld opgeslagen. Je kunt je account en opgeslagen favorieten op elk moment direct verwijderen via Mijn account.</p>
        </article>
    </div>
    <h2>Jouw rechten onder de AVG (GDPR)</h2>
    <p>Onder de Algemene Verordening Gegevensbescherming (AVG) heb je recht op inzage, rectificatie, bezwaar en verwijdering van eventuele gegevens die op jou of jouw organisatie betrekking hebben. Voor privacyvragen kun je contact opnemen via <a href="mailto:privacy@happyalmere.nl">privacy@happyalmere.nl</a>.</p>
    <section id="correctie" class="correction-box">
        <h2>Correctie of verwijdering aanvragen</h2>
        <p>Ben je eigenaar of vertegenwoordiger van een vermelde plek in Almere, klopt een beschrijving niet meer of wil je een vermelding laten verwijderen? Stuur een e-mail naar <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a> met de naam of webadres (URL) van de vermelding.</p>
        <p class="muted">Wij verwerken correcties en verwijderingsverzoeken kosteloos en doorgaans binnen 5 werkdagen.</p>
    </section>
    <div class="page-actions">
        <a class="button" href="/">Terug naar overzicht</a>
        <a class="reset-link" href="/over">Over HappyAlmere</a>
    </div>
</section>
HTML;
}

function view_not_found(): string
{
    return <<<'HTML'
<section class="wrap section">
    <div class="not-found-card">
        <p class="eyebrow page-eyebrow">404 · Pagina niet gevonden</p>
        <h1>Deze pagina bestaat niet (meer)</h1>
        <p class="muted">De pagina of plek die je zocht is verplaatst, verwijderd of het adres bevat een typfout. Je kunt direct terug naar het overzicht van Almere.</p>
        <div class="page-actions">
            <a class="button" href="/">Terug naar HappyAlmere</a>
            <a class="reset-link" href="/?category=activiteiten">Activiteiten bekijken</a>
            <a class="reset-link" href="/over">Over HappyAlmere</a>
        </div>
    </div>
</section>
HTML;
}

function view_access_denied(): string
{
    return <<<'HTML'
<section class="wrap section">
    <div class="not-found-card">
        <p class="eyebrow page-eyebrow">403 · Geen toegang</p>
        <h1>Je hebt geen rechten voor deze pagina</h1>
        <p class="muted">Deze pagina is alleen toegankelijk voor beheerders van HappyAlmere.</p>
        <div class="page-actions">
            <a class="button" href="/">Terug naar HappyAlmere</a>
            <a class="reset-link" href="/account">Naar mijn account</a>
        </div>
    </div>
</section>
HTML;
}

function view_login(?string $error, ?string $status, string $email, string $returnUrl): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card">
        <p class="eyebrow page-eyebrow">Mijn HappyAlmere</p>
        <h1>Inloggen</h1>
        <p class="muted">Bewaar je favoriete plekken in Almere of meld je eigen locatie aan via het ondernemersportaal.</p>
        <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/account/login" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="returnUrl" value="<?= e($returnUrl) ?>">
            <div class="form-field">
                <label for="email">E-mailadres</label>
                <input id="email" name="email" type="email" required autocomplete="email" maxlength="190" value="<?= e($email) ?>">
            </div>
            <div class="form-field">
                <label for="passphrase">Wachtwoord</label>
                <input id="passphrase" name="passphrase" type="password" required autocomplete="current-password" maxlength="128">
            </div>
            <button type="submit" class="button">Inloggen</button>
        </form>
        <div class="page-actions">
            <a class="reset-link" href="/account/register?returnUrl=<?= rawurlencode($returnUrl) ?>">Nog geen account? Gratis registreren →</a>
        </div>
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
        <p class="eyebrow page-eyebrow">Gratis account</p>
        <h1>Account aanmaken</h1>
        <p class="muted">We vragen alleen je e-mailadres en een sterk wachtwoord. Geen spam, geen tracking, en je kunt je account op elk moment volledig verwijderen.</p>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/account/register" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="returnUrl" value="<?= e($returnUrl) ?>">
            <div class="form-field">
                <label for="email">E-mailadres</label>
                <input id="email" name="email" type="email" required autocomplete="email" maxlength="190" value="<?= e($email) ?>">
            </div>
            <div class="form-field">
                <label for="passphrase">Wachtwoord</label>
                <input id="passphrase" name="passphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
                <span class="field-hint">Minimaal 12 tekens met hoofdletter, kleine letter en cijfer.</span>
            </div>
            <div class="form-field">
                <label for="confirmPassphrase">Bevestig wachtwoord</label>
                <input id="confirmPassphrase" name="confirmPassphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
            </div>
            <button type="submit" class="button">Account aanmaken</button>
        </form>
        <div class="page-actions">
            <a class="reset-link" href="/account/login?returnUrl=<?= rawurlencode($returnUrl) ?>">Al een account? Inloggen →</a>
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
            <p class="eyebrow page-eyebrow">Ingelogd als <?= $user['role'] === 'admin' ? 'Beheerder' : 'Inwoner / Ondernemer' ?></p>
            <h1>Mijn HappyAlmere</h1>
            <p class="muted"><?= e($user['email']) ?></p>
        </div>
        <div class="page-actions">
            <a class="button" href="/portal">Ondernemersportaal</a>
            <?php if ($user['role'] === 'admin'): ?>
                <a class="button-secondary" href="/admin/moderatie">Moderatie-wachtrij</a>
                <a class="button-secondary" href="/admin/plekken">Beheer plekken</a>
            <?php endif; ?>
            <a class="button-secondary" href="/">Ontdek Almere</a>
            <form method="post" action="/account/logout" class="inline-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <button type="submit" class="button-secondary">Uitloggen</button>
            </form>
        </div>
    </div>

    <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <section class="section">
        <div class="section-head">
            <h2>Mijn bewaarde plekken</h2>
            <span class="tag"><?= $favCount ?> <?= $favCount === 1 ? 'favoriet' : 'favorieten' ?></span>
        </div>
        <?php if ($favCount === 0): ?>
            <div class="empty-state">
                <p>Je hebt nog geen plekken in Almere bewaard.</p>
                <a class="button" href="/">Ontdek plekken in Almere</a>
            </div>
        <?php else: ?>
            <div class="cards detail-related">
                <?php foreach ($favorites as $item): ?>
                    <div class="favorite-card-wrap">
                        <?= render_card_html($item) ?>
                        <form method="post" action="/account/favoriet/<?= rawurlencode($item['slug']) ?>" class="favorite-remove-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="returnUrl" value="/account">
                            <button type="submit" class="link-button">Verwijder uit favorieten</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="account-grid">
        <article class="info-card">
            <h2>Wachtwoord wijzigen</h2>
            <form method="post" action="/account/wachtwoord" class="stack-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <div class="form-field">
                    <label for="cur-pass">Huidig wachtwoord</label>
                    <input id="cur-pass" name="currentPassphrase" type="password" required autocomplete="current-password" maxlength="128">
                </div>
                <div class="form-field">
                    <label for="new-pass">Nieuw wachtwoord</label>
                    <input id="new-pass" name="newPassphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
                    <span class="field-hint">Minimaal 12 tekens met hoofdletter, kleine letter en cijfer.</span>
                </div>
                <div class="form-field">
                    <label for="cnf-pass">Bevestig nieuw wachtwoord</label>
                    <input id="cnf-pass" name="confirmPassphrase" type="password" required autocomplete="new-password" minlength="12" maxlength="128">
                </div>
                <button type="submit" class="button">Wachtwoord opslaan</button>
            </form>
        </article>

        <article class="info-card danger-box">
            <h2>Account verwijderen (AVG / GDPR)</h2>
            <p class="muted">Wil je stoppen met HappyAlmere? Hiermee verwijder je direct je account en al je opgeslagen favorieten. Dit kan niet ongedaan worden gemaakt.</p>
            <form method="post" action="/account/verwijderen" class="stack-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <div class="form-field">
                    <label for="del-pass">Bevestig met je wachtwoord</label>
                    <input id="del-pass" name="confirmPassphrase" type="password" required autocomplete="current-password" maxlength="128">
                </div>
                <button type="submit" class="button-danger">Definitief verwijderen</button>
            </form>
        </article>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

function view_portal(array $submissions, array $claims, ?string $status): string
{
    $csrf = happy_csrf_token();
    ob_start();
    ?>
<section class="wrap section">
    <div class="account-header">
        <div>
            <p class="eyebrow page-eyebrow">Ondernemers &amp; buurtinitiatieven</p>
            <h1>Ondernemersportaal</h1>
            <p class="muted">Meld een nieuwe plek in Almere aan of volg je lopende wijzigingsverzoeken. Elke aanmelding wordt redactioneel gecontroleerd.</p>
        </div>
        <div class="page-actions">
            <a class="button" href="/portal/aanmelden">+ Nieuwe plek aanmelden</a>
            <a class="button-secondary" href="/account">Mijn account</a>
        </div>
    </div>

    <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>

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
</section>
    <?php
    return (string) ob_get_clean();
}

function view_portal_submit(array $input, ?string $error): string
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
                <textarea id="description" name="description" required minlength="20" maxlength="600"><?= e($input['description'] ?? '') ?></textarea>
                <span class="field-hint">Beschrijf wat bezoekers hier vinden (min. 20 tekens, geen reclamekreet).</span>
            </div>
            <div class="form-field">
                <label for="officialDomain">Officiële website (optioneel, alleen domeinnaam)</label>
                <input id="officialDomain" name="officialDomain" type="text" maxlength="100" placeholder="bijvoorbeeld: mijnplekalmere.nl" value="<?= e($input['officialDomain'] ?? '') ?>">
            </div>
            <div class="form-field">
                <label for="contactNote">Opmerking voor de redactie (optioneel, niet publiek)</label>
                <input id="contactNote" name="contactNote" type="text" maxlength="300" value="<?= e($input['contactNote'] ?? '') ?>">
            </div>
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
                <textarea id="proposedChanges" name="proposedChanges" required minlength="15" maxlength="800"><?= e($input['proposedChanges'] ?? '') ?></textarea>
            </div>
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

function view_admin_moderation(array $pendingSubs, array $pendingClaims, array $auditEvents, ?string $status): string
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
                                <input type="text" name="moderatorNote" maxlength="400" placeholder="Reden van afwijzing (zichtbaar voor indiener)">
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
                        <div class="mod-actions">
                            <form method="post" action="/admin/moderatie/claim/<?= (int) $claim['id'] ?>/goedkeuren" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="text" name="moderatorNote" maxlength="400" placeholder="Notitie bij goedkeuring">
                                <button type="submit" class="button">Claim goedkeuren</button>
                            </form>
                            <form method="post" action="/admin/moderatie/claim/<?= (int) $claim['id'] ?>/afwijzen" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="text" name="moderatorNote" maxlength="400" placeholder="Reden van afwijzing">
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
                <label for="officialDomain">Officiële website (optioneel, alleen domeinnaam)</label>
                <input id="officialDomain" name="officialDomain" type="text" maxlength="100" placeholder="bijvoorbeeld: almere.nl" value="<?= e($input['officialDomain'] ?? '') ?>">
            </div>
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
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}
