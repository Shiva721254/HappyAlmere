<?php
declare(strict_types=1);

/**
 * Typing practice ("Typen oefenen", /typen and /typing).
 *
 * A free-form typing trainer for young people in Almere. The page is rendered on the server; the
 * practice itself runs in the browser through one small first-party script (/assets/js/typing.js).
 * Nothing is sent back to the server and nothing is stored: no cookies, no localStorage, no account.
 *
 * Because the rest of the site is strictly zero-JS, only this route relaxes the Content Security
 * Policy, and only to script-src 'self' (no inline script, no third-party script). See
 * happy_send_typing_csp().
 */

/** Paths of the typing page per locale. */
function happy_typing_paths(): array
{
    return ['/typen', '/typing', '/typen-oefenen', '/typing-practice'];
}

/**
 * Practice texts per language and level. Original texts written for HappyAlmere.
 * Levels: easy (short words, full stops), medium (commas, longer words), hard (numbers, symbols, quotes).
 * Plain ASCII on purpose, so every character can be typed on a standard keyboard without dead keys.
 *
 * @return array<string, array<string, list<string>>>
 */
function happy_typing_texts(): array
{
    return [
        'nl' => [
            'easy' => [
                'Ik fiets elke dag naar school. De zon schijnt en de wind is zacht. Bij het water zie ik eenden en een boot. Ik ben op tijd en mijn vriend wacht al op mij.',
                'Na school gaan we naar het park. We spelen voetbal op het gras. Mijn zus neemt een bal mee en ik neem water mee. Om vijf uur gaan we weer naar huis.',
                'In de bieb lees ik een boek over de zee. Het boek is dik maar leuk. Ik leer veel over vissen en walvissen. Thuis vertel ik alles aan mijn moeder.',
                'Op zaterdag help ik opa in de tuin. We zetten bloemen in de grond en geven ze water. Daarna drinken we thee en eten we een koek. Opa zegt dat ik goed help.',
            ],
            'medium' => [
                'Almere is een jonge stad met veel water, bossen en fietspaden. Je kunt er wandelen langs het Weerwater, zwemmen bij het strand of een film kijken in het centrum. Er is altijd wel iets te doen, ook als het regent.',
                'Typen is een handige vaardigheid. Als je je vingers op de juiste toetsen houdt, hoef je niet meer naar het toetsenbord te kijken. Begin rustig, let op je fouten en word elke dag een beetje sneller.',
                'Mijn klas gaat volgende week op excursie naar een boerderij. We leren hoe koeien worden verzorgd, hoe kaas wordt gemaakt en waarom bijen zo belangrijk zijn. Ik neem een schrift mee, zodat ik alles kan opschrijven.',
                'Vrijwilligerswerk is een goede manier om nieuwe mensen te leren kennen. In de buurt kun je helpen bij een sportclub, in een buurthuis of bij een voedselbank. Je doet ervaring op en je helpt anderen tegelijk.',
            ],
            'hard' => [
                'Wist je dat een gewoon toetsenbord ongeveer 104 toetsen heeft? Toch gebruik je er bij het typen vooral zo\'n 30. Oefen daarom eerst de thuisrij (a, s, d, f en j, k, l, ;) en breid dat stap voor stap uit.',
                'Recept voor 4 pannenkoeken: 250 gram bloem, 2 eieren, 500 ml melk en een snufje zout. Klop alles 3 minuten tot een glad beslag. Bak ze in een hete pan (niet te dik!) en eet ze warm op.',
                'Een sterk wachtwoord is lang, uniek en moeilijk te raden. Gebruik bijvoorbeeld een zin van vier of vijf woorden, zoals \'groene-fiets-springt-over-tafels\', en gebruik het nooit opnieuw voor andere websites of apps.',
                'De bus van 08:12 kwam vandaag 7 minuten te laat. Gelukkig had Sami zijn huiswerk al af: wiskunde (opgave 3 t/m 9), Engels en een korte samenvatting van hoofdstuk 4. \'Dat scheelt stress,\' zei hij lachend.',
            ],
        ],
        'en' => [
            'easy' => [
                'I ride my bike to school every day. The sun is warm and the wind is soft. By the lake I see ducks and a small boat. I am on time and my friend waits for me.',
                'After school we go to the park. We play football on the grass. My sister brings a ball and I bring some water. At five we all walk back home.',
                'At the library I read a book about the sea. The book is thick but fun. I learn a lot about fish and whales. At home I tell my mum all about it.',
                'On Saturday I help my grandpa in the garden. We put new flowers in the ground and give them water. Then we drink tea and eat a cookie together.',
            ],
            'medium' => [
                'Almere is a young city with lots of water, woods and cycle paths. You can walk along the Weerwater, swim at the beach or watch a film in the city centre. There is always something to do, even when it rains.',
                'Typing is a useful skill. When you keep your fingers on the right keys, you no longer need to look at the keyboard. Start slowly, pay attention to your mistakes and get a little faster every day.',
                'Next week my class is going on a trip to a farm. We will learn how cows are looked after, how cheese is made and why bees are so important. I am bringing a notebook so I can write everything down.',
                'Volunteering is a great way to meet new people. In your neighbourhood you can help at a sports club, a community centre or a food bank. You gain experience and help others at the same time.',
            ],
            'hard' => [
                'Did you know that a standard keyboard has about 104 keys? Yet when typing you mostly use around 30 of them. So practise the home row first (a, s, d, f and j, k, l, ;) and expand step by step.',
                'Recipe for 4 pancakes: 250 grams of flour, 2 eggs, 500 ml of milk and a pinch of salt. Whisk everything for 3 minutes until smooth. Fry them in a hot pan (not too thick!) and eat them warm.',
                'A strong password is long, unique and hard to guess. For example, use a sentence of four or five words, like \'green-bike-jumps-over-tables\', and never reuse it for other websites or apps.',
                'The 08:12 bus was 7 minutes late today. Luckily, Sami had already finished his homework: maths (questions 3 to 9), English and a short summary of chapter 4. \'That saves a lot of stress,\' he said with a laugh.',
            ],
        ],
    ];
}

