<?php
declare(strict_types=1);

/**
 * What visitors can expect, who is responsible for what, the rules for people who send something in, and how to report illegal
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
    $max = HAPPY_FREE_USE_MAX_EUR;
    $date = $isEn ? date('j F Y', (int) strtotime(HAPPY_RULES_DATE)) : date('d-m-Y', (int) strtotime(HAPPY_RULES_DATE));

    if ($isEn) {
        return <<<HTML
<section class="wrap section prose">
    <p class="eyebrow page-eyebrow">Working together</p>
    <h1>What you can expect from us</h1>
    <p class="lead">HappyAlmere brings the best of Almere together in one place, with care and free of charge for visitors. This page shows what we do for you and what you arrange directly with the business or organiser.</p>
    <h2>What we do for you</h2>
    <ul>
        <li><strong>Checked by people.</strong> A person looks at every place, event and photo that others send in before it goes online.</li>
        <li><strong>Kept up to date with your help.</strong> Did you spot something? Tell us, and we are happy to update it.</li>
        <li><strong>Your privacy comes first.</strong> No tracking and no selling of data. Read more on our <a href="/privacy">privacy page</a>.</li>
        <li><strong>Fair search results.</strong> The place that matches your search best comes first. Nobody can buy a higher place there.</li>
        <li><strong>Open about partners.</strong> Businesses that support us carry the label "Local partner". On a district page they can have their own block above the other listings.</li>
    </ul>
    <h2>What you arrange with the business or organiser</h2>
    <p>We help you find a place, and the business or organiser takes it from there:</p>
    <ul>
        <li><strong>The business</strong> is responsible for its products, services, prices, opening hours and safety. If you buy or book something, your agreement is with that business.</li>
        <li><strong>The organiser</strong> is responsible for the event, the time, the entrance fee and safety.</li>
        <li><strong>Whoever sends something in</strong> is responsible for that text or photo.</li>
        <li><strong>Other websites</strong> are responsible for their own content and privacy.</li>
    </ul>
    <p><strong>Tip for a good visit:</strong> check the official website before you go. Example: on a public holiday a shop may close earlier than usual. Our information helps you on your way, and the business always has the latest details.</p>
    <p>We work on HappyAlmere all the time, so a page may be briefly unavailable. You keep all the rights that the law gives you.</p>
    <h2 id="contact">Who we are and how to reach us</h2>
    <p>{$companyHtml}</p>
    <p>Write to us in Dutch or English, and a person reads your message. This is also our contact point for users and public authorities under the EU Digital Services Act.</p>
    <h2 id="regels">Rules for users</h2>
    <p>With these rules HappyAlmere stays pleasant and reliable for everyone. They apply when you create an account or send in a place, change, event or photo.</p>
    <ol>
        <li>Send in what is correct and what you are allowed to use. Only include personal data of others with their permission.</li>
        <li>Keep it honest and respectful. Content that is illegal, misleading, insulting or discriminating, or that infringes the rights of others, has no place here.</li>
        <li>You keep the rights to your texts and photos. We may show them on HappyAlmere free of charge, and shorten or translate texts, for as long as they are on the site.</li>
        <li>We decide what fits HappyAlmere. A person makes that choice, not an automated system. We may refuse, change or remove content that breaks these rules, is no longer correct or does not fit the guide, and close an account in serious or repeated cases.</li>
        <li>We e-mail you the reason. If you see it differently, e-mail info@happyalmere.nl and we look at it again. You can always go to court.</li>
        <li>The free functions are an extra from us. We may change or stop them.</li>
        <li>Do you use the free functions for your business or organisation? Then we compensate direct loss only, up to € {$max}, and no lost turnover or profit. If someone holds us liable for something that you sent in against these rules, you compensate our loss. This rule does not apply to consumers, in case of intent or deliberate recklessness on our side, or where the law does not allow it.</li>
        <li>If we change these rules in an important way, we tell account holders beforehand. Dutch law applies. Consumers keep the protection of the country where they live.</li>
    </ol>
    <section id="melden" class="correction-box">
        <h2>Report illegal content</h2>
        <p>Help us keep HappyAlmere safe. Do you see something that you think is illegal, such as a photo used without permission, fraud or discrimination? E-mail <a href="mailto:info@happyalmere.nl?subject=Report%20illegal%20content">info@happyalmere.nl</a> with:</p>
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
    <p class="eyebrow page-eyebrow">Samen goed geregeld</p>
    <h1>Wat je van ons mag verwachten</h1>
    <p class="lead">HappyAlmere brengt het mooiste van Almere bij elkaar, met zorg en gratis voor bezoekers. Op deze pagina lees je wat wij voor je doen en wat je rechtstreeks met de ondernemer of organisator regelt.</p>
    <h2>Wat wij voor je doen</h2>
    <ul>
        <li><strong>Bekeken door mensen.</strong> Elke plek, activiteit en foto die anderen insturen, bekijkt een mens voordat die online komt.</li>
        <li><strong>Actueel met jouw hulp.</strong> Zie je iets dat anders is? Laat het weten, dan passen wij het graag aan.</li>
        <li><strong>Jouw privacy voorop.</strong> Geen tracking en geen verkoop van gegevens. Lees meer op onze <a href="/privacy">privacypagina</a>.</li>
        <li><strong>Eerlijke zoekresultaten.</strong> De plek die het best past bij je zoekopdracht staat bovenaan. Niemand kan daar een hogere plek kopen.</li>
        <li><strong>Open over partners.</strong> Ondernemers die ons steunen, hebben het label "Lokale partner". Op een stadsdeelpagina kunnen zij een eigen blok boven de andere vermeldingen hebben.</li>
    </ul>
    <h2>Wat je met de ondernemer of organisator regelt</h2>
    <p>Wij helpen je een plek te vinden. Daarna neemt de ondernemer of organisator het over:</p>
    <ul>
        <li><strong>De ondernemer</strong> is verantwoordelijk voor de eigen producten, diensten, prijzen, openingstijden en veiligheid. Koop of boek je iets, dan heb je een overeenkomst met die ondernemer.</li>
        <li><strong>De organisator</strong> is verantwoordelijk voor de activiteit, de tijd, de toegangsprijs en de veiligheid.</li>
        <li><strong>Wie iets instuurt</strong>, is verantwoordelijk voor die tekst of foto.</li>
        <li><strong>Andere websites</strong> zijn verantwoordelijk voor hun eigen inhoud en privacy.</li>
    </ul>
    <p><strong>Tip voor een goed bezoek:</strong> kijk voor vertrek op de officiële website. Voorbeeld: op een feestdag sluit een winkel soms eerder. Onze informatie helpt je op weg, en de ondernemer heeft altijd de laatste gegevens.</p>
    <p>Wij werken steeds aan HappyAlmere. Daardoor kan een pagina even niet bereikbaar zijn. Je houdt alle rechten die de wet je geeft.</p>
    <h2 id="contact">Wie wij zijn en hoe je ons bereikt</h2>
    <p>{$companyHtml}</p>
    <p>Schrijf ons in het Nederlands of Engels, en een mens leest je bericht. Dit is ook ons contactpunt voor gebruikers en overheid volgens de Europese Digital Services Act.</p>
    <h2 id="regels">Regels voor gebruikers</h2>
    <p>Met deze regels blijft HappyAlmere prettig en betrouwbaar voor iedereen. Ze gelden als je een account maakt of een plek, wijziging, activiteit of foto instuurt.</p>
    <ol>
        <li>Stuur in wat klopt en wat je mag gebruiken. Zet er alleen persoonsgegevens van anderen in met hun toestemming.</li>
        <li>Houd het eerlijk en respectvol. Inhoud die strafbaar, misleidend, beledigend of discriminerend is, of die rechten van anderen schendt, hoort hier niet.</li>
        <li>Je houdt de rechten op je teksten en foto's. Wij mogen ze gratis op HappyAlmere tonen, en teksten inkorten of vertalen, zolang ze op de site staan.</li>
        <li>Wij beslissen wat bij HappyAlmere past. Een mens maakt die keuze, geen automatisch systeem. Wij mogen inhoud weigeren, aanpassen of verwijderen die niet aan deze regels voldoet, niet meer klopt of niet bij de gids past. In ernstige gevallen of bij herhaling mogen wij een account sluiten.</li>
        <li>Wij mailen je de reden. Zie je het anders? Mail info@happyalmere.nl, dan kijken wij er opnieuw naar. Je kunt altijd naar de rechter.</li>
        <li>De gratis functies zijn een extra van ons. Wij mogen ze veranderen of stoppen.</li>
        <li>Gebruik je de gratis functies voor je bedrijf of organisatie? Dan vergoeden wij alleen directe schade, tot maximaal € {$max}, en geen gemiste omzet of winst. Stelt iemand ons aansprakelijk voor iets dat jij in strijd met deze regels hebt ingestuurd, dan vergoed jij onze schade. Deze regel geldt niet voor consumenten, niet bij opzet of bewuste roekeloosheid van ons, en niet als de wet dit verbiedt.</li>
        <li>Veranderen wij deze regels op een belangrijk punt, dan laten wij dat accounthouders vooraf weten. Nederlands recht geldt. Consumenten houden de bescherming van het land waar zij wonen.</li>
    </ol>
    <section id="melden" class="correction-box">
        <h2>Illegale inhoud melden</h2>
        <p>Help ons HappyAlmere veilig te houden. Zie je iets dat volgens jou niet mag van de wet, zoals een foto zonder toestemming, oplichting of discriminatie? Mail naar <a href="mailto:info@happyalmere.nl?subject=Melding%20illegale%20inhoud">info@happyalmere.nl</a> met:</p>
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
