<?php
declare(strict_types=1);

/**
 * Authoritative bilingual high-intent SEO Guide & Tag Collection catalog.
 * Backed dynamically by the normalized entry_tags table.
 */

function happy_guide_catalog(): array
{
    return [
        'expat' => [
            'tag' => 'expat',
            'slug_nl' => 'nieuw-in-almere',
            'slug_en' => 'expat-guide-almere',
            'name_nl' => 'Nieuw in Almere (Startgids)',
            'name_en' => 'Expat & Newcomer Guide to Almere',
            'title_nl' => 'Nieuw in Almere — Praktische Startgids voor Nieuwe Inwoners',
            'title_en' => 'Expat Guide to Almere — Essential Spots for Internationals & Newcomers',
            'meta_nl' => 'Nieuw in Almere? Ontdek het Stadhuisplein, gratis spreekuren, International School, ziekenhuis, DUIN, cultuur en fijne plekken om snel thuis te raken.',
            'meta_en' => 'Moving to or living in Almere as an international? Discover City Hall registration, International School Almere, English-friendly cinemas, waterfront dining, and free library help desks.',
            'intro_nl' => 'Net verhuisd naar Almere of wil je de stad beter leren kennen? Deze onafhankelijke startgids bundelt de belangrijkste praktische voorzieningen, bibliotheekspreekuren, internationale scholen en geliefde ontmoetingsplekken in Almere.',
            'intro_en' => 'New to Almere or settling in from abroad? This ad-free newcomer guide brings together essential practical services, International School Almere, free Dutch-language help desks, healthcare, and favorite local spots across the city.',
        ],
        'kids' => [
            'tag' => 'kids',
            'slug_nl' => 'met-kinderen-almere',
            'slug_en' => 'family-kids-almere',
            'name_nl' => 'Almere met Kinderen',
            'name_en' => 'Almere with Kids & Families',
            'title_nl' => 'Wat te doen in Almere met Kinderen — Gezinsuitjes & Speelplekken',
            'title_en' => 'Things to Do in Almere with Kids — Family Outings, Parks & Play',
            'meta_nl' => 'De leukste gezinsuitjes in Almere: Stadslandgoed De Kemphaan, Almere Jungle, Klimbos Fun Forest, kinderboerderijen, zwembaden, FunZone en BonteHond.',
            'meta_en' => 'Best family-friendly spots in Almere: De Kemphaan forest estate, Almere Jungle, Fun Forest zipline park, petting farms, indoor playgrounds, swimming pools, and youth theater.',
            'intro_nl' => 'Op zoek naar een fijn uitje met kinderen in Almere? Van buiten ravotten op De Kemphaan en klimmen tussen de bomen tot kinderboerderijen, overdekte speelparadijzen, zwembaden en jeugdtheater.',
            'intro_en' => 'Planning a family day out in Almere? From forest playgrounds and treetop ziplines at De Kemphaan to petting farms, indoor play centers, swimming pools, and youth theater.',
        ],
        'free' => [
            'tag' => 'free',
            'slug_nl' => 'gratis-uitjes-almere',
            'slug_en' => 'free-things-to-do-almere',
            'name_nl' => 'Gratis Uitjes in Almere',
            'name_en' => 'Free Things to Do in Almere',
            'title_nl' => 'Gratis Uitjes in Almere — Natuur, Stranden, Architectuur & Cultuur',
            'title_en' => 'Free Things to Do in Almere — Beaches, Forests, Land Art & Parks',
            'meta_nl' => 'Ontdek de mooiste gratis uitjes in Almere: Oostvaardersplassen, Almeerderstrand, De Groene Kathedraal, stadsparken, architectuurwijken en Repair Cafés.',
            'meta_en' => 'Explore the best free outings in Almere: Oostvaardersplassen wildlife trails, Almeerderstrand beach, The Green Cathedral land art, forests, architecture walks, and Repair Cafes.',
            'intro_nl' => 'Een leuke dag in Almere hoeft niets te kosten. Ontdek gratis toegankelijke bossen, stranden, bijzondere architectuurwijken, landschapskunst en laagdrempelige buurtinitiatieven.',
            'intro_en' => 'A great day out in Almere does not have to cost a euro. Explore freely accessible nature reserves, city beaches, iconic architecture neighborhoods, land art, and community workshops.',
        ],
        'rainy-day' => [
            'tag' => 'rainy-day',
            'slug_nl' => 'binnen-uitjes-almere',
            'slug_en' => 'rainy-day-almere',
            'name_nl' => 'Binnen-uitjes bij Regen',
            'name_en' => 'Rainy Day Indoor Picks',
            'title_nl' => 'Binnen-uitjes in Almere bij Regen — Theater, Bioscoop, Zwemmen & Horeca',
            'title_en' => 'Rainy Day in Almere — Best Indoor Activities, Cinema, Pools & Cafes',
            'meta_nl' => 'Regent het in Almere? Ontdek fijne overdekte plekken: Kunstlinie, Kinepolis, Corrosia, Almere Jungle, FunZone, Bowling Almere, zwembaden en gezellige horeca.',
            'meta_en' => 'Rainy weather in Almere? Discover cozy indoor picks: Kunstlinie theater, Kinepolis cinema, tropical Almere Jungle, bowling, indoor swimming pools, spa wellness, and local cafes.',
            'intro_nl' => 'Typisch Nederlands weer? Geen probleem — van tropische planten in Almere Jungle en films bij Kinepolis of Corrosia tot overdekt zwemmen, bowlen, wellness en warme koffieplekken.',
            'intro_en' => "Classic Dutch rain outside? Stay dry and enjoy Almere's indoor highlights: arthouse and mainstream cinema, tropical indoor gardens, swimming pools, bowling, spa wellness, and welcoming cafes.",
        ],
        'sustainable' => [
            'tag' => 'sustainable',
            'slug_nl' => 'duurzaam-almere',
            'slug_en' => 'sustainable-almere',
            'name_nl' => 'Duurzaam, Kringloop & Lokaal Voedsel',
            'name_en' => 'Sustainable, Thrift & Local Food',
            'title_nl' => 'Duurzaam Almere — Kringloopwinkels, Repair Cafés & Biologische Boerderijen',
            'title_en' => 'Sustainable Almere — Thrift Stores, Repair Cafes & Organic Urban Farms',
            'meta_nl' => 'Bewust en betaalbaar in Almere: biologische boerderijwinkels in Oosterwold en De Kemphaan, grote kringloopwinkels, Repair Cafés en voedselcollectieven.',
            'meta_en' => 'Shop and live sustainably in Almere: organic urban farms in Oosterwold and De Kemphaan, spacious thrift stores, neighborhood Repair Cafes, and local food cooperatives.',
            'intro_nl' => 'Almere barst van de duurzame en betaalbare initiatieven: van biologische boerderijwinkels en voedselcollectieven in Oosterwold tot ruime kringloopwinkels en vrijwillige Repair Cafés.',
            'intro_en' => 'Almere is packed with circular and local-food gems: from biodynamic farm shops and food cooperatives in Oosterwold to large second-hand department stores and volunteer Repair Cafes.',
        ],
        'waterfront' => [
            'tag' => 'waterfront',
            'slug_nl' => 'aan-het-water-almere',
            'slug_en' => 'waterfront-beaches-almere',
            'name_nl' => 'Aan het Water & Stranden',
            'name_en' => 'Waterfront, Beaches & Marinas',
            'title_nl' => 'Aan het Water in Almere — Stranden, Jachthavens, Terrassen & Watersport',
            'title_en' => 'Almere Waterfront — Beaches, Marinas, Watersports & Lakeside Dining',
            'meta_nl' => 'Geniet van het water in Almere: Almeerderstrand, Marina Muiderzand, Havenkom Almere Haven, Weerwater, watersport en restaurants met uitzicht over het meer.',
            'meta_en' => "Enjoy Almere's 42 km of coastline: Almeerderstrand beach, Marina Muiderzand, Havenkom harbor terraces, wakeboarding on Weerwater lake, sailing schools, and waterfront dining.",
            'intro_nl' => 'Met 42 kilometer kustlijn langs IJmeer, Gooimeer en het Weerwater is Almere een echte waterstad. Ontdek de mooiste stranden, jachthavens, watersportplekken en terrassen aan het water.',
            'intro_en' => 'With 42 kilometers of coastline along the IJmeer, Gooimeer, and Weerwater lakes, Almere is built for water lovers. Discover beaches, marinas, sailing schools, wakeboarding, and lakeside terraces.',
        ],
    ];
}

function happy_find_guide_by_slug(string $slug): ?array
{
    $key = strtolower(trim($slug));
    foreach (happy_guide_catalog() as $guide) {
        if ($guide['slug_nl'] === $key || $guide['slug_en'] === $key || $guide['tag'] === $key) {
            return $guide;
        }
    }
    return null;
}

function happy_guide_path_for_tag(string $tagKey, ?string $locale = null): string
{
    $loc = $locale ?? happy_locale();
    $catalog = happy_guide_catalog();
    $guide = $catalog[$tagKey] ?? null;
    if ($guide === null) {
        return $loc === 'en' ? '/guides' : '/gids';
    }
    return $loc === 'en'
        ? '/guide/' . rawurlencode($guide['slug_en'])
        : '/gids/' . rawurlencode($guide['slug_nl']);
}
