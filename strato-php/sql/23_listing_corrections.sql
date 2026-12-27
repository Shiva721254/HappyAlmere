-- HappyAlmere listing corrections, 27 December 2026 (MariaDB 10.6+ / 11.x)
-- Each line changes a value only while the old one is still there, so an edit made by hand in
-- /admin/plekken is never overwritten. Points: PDOK Locatieserver (Kadaster), 27 December 2026.
-- Source for the closure: https://www.almere.nl/afval/recyclingperrons/sluiting-upcyclecentrum-almere-haven
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

-- RataPlan Almere Stad: the address was right ("Markerkant 10", number 30), but its point was not found.
UPDATE discovery_entries SET latitude = 52.385901, longitude = 5.219383
WHERE slug = 'rataplan-kringloop-almere-stad' AND latitude IS NULL AND location_key = 'Markerkant 10 30|1316AD';

UPDATE discovery_entries SET postal_code = '1361 AC'
WHERE slug = 'marina-muiderzand' AND street_address IN ('IJmeerdijk 4', 'Marinaweg 26') AND REPLACE(postal_code, ' ', '') = '1361AA';
UPDATE discovery_entries SET street_address = 'Marinaweg 26'
WHERE slug = 'marina-muiderzand' AND street_address = 'IJmeerdijk 4';
UPDATE discovery_entries SET latitude = 52.341647, longitude = 5.134712, location_key = 'Marinaweg 26|1361AC'
WHERE slug = 'marina-muiderzand' AND street_address = 'Marinaweg 26' AND REPLACE(postal_code, ' ', '') = '1361AC';

UPDATE discovery_entries SET postal_code = '1351 AK'
WHERE slug = 'upcyclecentrum-almere' AND street_address = 'De Steiger 113' AND REPLACE(postal_code, ' ', '') = '1351AD';
UPDATE discovery_entries SET latitude = 52.351821, longitude = 5.227039, location_key = 'De Steiger 113|1351AK'
WHERE slug = 'upcyclecentrum-almere' AND street_address = 'De Steiger 113' AND REPLACE(postal_code, ' ', '') = '1351AK';

UPDATE discovery_entries SET district = 'Almere Haven'
WHERE slug = 'upcyclecentrum-almere' AND district = 'Almere Stad';

-- The Upcyclecentrum and the recycling point on De Steiger are closed.
UPDATE discovery_entries
SET opening_hours_note = 'Gesloten sinds 4 augustus 2025, heropening verwacht in juni 2027. Alternatief: recyclingperrons Almere Buiten en Poort'
WHERE (slug = 'upcyclecentrum-almere' AND opening_hours_note = 'Controleer almere.nl voor actuele openingsstatus en recyclingperron')
   OR (slug = 'recyclingperron-almere-haven' AND opening_hours_note = 'Dagelijks vrij toegankelijk');

UPDATE discovery_entries
SET opening_hours_note_en = 'Closed since 4 August 2025, expected to reopen in June 2027. Alternative: recycling centres in Almere Buiten and Poort'
WHERE (slug = 'upcyclecentrum-almere' AND opening_hours_note_en = 'Check almere.nl for current opening status and recycling drop-off')
   OR (slug = 'recyclingperron-almere-haven' AND opening_hours_note_en = 'Freely open daily');

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('23_listing_corrections') ON DUPLICATE KEY UPDATE version = version;
