<?php
declare(strict_types=1);

/**
 * HappyAlmere STRATO Shared Hosting configuration template.
 *
 * 1. Copy this file to: public_html/app/config.local.php (NEVER commit config.local.php to Git).
 * 2. Fill in the MySQL/MariaDB database credentials from STRATO Klantenlogin -> Databases.
 * 3. Flip 'allow_indexing' to true when you are ready for Google Search on https://happyalmere.nl.
 */
return [
    'site_url' => 'https://happyalmere.nl',
    'db_host' => 'rdbms.strato.de',
    'db_port' => 3306,
    'db_name' => '',
    'db_user' => '',
    'db_secret' => '',
    'portal_enabled' => true,
    'allow_indexing' => false,
];
