<?php
declare(strict_types=1);

/**
 * Database schema version ledger for the STRATO edition.
 *
 * Every file in strato-php/sql/ ends by recording its own name in `schema_migrations`.
 * This list is what this code version expects; CI checks it matches the sql/ folder.
 * The admin page /admin/systeem compares the two so an operator sees a missing script
 * before relying on a feature that needs it.
 */
function happy_expected_schema_versions(): array
{
    return [
        '01_schema_and_seed_almere',
        '02_expand_60_almere_spots',
        '03_bilingual_en_support',
        '04_local_events_calendar',
        '05_cookieless_insights',
        '06_verified_owner_insights',
        '07_expand_100_almere_spots',
        '08_practical_utility_and_tips',
        '09_local_partner_tiers',
        '10_editorial_guides_and_tags',
        '11_multicity_core',
        '12_mollie_partner_payments',
        '13_add_almere_underground',
        '14_privacy_retention',
        '15_password_reset',
        '16_admin_two_factor',
        '17_listing_edits',
        '18_partner_invoices',
        '19_event_times_and_details',
        '20_map_locations',
        '21_email_confirmation',
        '22_listing_photos',
        '23_listing_corrections',
        '24_order_terms',
        '25_account_retention',
    ];
}

/** Applied versions with their timestamps, or null when the ledger table does not exist yet. */
function repo_applied_schema_versions(PDO $pdo): ?array
{
    try {
        $rows = $pdo->query('SELECT version, applied_at FROM schema_migrations ORDER BY version')->fetchAll();
    } catch (PDOException) {
        return null;
    }
    $out = [];
    foreach ($rows as $row) {
        $out[(string) $row['version']] = (string) $row['applied_at'];
    }
    return $out;
}

/** True when the given script is recorded as applied (cached per request). */
function happy_schema_has(PDO $pdo, string $version): bool
{
    static $applied = false;
    if ($applied === false) {
        $applied = repo_applied_schema_versions($pdo) ?? [];
    }
    return isset($applied[$version]);
}