/** Interface strings the script needs, in the page locale. */
function happy_typing_ui_strings(bool $isEn): array
{
    return $isEn ? [
        'seconds' => 's',
        'resultTitle' => 'Your result',
        'wpm' => 'words per minute',
        'accuracy' => 'accuracy',
        'errors' => 'mistakes',
        'chars' => 'characters typed correctly',
        'missedTitle' => 'Keys to practise',
        'missedNone' => 'No mistakes at all. Impressive!',
        'space' => 'space',
        'finishedText' => 'You finished all the text before the time ran out.',
        'tierStart' => 'Good start! Keep your eyes on the screen and your fingers on the home row.',
        'tierGrow' => 'Nice work! Try to make fewer mistakes before you try to go faster.',
        'tierGood' => 'Great typing! You are faster than many beginners.',
        'tierPro' => 'Excellent! That is a really strong typing speed.',
        'accuracyTip' => 'Tip: aim for at least 95% accuracy. Speed comes by itself.',
        'announce' => 'Practice finished. {wpm} words per minute, {acc} percent accuracy, {err} mistakes.',
    ] : [
        'seconds' => 's',
        'resultTitle' => 'Jouw resultaat',
        'wpm' => 'woorden per minuut',
        'accuracy' => 'nauwkeurigheid',
        'errors' => 'fouten',
        'chars' => 'tekens goed getypt',
        'missedTitle' => 'Toetsen om te oefenen',
        'missedNone' => 'Helemaal geen fouten. Knap gedaan!',
        'space' => 'spatie',
        'finishedText' => 'Je hebt de hele tekst af voordat de tijd om was.',
        'tierStart' => 'Goed begin! Kijk naar het scherm en houd je vingers op de thuisrij.',
        'tierGrow' => 'Lekker bezig! Probeer eerst minder fouten te maken, daarna sneller te typen.',
        'tierGood' => 'Mooi getypt! Je bent sneller dan veel beginners.',
        'tierPro' => 'Uitstekend! Dat is echt een sterke typesnelheid.',
        'accuracyTip' => 'Tip: probeer minstens 95% nauwkeurig te typen. De snelheid komt vanzelf.',
        'announce' => 'Oefening klaar. {wpm} woorden per minuut, {acc} procent nauwkeurig, {err} fouten.',
    ];
}

