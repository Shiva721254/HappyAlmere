-- HappyAlmere data update: second bowling venue in Almere (MariaDB 10.6+ / 11.x)
-- Searching "bowling" only found Bowling Almere (Almere Buiten). Almere Underground in the
-- Schippergarage (Almere Stad, city centre) also has bowling lanes. Sources checked 10 Dec 2026:
-- visitflevoland.nl (address, opening hours), dagjeweg.nl and kidsproof.nl (bowling offer).
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime or duplicates.

SET NAMES utf8mb4;

INSERT INTO discovery_entries (slug, category, title, title_en, description, description_en, district, is_published) VALUES
  ('almere-underground', 'activiteiten', 'Almere Underground', 'Almere Underground Entertainment Center',
   'Overdekt uitgaanscentrum in de Schippergarage in het Stadshart met bowlingbanen, lasergame, VR, bijlwerpen, karaoke, glowgolf, darts en horeca voor groepen, families en kinderfeestjes. Bron: visitflevoland.nl.',
   'Indoor entertainment center in the Schippergarage in the city centre with bowling lanes, laser tag, VR, axe throwing, karaoke, glow golf, darts, and food and drinks for groups, families, and kids'' parties. Source: visitflevoland.nl.',
   'Almere Stad', 1)
ON DUPLICATE KEY UPDATE
  category = VALUES(category),
  title = VALUES(title),
  title_en = VALUES(title_en),
  description = VALUES(description),
  description_en = VALUES(description_en),
  district = VALUES(district),
  is_published = VALUES(is_published);

UPDATE discovery_entries SET
  street_address = 'Schippergarage 7', postal_code = '1315 SC',
  opening_hours_note = 'Ma, di, do 15-23 uur; wo en zo 12-23 uur; vr 14-01 uur; za 12-01 uur. Controleer actuele tijden bij de locatie.',
  opening_hours_note_en = 'Mon, Tue, Thu 3-11 pm; Wed and Sun noon-11 pm; Fri 2 pm-1 am; Sat noon-1 am. Check current hours with the venue.',
  is_free_entry = 0, is_family_friendly = 1
WHERE slug = 'almere-underground' AND city_slug = 'almere';

INSERT IGNORE INTO entry_tags (entry_slug, tag_slug) VALUES
  ('almere-underground', 'kids'),
  ('almere-underground', 'rainy-day');

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('13_add_almere_underground') ON DUPLICATE KEY UPDATE version = version;
