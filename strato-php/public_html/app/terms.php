<?php
declare(strict_types=1);

/**
 * Terms of sale for the paid partner packages: one text for the page (/voorwaarden), the PDF
 * (/voorwaarden.pdf) and the version that is stored with an order.
 *
 * Raise HAPPY_TERMS_VERSION with every change of meaning. A customer keeps the terms of the day of
 * payment, and Git holds the text of each version.
 */
const HAPPY_TERMS_VERSION = '1.0';

/** Rows [package, term, price excl. VAT, price incl. VAT] from the catalogue the order form charges. */
function happy_terms_price_rows(): array
{
    $euro = static fn(int $cents): string => '€ ' . number_format($cents / 100, 2, ',', '.');
    $rows = [];
    foreach (happy_partner_catalog() as $package) {
        foreach ($package['prices_cents'] as $months => $cents) {
            $rows[] = [$package['name_nl'], $months . ' maanden', $euro($cents), $euro(happy_partner_gross_cents($cents))];
        }
    }
    return $rows;
}

/** Seller details; an empty setting is left out. */
function happy_terms_seller_lines(): array
{
    $cfg = happy_load_config();
    $value = static fn(string $key): string => trim((string) ($cfg[$key] ?? ''));
    $name = $value('controller_name') ?: 'HappyAlmere';
    return array_values(array_filter([
        $name === 'HappyAlmere' ? $name : 'HappyAlmere is een handelsnaam van ' . $name . '.',
        $value('controller_address'),
        $value('controller_kvk') !== '' ? 'KvK-nummer: ' . $value('controller_kvk') : '',
        $value('company_vat_id') !== '' ? 'Btw-id: ' . $value('company_vat_id') : '',
        'E-mail: info@happyalmere.nl',
        $value('company_phone') !== '' ? 'Telefoon: ' . $value('company_phone') : '',
    ]));
}

/**
 * The articles, in order. 'intro' holds paragraphs, 'items' the numbered clauses; **bold** is the
 * only markup. 'block' marks where the seller details or the price table belong.
 */