/**
 * Re-sends the Content-Security-Policy for the typing page only: identical to the site-wide policy
 * plus script-src 'self', so the first-party practice script may run. header() replaces the earlier
 * header of the same name. The .htaccess copy of the policy skips this route (see .htaccess).
 */
function happy_send_typing_csp(): void
{
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; manifest-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'", true);
}

function view_typing(): string
{
    $isEn = happy_is_en();
    $loc = $isEn ? 'en' : 'nl';
    $data = [
        'texts' => happy_typing_texts(),
        'ui' => happy_typing_ui_strings($isEn),
        'defaultLang' => $loc,
    ];
    // JSON data block: browsers never execute type="application/json", so the strict CSP still applies.
    // JSON_HEX_TAG etc. make "</script>" or "<!--" inside a string harmless.
    $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $s = $isEn ? [
        'eyebrow' => 'Practice',
        'title' => 'Typing practice',
        'lead' => 'Learn to type faster and with fewer mistakes. Pick a text, start typing and see your speed and accuracy live. Free, without an account, and nothing you type leaves your device.',
        'settings' => 'Settings',
        'language' => 'Text language',
        'level' => 'Level',
        'easy' => 'Easy',
        'medium' => 'Medium',
        'hard' => 'Hard',
        'duration' => 'Time',
        'min1' => '1 minute',
        'min2' => '2 minutes',
        's30' => '30 seconds',
        'time' => 'Time left',
        'wpm' => 'Words/min',
        'accuracy' => 'Accuracy',
        'errors' => 'Mistakes',
        'textLabel' => 'Text to type',
        'inputLabel' => 'Type the text here. The timer starts with your first key.',
        'restart' => 'Start again',
        'newText' => 'New text',
        'noscript' => 'Typing practice needs JavaScript. Turn on JavaScript in your browser to start practising.',
        'howTitle' => 'How it works',
        'how1t' => 'Words per minute',
        'how1' => 'Every 5 correctly typed characters count as one word, because that is the average word length. We divide by the minutes you typed.',
        'how2t' => 'Accuracy',
        'how2' => 'The share of your key presses that were right the first time. A mistake you fix still counts as a mistake.',
        'how3t' => 'Tips',
        'how3' => 'Sit up straight, rest your fingers on the home row (ASDF and JKL;) and look at the screen, not at your hands.',
    ] : [
        'eyebrow' => 'Oefenen',
        'title' => 'Typen oefenen',
        'lead' => 'Leer sneller typen met minder fouten. Kies een tekst, begin met typen en zie direct je snelheid en nauwkeurigheid. Gratis, zonder account, en wat je typt blijft op je eigen apparaat.',
        'settings' => 'Instellingen',
        'language' => 'Taal van de tekst',
        'level' => 'Niveau',
        'easy' => 'Makkelijk',
        'medium' => 'Gemiddeld',
        'hard' => 'Moeilijk',
        'duration' => 'Tijd',
        'min1' => '1 minuut',
        'min2' => '2 minuten',
        's30' => '30 seconden',
        'time' => 'Tijd over',
        'wpm' => 'Woorden/min',
        'accuracy' => 'Nauwkeurig',
        'errors' => 'Fouten',
        'textLabel' => 'Tekst om over te typen',
        'inputLabel' => 'Typ hier de tekst. De tijd start bij je eerste toets.',
        'restart' => 'Opnieuw beginnen',
        'newText' => 'Nieuwe tekst',
        'noscript' => 'Voor typen oefenen is JavaScript nodig. Zet JavaScript aan in je browser om te beginnen.',
        'howTitle' => 'Zo werkt het',
        'how1t' => 'Woorden per minuut',
        'how1' => 'Elke 5 goed getypte tekens tellen als een woord, omdat dat de gemiddelde woordlengte is. Dat delen we door het aantal minuten dat je typte.',
        'how2t' => 'Nauwkeurigheid',
        'how2' => 'Het deel van je toetsaanslagen dat in een keer goed was. Een fout die je verbetert, telt toch als fout.',
        'how3t' => 'Tips',
        'how3' => 'Zit rechtop, leg je vingers op de thuisrij (ASDF en JKL;) en kijk naar het scherm, niet naar je handen.',
    ];

    $radio = static function (string $name, string $value, string $label, bool $checked): string {
        return '<label class="typing-option"><input type="radio" name="' . e($name) . '" value="' . e($value) . '"'
            . ($checked ? ' checked' : '') . '> <span>' . e($label) . '</span></label>';
    };

    ob_start();
    ?>
<section class="wrap section typing-page">
    <p class="eyebrow page-eyebrow"><?= e($s['eyebrow']) ?></p>
    <h1><?= e($s['title']) ?></h1>
    <p class="lead"><?= e($s['lead']) ?></p>

    <noscript><p class="typing-noscript"><?= e($s['noscript']) ?></p></noscript>

    <div class="typing-app" id="typing-app" hidden>
        <form class="typing-settings" id="typing-settings" aria-label="<?= e($s['settings']) ?>">
            <fieldset>
                <legend><?= e($s['language']) ?></legend>
                <?= $radio('lang', 'nl', 'Nederlands', !$isEn) ?>
                <?= $radio('lang', 'en', 'English', $isEn) ?>
            </fieldset>
            <fieldset>
                <legend><?= e($s['level']) ?></legend>
                <?= $radio('level', 'easy', $s['easy'], true) ?>
                <?= $radio('level', 'medium', $s['medium'], false) ?>
                <?= $radio('level', 'hard', $s['hard'], false) ?>
            </fieldset>
            <fieldset>
                <legend><?= e($s['duration']) ?></legend>
                <?= $radio('duration', '30', $s['s30'], false) ?>
                <?= $radio('duration', '60', $s['min1'], true) ?>
                <?= $radio('duration', '120', $s['min2'], false) ?>
            </fieldset>
        </form>

        <dl class="typing-stats" aria-label="<?= e($s['title']) ?>">
            <div><dt><?= e($s['time']) ?></dt><dd id="typing-time">60</dd></div>
            <div><dt><?= e($s['wpm']) ?></dt><dd id="typing-wpm">0</dd></div>
            <div><dt><?= e($s['accuracy']) ?></dt><dd id="typing-accuracy">100%</dd></div>
            <div><dt><?= e($s['errors']) ?></dt><dd id="typing-errors">0</dd></div>
        </dl>
        <div class="typing-progress" aria-hidden="true"><span id="typing-progress-bar"></span></div>

        <h2 class="visually-hidden" id="typing-text-label"><?= e($s['textLabel']) ?></h2>
        <div class="typing-text" id="typing-text" role="region" tabindex="0" aria-labelledby="typing-text-label"></div>

        <label class="typing-input-label" for="typing-input"><?= e($s['inputLabel']) ?></label>
        <textarea class="typing-input" id="typing-input" rows="3" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"></textarea>

        <div class="page-actions typing-actions">
            <button type="button" id="typing-restart"><?= e($s['restart']) ?></button>
            <button type="button" class="button-secondary" id="typing-new"><?= e($s['newText']) ?></button>
        </div>

        <section class="typing-result" id="typing-result" hidden aria-labelledby="typing-result-title"></section>
        <p class="visually-hidden" id="typing-announce" role="status" aria-live="polite"></p>
    </div>

    <h2><?= e($s['howTitle']) ?></h2>
    <div class="info-grid">
        <article class="info-card"><h3><?= e($s['how1t']) ?></h3><p><?= e($s['how1']) ?></p></article>
        <article class="info-card"><h3><?= e($s['how2t']) ?></h3><p><?= e($s['how2']) ?></p></article>
        <article class="info-card"><h3><?= e($s['how3t']) ?></h3><p><?= e($s['how3']) ?></p></article>
    </div>
</section>
<script type="application/json" id="typing-data"><?= $json ?></script>
    <?php
    return (string) ob_get_clean();
}
