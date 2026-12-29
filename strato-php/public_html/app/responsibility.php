<?php
declare(strict_types=1);

/**
 * Who is responsible for what, the rules for people who send something in, and how to report illegal
 * content (/verantwoordelijkheid and /responsibility). The paid packages have their own terms in terms.php.
 *
 * Raise the date with every change of meaning; Git holds the text of each version.
 */
const HAPPY_RULES_DATE = '2026-12-30';

/** Highest compensation (EUR) for organisations that use the free functions; the same floor as article 11 of the terms of sale. */
const HAPPY_FREE_USE_MAX_EUR = 250;

/** The line under a form that makes the rules part of the agreement. */
function happy_rules_hint(string $action): string
{
    $link = '<a href="' . e(happy_route_path('responsibility')) . '#regels" target="_blank">';
    return '<p class="field-hint">' . (happy_is_en()
        ? e($action) . ' you accept our ' . $link . 'rules for users</a> (opens in a new tab).'
        : e($action) . ' ga je akkoord met onze ' . $link . 'regels voor gebruikers</a> (opent in een nieuw tabblad).') . '</p>';
}

function view_responsibility(): string
{
    $isEn = happy_is_en();
    $cfg = happy_load_config();
    $value = static fn(string $key): string => trim((string) ($cfg[$key] ?? ''));
    $name = $value('controller_name') ?: 'HappyAlmere';
    $phone = happy_phone_link();
    $company = array_filter([
        '<strong>' . e($name) . '</strong>' . ($name === 'HappyAlmere' ? '' : ($isEn ? ' (trade name: HappyAlmere)' : ' (handelsnaam: HappyAlmere)')),
        e($value('controller_address')),
        $value('controller_kvk') === '' ? '' : ($isEn ? 'Chamber of Commerce (KvK) no. ' : 'KvK-nummer ') . e($value('controller_kvk')),
        $value('company_vat_id') === '' ? '' : ($isEn ? 'VAT ID ' : 'Btw-id ') . e($value('company_vat_id')),
        'E-mail: <a href="mailto:info@happyalmere.nl">info@happyalmere.nl</a>',
        $phone === '' ? '' : ($isEn ? 'Phone: ' : 'Telefoon: ') . $phone,
    ]);
    $companyHtml = implode('<br>', $company);
    $who = e($name);
    $max = HAPPY_FREE_USE_MAX_EUR;
    $date = $isEn ? date('j F Y', (int) strtotime(HAPPY_RULES_DATE)) : date('d-m-Y', (int) strtotime(HAPPY_RULES_DATE));

    if ($isEn) {
        return <<<HTML
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Clear agreements</p>
    <h1>Who is responsible for what</h1>
    <p class="lead">HappyAlmere shows places and events in Almere. We are responsible for our website and for how we work. The business or organiser is responsible for what it offers you.</p>
    <h2 id="contact">Who we are and how to reach us</h2>
    <p>{$companyHtml}</p>
    <p>This is also the contact point for users and for public authorities under the EU Digital Services Act. You can write to us in Dutch or English. A person reads your message.</p>
    <h2>What we are responsible for</h2>
    <ul>
        <li>We put together our own texts with care, and a person checks what others send in before it is published.</li>
        <li>We correct a mistake when we learn about it, usually within 5 working days.</li>
        <li>We protect your account and your personal data as the law requires. See our <a href="/privacy">privacy page</a>.</li>
        <li>We show which businesses pay us. They carry the label "Local partner".</li>
        <li>We keep our agreements on paid packages. Those are in the <a href="/voorwaarden">terms of sale (in Dutch)</a>.</li>
    </ul>
    <h2>What others are responsible for</h2>
    <ul>
        <li><strong>The business</strong> is responsible for its products, services, prices, opening hours and safety. If you buy or book something there, your agreement is with that business and not with us.</li>
        <li><strong>The organiser</strong> is responsible for an event: whether it takes place, the time, the entrance fee and safety.</li>
        <li><strong>The person who sends something in</strong> is responsible for that text or photo being correct and allowed.</li>
        <li><strong>Other websites</strong> that we link to are responsible for their own content and privacy.</li>
    </ul>
    <h2>What we cannot promise</h2>
    <p>Details can change without us knowing. Example: a shop closes earlier on a public holiday, but our page still shows the normal hours. So check the official website before you go. We also cannot promise that HappyAlmere always works without interruption.</p>
    <p>This page does not take away any rights that the law gives you. If we do something wrong and the law makes us liable for it, we remain liable.</p>
    <h2>How we order places</h2>
    <p>Search results are ordered by how well a place matches your search. Nobody can pay for a higher place there. On a district page, paying partners can appear in a separate block above the other listings, with a label.</p>
    <h2 id="regels">Rules for users</h2>
    <p>These rules apply when you create an account or send in a place, change, event or photo.</p>
    <ol>
        <li>Only send in what is correct and what you are allowed to use. Do not include personal data of others without their permission.</li>
        <li>Content that is illegal, misleading, insulting or discriminating, or that infringes the rights of others, is not allowed.</li>
        <li>You keep the rights to your texts and photos. We may show them on HappyAlmere, and shorten or translate texts, for as long as they are on the site.</li>
        <li>A person decides what we publish, and no automated system does this. We may refuse, change or remove content that breaks these rules or is no longer correct. In serious or repeated cases we may close your account.</li>
        <li>We e-mail you the reason for such a decision. If you disagree, reply to info@happyalmere.nl and explain why. We then look at it again. You can always go to court.</li>
        <li>Do you use the free functions for your business or organisation? Then we compensate direct loss only, up to € {$max}, and no lost turnover or profit. This limit does not apply to consumers, in case of intent or deliberate recklessness on our side, or where the law does not allow it.</li>
        <li>If we change these rules in an important way, we tell account holders beforehand. Dutch law applies. Consumers keep the protection of the country where they live.</li>
    </ol>
    <section id="melden" class="correction-box">
        <h2>Report illegal content</h2>
        <p>Do you see something on HappyAlmere that you think is illegal, such as a photo used without permission, fraud or discrimination? E-mail <a href="mailto:info@happyalmere.nl?subject=Report%20illegal%20content">info@happyalmere.nl</a> with:</p>
        <ul>
            <li>the web address (URL) of the page;</li>
            <li>why you think it is illegal;</li>
            <li>your name and e-mail address (not needed for a report about sexual abuse of children);</li>
            <li>a statement that you believe in good faith that your report is correct and complete.</li>
        </ul>
        <p>We confirm that we received your report, assess it carefully and tell you what we decided and what you can do if you disagree. Is someone in danger right now? Call 112 first.</p>
        <p class="muted">Is it only a mistake, such as wrong opening hours? Use <a href="/privacy#correctie">correction or removal</a>.</p>
    </section>
    <p class="muted">Applies from {$date}.</p>
</section>
HTML;
    }

    return <<<HTML
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Duidelijke afspraken</p>
    <h1>Wie is waarvoor verantwoordelijk</h1>
    <p class="lead">HappyAlmere laat plekken en activiteiten in Almere zien. Wij zijn verantwoordelijk voor onze website en voor hoe wij werken. De ondernemer of organisator is verantwoordelijk voor wat die je aanbiedt.</p>
    <h2 id="contact">Wie wij zijn en hoe je ons bereikt</h2>
    <p>{$companyHtml}</p>
    <p>Dit is ook het contactpunt voor gebruikers en voor de overheid volgens de Europese Digital Services Act. Je kunt ons schrijven in het Nederlands of Engels. Een mens leest je bericht.</p>
    <h2>Waar wij verantwoordelijk voor zijn</h2>
    <ul>
        <li>Wij stellen onze eigen teksten zorgvuldig samen. Wat anderen insturen, bekijkt een mens voordat het op de site komt.</li>
        <li>Wij herstellen een fout als we die kennen, doorgaans binnen 5 werkdagen.</li>
        <li>Wij beveiligen je account en je persoonsgegevens zoals de wet dat eist. Zie onze <a href="/privacy">privacypagina</a>.</li>
        <li>Wij laten zien welke ondernemers ons betalen. Zij hebben het label "Lokale partner".</li>
        <li>Wij houden ons aan de afspraken over betaalde pakketten. Die staan in de <a href="/voorwaarden">algemene voorwaarden</a>.</li>
    </ul>
    <h2>Waar anderen verantwoordelijk voor zijn</h2>
    <ul>
        <li><strong>De ondernemer</strong> is verantwoordelijk voor de eigen producten, diensten, prijzen, openingstijden en veiligheid. Koop of boek je daar iets, dan heb je een overeenkomst met die ondernemer en niet met ons.</li>
        <li><strong>De organisator</strong> is verantwoordelijk voor een activiteit: of die doorgaat, de tijd, de toegangsprijs en de veiligheid.</li>
        <li><strong>Wie iets instuurt</strong>, is ervoor verantwoordelijk dat die tekst of foto klopt en mag.</li>
        <li><strong>Andere websites</strong> waar wij naar linken, zijn verantwoordelijk voor hun eigen inhoud en privacy.</li>
    </ul>
    <h2>Wat wij niet kunnen beloven</h2>
    <p>Gegevens kunnen veranderen zonder dat wij het weten. Voorbeeld: een winkel sluit op een feestdag eerder, maar bij ons staan nog de gewone tijden. Controleer daarom de officiële website voordat je gaat. Wij kunnen ook niet beloven dat HappyAlmere altijd zonder storing werkt.</p>
    <p>Deze pagina neemt geen rechten weg die de wet je geeft. Doen wij iets fout en zijn wij daar volgens de wet aansprakelijk voor, dan blijven wij dat.</p>
    <h2>Hoe wij plekken ordenen</h2>
    <p>Zoekresultaten staan op volgorde van hoe goed een plek past bij je zoekopdracht. Niemand kan daar een hogere plek kopen. Op een stadsdeelpagina kunnen betalende partners in een apart blok boven de andere vermeldingen staan, met een label.</p>
    <h2 id="regels">Regels voor gebruikers</h2>
    <p>Deze regels gelden als je een account maakt of een plek, wijziging, activiteit of foto instuurt.</p>
    <ol>
        <li>Stuur alleen in wat klopt en wat je mag gebruiken. Zet er geen persoonsgegevens van anderen in zonder hun toestemming.</li>
        <li>Inhoud die strafbaar, misleidend, beledigend of discriminerend is, of die rechten van anderen schendt, is niet toegestaan.</li>
        <li>Je houdt de rechten op je teksten en foto's. Wij mogen ze op HappyAlmere tonen, en teksten inkorten of vertalen, zolang ze op de site staan.</li>
        <li>Een mens beslist wat wij plaatsen, geen automatisch systeem. Wij mogen inhoud weigeren, aanpassen of verwijderen die niet aan deze regels voldoet of niet meer klopt. In ernstige gevallen of bij herhaling mogen wij je account sluiten.</li>
        <li>Wij mailen je de reden van zo'n besluit. Ben je het er niet mee eens? Mail dan naar info@happyalmere.nl waarom. Wij bekijken het opnieuw. Je kunt altijd naar de rechter.</li>
        <li>Gebruik je de gratis functies voor je bedrijf of organisatie? Dan vergoeden wij alleen directe schade, tot maximaal € {$max}, en geen gemiste omzet of winst. Deze grens geldt niet voor consumenten, niet bij opzet of bewuste roekeloosheid van ons, en niet als de wet zo'n grens verbiedt.</li>
        <li>Veranderen wij deze regels op een belangrijk punt, dan laten wij dat accounthouders vooraf weten. Nederlands recht geldt. Consumenten houden de bescherming van het land waar zij wonen.</li>
    </ol>
    <section id="melden" class="correction-box">
        <h2>Illegale inhoud melden</h2>
        <p>Zie je op HappyAlmere iets dat volgens jou niet mag van de wet, zoals een foto zonder toestemming, oplichting of discriminatie? Mail naar <a href="mailto:info@happyalmere.nl?subject=Melding%20illegale%20inhoud">info@happyalmere.nl</a> met:</p>
        <ul>
            <li>het webadres (URL) van de pagina;</li>
            <li>waarom het volgens jou niet mag;</li>
            <li>je naam en e-mailadres (niet nodig bij een melding over seksueel misbruik van kinderen);</li>
            <li>een verklaring dat je melding volgens jou eerlijk, juist en volledig is.</li>
        </ul>
        <p>Wij bevestigen dat we je melding hebben gekregen, beoordelen die zorgvuldig en laten je weten wat we besluiten en wat je kunt doen als je het er niet mee eens bent. Is iemand nu in gevaar? Bel dan eerst 112.</p>
        <p class="muted">Is het alleen een fout, zoals een verkeerde openingstijd? Gebruik dan <a href="/privacy#correctie">correctie of verwijdering</a>.</p>
    </section>
    <p class="muted">Geldt vanaf {$date}.</p>
</section>
HTML;
}
