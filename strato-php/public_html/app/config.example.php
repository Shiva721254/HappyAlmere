<?php
declare(strict_types=1);

/**
 * HappyAlmere STRATO Shared Hosting configuration template (Unified NL + EN Multi-Domain).
 *
 * 1. Copy this file to: public_html/app/config.local.php (NEVER commit config.local.php to Git).
 * 2. Fill in the MySQL/MariaDB database credentials from STRATO Klantenlogin -> Databases.
 * 3. Point both happyalmere.nl and happyalmere.com to this single webroot folder (or deploy separately
 *    with 'locale' => 'en') — host-aware routing automatically serves NL on .nl and EN on .com!
 */
return [
    'city_slug' => 'almere',
    'locale' => 'nl',
    'site_url' => 'https://happyalmere.nl',
    'alternate_urls' => [
        'nl' => 'https://happyalmere.nl',
        'en' => 'https://happyalmere.com',
    ],
    'hosts' => [
        'happyalmere.nl' => ['locale' => 'nl', 'site_url' => 'https://happyalmere.nl'],
        'happyalmere.com' => ['locale' => 'en', 'site_url' => 'https://happyalmere.com'],
    ],
    'db_host' => 'rdbms.strato.de',
    'db_port' => 3306,
    'db_name' => '',
    'db_user' => '',
    'db_secret' => '',
    'portal_enabled' => true,
    'allow_indexing' => false,
    'mollie_api_key' => '', // Optional: set live_... to enable automated /webhooks/mollie iDEAL activation
];
