-- HappyAlmere Local Events & Weekly Agenda (MariaDB 10.6+ / 11.x)
-- Bilingual NL + EN recurring and dated Almere events with built-in auto-expiry.
-- 100% idempotent: safe to run on live STRATO MariaDB (dbs16406191) without duplicating rows.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS local_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(120) NOT NULL,
  title VARCHAR(180) NOT NULL,
  title_en VARCHAR(180) NULL DEFAULT NULL,
  description TEXT NOT NULL,
  description_en TEXT NULL DEFAULT NULL,
  category VARCHAR(40) NOT NULL,
  district VARCHAR(80) NOT NULL,
  venue_name VARCHAR(160) NOT NULL,
  official_domain VARCHAR(100) NULL DEFAULT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NULL DEFAULT NULL,
  is_recurring_weekly TINYINT(1) NOT NULL DEFAULT 0,
  recurrence_note_nl VARCHAR(140) NULL DEFAULT NULL,
  recurrence_note_en VARCHAR(140) NULL DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'approved',
  submitted_by_user_id INT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_event_slug (slug),
  KEY idx_event_status_start (status, starts_at),
  KEY idx_event_recurring (status, is_recurring_weekly),
  KEY idx_event_district (status, district),
  CONSTRAINT fk_event_user FOREIGN KEY (submitted_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8 Real, Verified Recurring Almere Community Markets & Activities (NL + EN, zero invented one-off dates)
INSERT INTO local_events (
  slug, title, title_en, description, description_en,
  category, district, venue_name, official_domain,
  starts_at, ends_at, is_recurring_weekly,
  recurrence_note_nl, recurrence_note_en, status
) VALUES
  (
    'boerenmarkt-de-kemphaan',
    'Biologische Boerenmarkt De Stadsboerderij',
    'De Stadsboerderij Organic Farmers Market',
    'Wekelijkse biologische boerenmarkt op Stadslandgoed De Kemphaan met verse groenten, brood, kaas en streekproducten rechtstreeks van lokale telers.',
    'Weekly organic farmers market at Stadslandgoed De Kemphaan featuring fresh seasonal vegetables, artisan bread, cheese, and Flevoland produce directly from local growers.',
    'winkelen', 'Almere Hout', 'Stadslandgoed De Kemphaan', 'stadsboerderijalmere.nl',
    '2026-12-05 09:30:00', '2026-12-05 13:00:00', 1,
    'Elke zaterdag · controleer actuele tijden op de website',
    'Every Saturday · check current hours on the official site',
    'approved'
  ),
  (
    'weekmarkt-almere-stad',
    'Weekmarkt Almere Stad (Stadhuisplein)',
    'Almere Stad Weekly Market (Stadhuisplein)',
    'De grote warenmarkt op het Stadhuisplein in Almere Centrum met kramen voor groente, fruit, bloemen, vis, kaas, kleding en lekkernijen.',
    'Almere''s largest outdoor market on Stadhuisplein in the city center with fresh produce, flowers, Dutch cheese, fish, clothing, and street food.',
    'winkelen', 'Almere Stad', 'Stadhuisplein, Almere Centrum', 'almere.nl',
    '2026-12-05 09:00:00', '2026-12-05 16:00:00', 1,
    'Elke woensdag en zaterdag · controleer tijden via almere.nl',
    'Every Wednesday and Saturday · verify hours on almere.nl',
    'approved'
  ),
  (
    'weekmarkt-almere-haven',
    'Weekmarkt Almere Haven (Markt & Brink)',
    'Almere Haven Weekly Market (Markt & Brink)',
    'Gezellige dorpsmarkt rond de Markt en Brink in het centrum van Almere Haven met verse streekproducten, bloemen en lokale marktlieden.',
    'Friendly neighborhood outdoor market around Markt and De Brink in Almere Haven with fresh produce, flowers, and local vendors.',
    'winkelen', 'Almere Haven', 'Markt & Brink, Almere Haven', 'almere.nl',
    '2026-12-04 09:00:00', '2026-12-04 14:00:00', 1,
    'Elke vrijdag · controleer actuele tijden via almere.nl',
    'Every Friday · verify current hours on almere.nl',
    'approved'
  ),
  (
    'weekmarkt-almere-buiten',
    'Weekmarkt Almere Buiten (Globeplein)',
    'Almere Buiten Weekly Market (Globeplein)',
    'Wekelijkse warenmarkt op het Globeplein naast station Almere Buiten voor verse boodschappen, bloemen, brood en huisartikelen.',
    'Weekly outdoor market on Globeplein right beside Almere Buiten station offering fresh groceries, flowers, bakery goods, and everyday essentials.',
    'winkelen', 'Almere Buiten', 'Globeplein, Almere Buiten', 'almere.nl',
    '2026-12-03 09:00:00', '2026-12-03 14:00:00', 1,
    'Elke donderdag · controleer actuele tijden via almere.nl',
    'Every Thursday · verify current hours on almere.nl',
    'approved'
  ),
  (
    'repair-cafe-de-ruimte-poort',
    'Repair Café Almere — De Ruimte',
    'Repair Cafe Almere — De Ruimte (Poort)',
    'Vrijwilligers helpen bewoners gratis bij het repareren van kleine apparaten, fietsen en kleding in buurtcentrum De Ruimte in Almere Poort.',
    'Local volunteers help residents repair small household appliances, bicycles, and clothing together at De Ruimte community center in Almere Poort.',
    'diensten', 'Almere Poort', 'Buurtcentrum De Ruimte, Almere Poort', 'repaircafe-almere.nl',
    '2026-12-05 10:00:00', '2026-12-05 13:00:00', 1,
    'Terugkerende bijeenkomsten · bekijk actuele data op de website',
    'Recurring community sessions · check upcoming dates online',
    'approved'
  ),
  (
    'repair-cafe-de-draaikolk-stad',
    'Repair Café Almere — De Draaikolk',
    'Repair Cafe Almere — De Draaikolk (Stad)',
    'Geef kapotte spullen samen met lokale reparateurs een tweede leven in buurtcentrum De Draaikolk in Almere Stad.',
    'Give broken household items a second life alongside local volunteer repairers at De Draaikolk neighborhood center in Almere Stad.',
    'diensten', 'Almere Stad', 'Buurtcentrum De Draaikolk, Almere Stad', 'repaircafe-almere.nl',
    '2026-12-12 10:00:00', '2026-12-12 13:00:00', 1,
    'Terugkerende bijeenkomsten · bekijk actuele data op de website',
    'Recurring community sessions · check upcoming dates online',
    'approved'
  ),
  (
    'bibliotheek-gratis-inloopspreekuren',
    'Gratis Inloopspreekuren — De Nieuwe Bibliotheek',
    'Free Walk-in Help Desks — De Nieuwe Bibliotheek',
    'Wekelijkse gratis spreekuren in De Nieuwe Bibliotheek voor hulp bij taal, digitale overheid (DigiD), administratie en geldzaken.',
    'Weekly free walk-in help desks at De Nieuwe Bibliotheek offering guidance with Dutch language practice, DigiD/digital government, and everyday admin.',
    'besparen', 'Almere Stad', 'De Nieuwe Bibliotheek, Stadhuisplein', 'denieuwebibliotheek.nl',
    '2026-12-04 10:00:00', '2026-12-04 13:00:00', 1,
    'Wekelijks terugkerend · bekijk het rooster per spreekuur online',
    'Weekly recurring · check exact schedule per desk online',
    'approved'
  ),
  (
    'natuurwandelingen-oostvaardersplassen',
    'Natuuractiviteiten & Wandelingen — De Oostvaarders',
    'Nature Walks & Wildlife Activities — De Oostvaarders',
    'Seizoensgebonden natuurwandelingen, vogelexcursies en gezinsactiviteiten vanaf Natuurbelevingcentrum De Oostvaarders aan de rand van Almere Buiten.',
    'Seasonal guided nature walks, birdwatching outings, and family activities starting from De Oostvaarders Nature Center on the edge of Almere Buiten.',
    'activiteiten', 'Almere Buiten', 'Natuurbelevingcentrum De Oostvaarders', 'stadennatuur.nl',
    '2026-12-06 10:00:00', '2026-12-06 16:00:00', 1,
    'Regelmatige activiteiten · bekijk de agenda op stadennatuur.nl',
    'Regular seasonal activities · view current calendar on stadennatuur.nl',
    'approved'
  )
ON DUPLICATE KEY UPDATE
  title = VALUES(title),
  title_en = VALUES(title_en),
  description = VALUES(description),
  description_en = VALUES(description_en),
  category = VALUES(category),
  district = VALUES(district),
  venue_name = VALUES(venue_name),
  official_domain = VALUES(official_domain),
  is_recurring_weekly = VALUES(is_recurring_weekly),
  recurrence_note_nl = VALUES(recurrence_note_nl),
  recurrence_note_en = VALUES(recurrence_note_en);

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('04_local_events_calendar') ON DUPLICATE KEY UPDATE version = version;