function happy_terms_articles(): array
{
    $seller = trim((string) (happy_load_config()['controller_name'] ?? '')) ?: 'HappyAlmere';
    return [
        ['title' => 'Wie wij zijn', 'block' => 'seller', 'intro' => [
            'In deze voorwaarden is "wij" ' . $seller . ' en "je" de klant die een partnerpakket bestelt.',
        ]],
        ['title' => 'Wanneer deze voorwaarden gelden', 'items' => [
            'Deze voorwaarden gelden voor elke bestelling van een betaald partnerpakket op happyalmere.nl en happyalmere.com. Een gewone vermelding is gratis en valt hier niet onder.',
            'Je kunt alleen bestellen voor je bedrijf, beroep, stichting of vereniging. Consumenten kunnen geen partnerpakket bestellen.',
            'Je eigen inkoopvoorwaarden gelden niet, tenzij wij dat schriftelijk met je afspreken.',
            'Je kunt deze voorwaarden vóór je bestelling lezen, downloaden en opslaan.',
        ]],
        ['title' => 'De pakketten en prijzen', 'block' => 'prices', 'items' => [
            '**Lokale Partner** geeft je vermelding het label "Lokale partner", een eigen slogan in het Nederlands en Engels en een eigen tekst op de knop naar je website. De knop is er alleen als je website bij je vermelding staat. Tekstwijzigingen die je aanvraagt, bekijken wij met voorrang. Daarvoor geldt geen vaste termijn.',
            '**Stadsdeel Partner (Uitgelicht)** geeft je alles van Lokale Partner. Je vermelding staat ook in het blok met uitgelichte partners op de pagina van jouw stadsdeel. Dat blok staat boven de gewone vermeldingen. Je deelt het met andere partners en wij beloven geen vaste plaats daarin.',
            'Een pakket geldt voor één vermelding.',
            'Een pakket heeft geen invloed op de volgorde van de zoekresultaten. Die volgorde hangt af van hoe goed een vermelding past bij de zoekopdracht.',
            'Wij beloven geen aantal bezoekers, klikken of klanten.',
        ]],
        ['title' => 'Bestellen', 'items' => [
            'Je kunt een pakket bestellen als wij hebben gecontroleerd dat je de eigenaar bent van de vermelding en als je e-mailadres is bevestigd.',
            'Je vult het bestelformulier in je portaal in. Controleer je gegevens voordat je de bestelling verstuurt. Is er toch iets fout gegaan? Betaal dan niet en mail ons.',
            'De overeenkomst ontstaat zodra wij je betaling hebben ontvangen. Tot dat moment zit je nergens aan vast. Een bestelling die na 14 dagen niet is betaald, mogen wij annuleren.',
            'De overeenkomst is in het Nederlands. Je bestellingen en facturen staan in je portaal.',
        ]],
        ['title' => 'Betalen', 'items' => [
            'Je betaalt het hele bedrag vooraf, online via Mollie of met een bankoverschrijving op basis van onze factuur. Er is geen automatische incasso.',
            'Online betalingen worden verwerkt door Mollie B.V. Wij delen daarvoor je betaal- en bestelgegevens met Mollie en haar groepsmaatschappijen.',
            'Je krijgt een factuur in je portaal. Als wij je pakket annuleren en het hele bedrag terugbetalen, krijg je een creditfactuur.',
            'Een prijswijziging geldt nooit voor een pakket dat je al hebt betaald.',
        ]],
        ['title' => 'Start, looptijd en verlenging', 'items' => [
            'Betaal je online, dan start je pakket zodra Mollie de betaling aan ons bevestigt. Betaal je per bank, dan starten wij je pakket binnen 2 werkdagen nadat wij het geld hebben ontvangen.',
            'Je pakket loopt 3 of 12 maanden, tot en met de datum die in je portaal staat. Voorbeeld: een pakket van 3 maanden dat start op 15 januari, loopt tot en met 15 april.',
            'Je pakket stopt daarna vanzelf. Er is **geen automatische verlenging** en je hoeft niet op te zeggen. Je vermelding blijft gratis staan, zonder de extra\'s.',
            'Wij sturen geen herinnering voordat je pakket afloopt.',
            'Je kunt een lopend pakket verlengen door hetzelfde pakket opnieuw te bestellen. De nieuwe periode start als de lopende periode eindigt, dus je verliest geen dagen.',
            'Wil je tijdens de looptijd een ander pakket? Mail ons, dan spreken wij samen af hoe dat gaat.',
            'Kunnen wij je pakket na je betaling niet starten? Dan lossen wij dat op of betalen wij het hele bedrag binnen 14 dagen terug.',
        ]],
        ['title' => 'Annuleren en geld terug', 'items' => [
            '**Eerste 14 dagen.** Je kunt een nieuw pakket annuleren tot en met 14 dagen na de start. Je hoeft geen reden te geven en krijgt het hele bedrag terug. Het pakket stopt dan direct.',
            '**Verlenging.** Een verlenging kun je annuleren tot de dag waarop de nieuwe periode start. Je krijgt dan het hele bedrag van de verlenging terug.',
            '**Daarna.** Na deze termijnen kun je niet tussentijds opzeggen en krijg je geen geld terug. Je pakket blijft actief tot de einddatum. Dit geldt ook als je bedrijf stopt, als je geen eigenaar meer bent of als je je account verwijdert.',
            '**Wij stoppen.** Stoppen wij met HappyAlmere of met je pakket, zonder dat dit komt doordat jij je niet aan deze voorwaarden houdt? Dan krijg je geld terug voor de dagen die je niet meer kunt gebruiken. Voorbeeld: van een pakket van 90 dagen zijn nog 30 dagen over. Je krijgt een derde van het bedrag terug.',
            '**Wij komen onze afspraken niet na.** Je houdt altijd de rechten die de wet je dan geeft, zoals het recht om de overeenkomst te ontbinden.',
            'Annuleren doe je per e-mail aan info@happyalmere.nl, met je bestelnummer (HA-...). De datum van je e-mail telt.',
            'Wij betalen binnen 14 dagen terug, op de manier waarop jij hebt betaald.',
        ]],
        ['title' => 'Jouw teksten en foto\'s', 'items' => [
            'Jij zorgt dat je teksten, foto\'s en andere gegevens kloppen, dat je ze mag gebruiken en dat ze niet in strijd zijn met de wet of met rechten van anderen.',
            'Misleidende, beledigende, discriminerende of strafbare inhoud is niet toegestaan.',
            'Je houdt alle rechten op je teksten en foto\'s. Wij mogen ze gebruiken om je vermelding op HappyAlmere te tonen, zolang de vermelding er staat.',
            'Voldoet inhoud niet aan deze regels, dan mogen wij die weigeren of verwijderen. Wij mailen je dan waarom.',
            'Verwijder je je account, dan kun je je vermelding niet meer beheren en je facturen niet meer downloaden. Download je facturen dus eerst.',
        ]],
        ['title' => 'Als wij je pakket beperken of beëindigen', 'items' => [
            'Houd je je niet aan deze voorwaarden, dan vragen wij je per e-mail om dit binnen 7 dagen te herstellen.',
            'Herstel je het niet, dan mogen wij je pakket beperken of beëindigen. Je krijgt dan per e-mail de redenen.',
            'Beëindigen wij je pakket, dan doen wij dat niet eerder dan 30 dagen na die e-mail. Dit kan sneller als de wet dat eist, als er een dringende reden is die de wet erkent, of als je je herhaaldelijk niet aan deze voorwaarden houdt.',
            'Beëindigen wij je pakket omdat jij je niet aan deze voorwaarden houdt, dan krijg je geen geld terug.',
            'Ben je het niet eens met ons besluit, dan kun je reageren. Wij bekijken het dan opnieuw.',
        ]],
        ['title' => 'Storingen', 'intro' => [
            'Wij doen ons best om HappyAlmere goed bereikbaar te houden, maar kunnen niet beloven dat er nooit een storing is. Is de site door onze schuld langer dan 3 dagen achter elkaar niet bereikbaar? Dan verlengen wij je pakket met het aantal dagen dat de storing duurde.',
        ]],
        ['title' => 'Aansprakelijkheid', 'items' => [
            'Komen wij een afspraak niet na en heb je daardoor schade, dan vergoeden wij je directe schade. Het maximum is het bedrag dat je ons in de 12 maanden daarvoor hebt betaald, met een ondergrens van € 250.',
            'Wij vergoeden geen indirecte schade, zoals gemiste omzet of winst.',
            'Deze grenzen gelden niet bij opzet of bewuste roekeloosheid van ons, of als de wet een grens verbiedt.',
            'Kunnen wij een afspraak niet nakomen door overmacht, dan vergoeden wij geen schade.',
        ]],
        ['title' => 'Gegevens en statistieken', 'items' => [
            'In je portaal zie je hoe vaak je vermelding in de laatste 30 dagen is bekeken en hoe vaak op je website is geklikt. Je ziet geen gegevens van losse bezoekers.',
            'Hoe wij met persoonsgegevens omgaan, staat op happyalmere.nl/privacy. Bestellingen en facturen bewaren wij 7 jaar, omdat de belastingwet dat eist.',
        ]],
        ['title' => 'Wijziging van deze voorwaarden', 'intro' => [
            'Wij mogen deze voorwaarden wijzigen. Heb je een lopend pakket, dan mailen wij je minstens 15 dagen van tevoren. Voor een pakket dat je al hebt betaald, blijven de voorwaarden gelden van de dag waarop je betaalde, tenzij de wet iets anders eist.',
        ]],
        ['title' => 'Klachten en recht', 'items' => [
            'Heb je een klacht? Mail naar info@happyalmere.nl. Je krijgt binnen 14 dagen een inhoudelijk antwoord.',
            'Op deze overeenkomst is Nederlands recht van toepassing. Komen wij er samen niet uit, dan beslist de rechter die volgens de wet bevoegd is.',
            'Is een deel van deze voorwaarden niet geldig, dan blijft de rest gelden.',
            'Bestaat er een vertaling van deze voorwaarden, dan is de Nederlandse tekst beslissend.',
        ]],
    ];
}

