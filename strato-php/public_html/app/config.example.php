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
    // Random key (min. 32 chars) for anonymous tip-form tokens. Generate one with:
    //   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    // Without it the tip form is switched off. Never reuse the database password.
    'app_secret' => '',
    // Only set true when a reverse proxy you control terminates TLS and sets X-Forwarded-Proto.
    // STRATO shared hosting with its own SSL certificate does not need it.
    'trust_forwarded_proto' => false,
    // Optional online payment of partner packages via Mollie (iDEAL etc.). Empty = manual invoices.
    // Start with a test_... key from the Mollie dashboard; switch to live_... after a test payment.
    'mollie_api_key' => '',
    // Catalogue prices are excl. VAT; Mollie charges the amount incl. this VAT rate.
    'vat_rate_percent' => 21,
    // Service e-mail: password reset links and moderation decisions. Empty smtp_host = no e-mail, and
    // the "Wachtwoord vergeten?" link stays hidden. Use an existing STRATO mailbox; smtp_user is the
    // full mailbox address and mail_from normally the same address. Check it on /admin/systeem.
    'smtp_host' => '',            // STRATO: 'smtp.strato.de'
    'smtp_port' => 465,           // TLS from the first byte
    'smtp_user' => '',
    'smtp_password' => '',
    'mail_from' => '',
    // Privacy page (AVG art. 13): who is responsible for the personal data. Empty lines are left out.
    'controller_name' => '',
    'controller_address' => '',
    'controller_kvk' => '',

    // Invoices for partner packages. On when the three controller_* lines and company_vat_id are set.
    'company_vat_id' => '',       // btw-identificatienummer, for example 'NL123456789B01'
    'company_iban' => '',         // optional: printed on invoices that are not paid yet
    'company_phone' => '',        // optional: public phone number (/voorwaarden, /ondernemers, /privacy)
    'invoice_vat_note' => '',     // optional sentence, for example when vat_rate_percent is 0
    // Contact in /.well-known/security.txt for people who report a vulnerability.
    'security_contact' => 'mailto:privacy@happyalmere.nl',
    // Sign out after this many idle minutes, and in any case this many hours after sign-in.
    'session_idle_minutes' => 30,
    'session_absolute_hours' => 12,
    // Automatic clean-up (storage limitation): audit log and handled correction tips.
    'audit_retention_months' => 12,
    'tip_retention_months' => 12,
];
