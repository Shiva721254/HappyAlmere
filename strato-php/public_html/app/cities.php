<?php
declare(strict_types=1);

/**
 * R5 Multi-City Core Registry.
 * Driven by host/config ('city_slug' => 'almere' by default) so one codebase can serve
 * HappyAlmere today and additional Dutch cities tomorrow without duplicating infrastructure.
 */

function happy_city_catalog(): array
{
    return [
        'almere' => [
            'slug' => 'almere',
            'name' => 'Almere',
            'region' => 'Flevoland',
            'country' => 'NL',
            'brand' => 'HappyAlmere',
            'theme_color' => '#2d5a3d',
            'bg_color' => '#faf8f3',
            'pwa_name_nl' => 'HappyAlmere — Stadsgids Almere',
            'pwa_name_en' => 'HappyAlmere — Almere City Guide',
            'pwa_desc_nl' => 'Onafhankelijke, reclamevrije stadsgids voor lokale plekken, agenda en stadsdelen in Almere.',
            'pwa_desc_en' => 'Independent, ad-free local city guide for spots, weekly markets, events, and neighborhoods in Almere.',
        ],
    ];
}

function happy_city_slug(): string
{
    $cfg = happy_load_config();
    $slug = strtolower(trim((string) ($cfg['city_slug'] ?? 'almere')));
    $catalog = happy_city_catalog();
    return isset($catalog[$slug]) ? $slug : 'almere';
}

function happy_city_profile(): array
{
    $catalog = happy_city_catalog();
    return $catalog[happy_city_slug()];
}