/** The public phone number as a link to call, or '' when it is not set. */
function happy_phone_link(): string
{
    $phone = trim((string) (happy_load_config()['company_phone'] ?? ''));
    return $phone === '' ? '' : '<a href="tel:' . e((string) preg_replace('/[^0-9+]/', '', $phone)) . '">' . e($phone) . '</a>';
}

function view_terms(): string
{
    $inline = static fn(string $s): string => str_replace(
        'info@happyalmere.nl',
        '<a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a>',
        (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($s))
    );
    $body = '';
    foreach (happy_terms_articles() as $i => $article) {
        $body .= '<h2>' . ($i + 1) . '. ' . e($article['title']) . '</h2>';
        if (($article['block'] ?? '') === 'seller') {
            $body .= '<p>' . implode('<br>', array_map(
                static fn(string $line): string => str_starts_with($line, 'Telefoon: ') ? 'Telefoon: ' . happy_phone_link() : $inline($line),
                happy_terms_seller_lines()
            )) . '</p>';
        } elseif (($article['block'] ?? '') === 'prices') {
            $body .= '<table class="data-table price-table"><thead><tr><th scope="col">Pakket</th><th scope="col">Looptijd</th><th scope="col">Excl. btw</th><th scope="col">Incl. '
                . happy_vat_rate_percent() . '% btw</th></tr></thead><tbody>';
            foreach (happy_terms_price_rows() as $row) {
                $body .= '<tr><td>' . implode('</td><td>', array_map('e', $row)) . '</td></tr>';
            }
            $body .= '</tbody></table>';
        }
        foreach ($article['intro'] ?? [] as $paragraph) {
            $body .= '<p>' . $inline($paragraph) . '</p>';
        }
        if (isset($article['items'])) {
            $body .= '<ol><li>' . implode('</li><li>', array_map($inline, $article['items'])) . '</li></ol>';
        }
    }
    $isEn = happy_is_en();
    $note = $isEn
        ? '<p class="lead">These are the terms for our paid partner packages. They are in Dutch, and the Dutch text is binding. In short: you pay in advance, nothing renews by itself, and you get a full refund if you cancel within 14 days after the start. After that there is no refund.</p>'
        : '<p class="lead">Dit zijn de voorwaarden voor onze betaalde partnerpakketten. Een gewone vermelding is gratis.</p>';
    return '<section class="wrap section prose"><p class="eyebrow page-eyebrow">' . ($isEn ? 'Partner packages' : 'Partnerpakketten') . '</p><h1>' . e(t('terms_title')) . '</h1>'
        . $note
        . '<div class="page-actions"><a class="button-secondary" href="/voorwaarden.pdf">' . e(t('terms_download')) . '</a></div>'
        . '<div lang="nl"><p class="muted">Versie ' . HAPPY_TERMS_VERSION . '</p>' . $body . '</div></section>';
}

function happy_terms_pdf(): string
{
    $pages = [];
    $lines = [];
    $y = 780.0;
    $room = static function (float $needed) use (&$pages, &$lines, &$y): void {
        if ($y - $needed < 60) {
            $pages[] = [$lines, []];
            $lines = [];
            $y = 780.0;
        }
    };
    $write = static function (string $text, float $x = 50, bool $bold = false, string $number = '') use (&$lines, &$y, $room): void {
        $parts = happy_pdf_wrap(str_replace('**', '', $text), $x > 50 ? 90 : 95);
        $room(14 * (count($parts) - 1)); // Never split a paragraph over two pages.
        foreach ($parts as $i => $part) {
            if ($i === 0 && $number !== '') {
                $lines[] = [50, $y, 10, false, $number, false];
            }
            $lines[] = [$x, $y, 10, $bold, $part, false];
            $y -= 14;
        }
        $y -= 4;
    };

    $title = 'Algemene voorwaarden partnerpakketten HappyAlmere';
    $lines[] = [50, $y, 16, true, $title, false];
    $y -= 20;
    $write('Versie ' . HAPPY_TERMS_VERSION);
    foreach (happy_terms_articles() as $i => $article) {
        $prices = ($article['block'] ?? '') === 'prices';
        $room($prices ? 130 : 50); // Keep a heading with the text or table below it.
        $y -= 10;
        $write(($i + 1) . '. ' . $article['title'], 50, true);
        if (($article['block'] ?? '') === 'seller') {
            foreach (happy_terms_seller_lines() as $line) {
                $write($line);
            }
        } elseif ($prices) {
            foreach ([['Pakket', 'Looptijd', 'Excl. btw', 'Incl. ' . happy_vat_rate_percent() . '% btw'], ...happy_terms_price_rows()] as $r => $row) {
                foreach ([[50, false], [270, false], [440, true], [545, true]] as $c => [$x, $right]) {
                    $lines[] = [$x, $y, 10, $r === 0, $row[$c], $right];
                }
                $y -= 16;
            }
            $y -= 4;
        }
        foreach ($article['intro'] ?? [] as $paragraph) {
            $write($paragraph);
        }
        foreach ($article['items'] ?? [] as $n => $item) {
            $write($item, 80, false, ($i + 1) . '.' . ($n + 1));
        }
    }
    $pages[] = [$lines, []];
    foreach ($pages as $n => &$page) {
        $page[0][] = [545, 35, 9, false, 'Versie ' . HAPPY_TERMS_VERSION . ', pagina ' . ($n + 1) . ' van ' . count($pages), true];
    }
    unset($page);
    return happy_pdf_document($pages, $title);
}
