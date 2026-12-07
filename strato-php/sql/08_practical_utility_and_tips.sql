-- HappyAlmere On-the-Go Utility Pack (MariaDB 10.6+ / 11.x)
-- Adds practical location fields (street_address, postal_code, opening_hours_note, opening_hours_note_en,
-- is_free_entry, is_family_friendly, is_wheelchair_accessible), privacy-first quick community correction tips
-- (ZERO email/name/IP PII), and seeds verified street addresses & practical badges for Almere venues.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE discovery_entries
  ADD COLUMN IF NOT EXISTS street_address VARCHAR(160) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS postal_code VARCHAR(16) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS opening_hours_note VARCHAR(220) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS opening_hours_note_en VARCHAR(220) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS is_free_entry TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS is_family_friendly TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS is_wheelchair_accessible TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS listing_correction_tips (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  entry_slug VARCHAR(120) NOT NULL,
  tip_type VARCHAR(30) NOT NULL DEFAULT 'update',
  message VARCHAR(600) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  moderator_note VARCHAR(400) NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_tips_status (status, created_at),
  KEY idx_tips_slug (entry_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verified Almere landmark addresses, postal codes, hours notes & practical badges
UPDATE discovery_entries SET
  street_address = 'Esplanade 10', postal_code = '1315 TA',
  opening_hours_note = 'Zie kunstlinie.nl voor actuele voorstellingen en expositietijden',
  opening_hours_note_en = 'Check kunstlinie.nl for current showtimes and exhibition hours',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'kunstlinie-almere';

UPDATE discovery_entries SET
  street_address = 'Rentmeesterstraat 2', postal_code = '1315 JS',
  opening_hours_note = 'Geopend tijdens concerten, clubavonden en evenementen',
  opening_hours_note_en = 'Open during live concerts, club nights, and scheduled events',
  is_free_entry = 0, is_family_friendly = 0, is_wheelchair_accessible = 1
WHERE slug = 'poppodium-de-meester';

UPDATE discovery_entries SET
  street_address = 'Forum 16', postal_code = '1315 TH',
  opening_hours_note = 'Dagelijks geopend voor middag- en avondvoorstellingen',
  opening_hours_note_en = 'Open daily for afternoon and evening film screenings',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'kinepolis-almere';

UPDATE discovery_entries SET
  street_address = 'Hospitaalweg 1', postal_code = '1315 RA',
  opening_hours_note = 'Spoedeisende hulp 24/7; poliklinieken op afspraak',
  opening_hours_note_en = 'Emergency care 24/7; outpatient clinics by appointment',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'flevoziekenhuis-almere';

UPDATE discovery_entries SET
  street_address = 'Stadhuisplein 101', postal_code = '1315 XC',
  opening_hours_note = 'Ma t/m za geopend; gratis inloopspreekuren op vaste dagen',
  opening_hours_note_en = 'Open Mon–Sat; free walk-in help desks on scheduled days',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'de-nieuwe-bibliotheek-spreekuren';

UPDATE discovery_entries SET
  street_address = 'Stadhuisplein 1', postal_code = '1315 HR',
  opening_hours_note = 'Bezoek meestal op afspraak via almere.nl',
  opening_hours_note_en = 'Most municipal services by appointment via almere.nl',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'gemeenteloket-almere';

UPDATE discovery_entries SET
  street_address = 'Competitieweg 20', postal_code = '1318 EA',
  opening_hours_note = 'Geopend rond thuiswedstrijden en clubactiviteiten',
  opening_hours_note_en = 'Open on matchdays and scheduled club events',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'yanmar-stadion-almere-city';

UPDATE discovery_entries SET
  street_address = 'Kemphaanlaan 4', postal_code = '1358 AG',
  opening_hours_note = 'Landgoed dagelijks vrij toegankelijk van zonsopgang tot zonsondergang',
  opening_hours_note_en = 'Estate grounds freely open daily from sunrise to sunset',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'stadslandgoed-de-kemphaan';

UPDATE discovery_entries SET
  street_address = 'Kemphaanpad 2', postal_code = '1358 AC',
  opening_hours_note = 'Dagelijks geopend; controleer almerejungle.nl voor seizoentijden',
  opening_hours_note_en = 'Open daily; check almerejungle.nl for seasonal hours',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'almere-jungle';

UPDATE discovery_entries SET
  street_address = 'Kemphaanlaan 4', postal_code = '1358 AG',
  opening_hours_note = 'Seizoensgebonden geopend (voorjaar t/m najaar); reserveren aanbevolen',
  opening_hours_note_en = 'Seasonal opening (spring through autumn); booking recommended',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 0
WHERE slug = 'klimbos-fun-forest-almere';

UPDATE discovery_entries SET
  street_address = 'Markt 43', postal_code = '1354 AP',
  opening_hours_note = 'Expo & theater volgens programma op corrosia.nl',
  opening_hours_note_en = 'Exhibitions and screenings per schedule on corrosia.nl',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'corrosia-theater-expo-film';

UPDATE discovery_entries SET
  street_address = 'Oostvaardersbosplaats 1', postal_code = '1336 RZ',
  opening_hours_note = 'Natuurgebied dagelijks toegankelijk; bezoekerscentrum di–zo',
  opening_hours_note_en = 'Nature trails open daily; visitor center Tue–Sun',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'natuurbelevingcentrum-de-oostvaarders';

UPDATE discovery_entries SET
  street_address = 'Pierre de Coubertinplein 4', postal_code = '1362 LB',
  opening_hours_note = 'Geopend volgens trainings- en wedstrijdrooster',
  opening_hours_note_en = 'Open per training and match schedule',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'topsportcentrum-almere';

UPDATE discovery_entries SET
  street_address = 'Pierre de Coubertinplein 6', postal_code = '1362 LB',
  opening_hours_note = 'Dagelijks diverse zwemtijden; check optisport/almere.nl',
  opening_hours_note_en = 'Daily lap and family swim sessions; check schedule online',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'zwembad-almere-poort';

UPDATE discovery_entries SET
  street_address = 'Johann Sebastiaan Bachweg 3', postal_code = '1323 BA',
  opening_hours_note = 'Dagelijks banenzwemmen en recreatief zwemmen',
  opening_hours_note_en = 'Daily lap swimming and family sessions',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'zwembad-almere-stad';

UPDATE discovery_entries SET
  street_address = 'Globeplein 1', postal_code = '1334 BT',
  opening_hours_note = 'Dagelijks zwemtijden en vrijdags discozwemmen',
  opening_hours_note_en = 'Daily swimming sessions and Friday family swim',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'vrijetijdscentrum-de-vrijbuiter';

UPDATE discovery_entries SET
  street_address = 'IJmeerdijk 4', postal_code = '1361 AA',
  opening_hours_note = 'Jachthaven en terrein dagelijks toegankelijk',
  opening_hours_note_en = 'Marina grounds freely accessible daily',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'marina-muiderzand';

UPDATE discovery_entries SET
  street_address = 'Breskensweg 5', postal_code = '1324 KE',
  opening_hours_note = 'Schooltijden ma–vr; rondleidingen op afspraak',
  opening_hours_note_en = 'School hours Mon–Fri; campus visits by appointment',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'international-school-almere';

UPDATE discovery_entries SET
  street_address = 'Scoutingpad 3', postal_code = '1351 GN',
  opening_hours_note = 'Dagelijks geopend; vooraf reserveren aanbevolen',
  opening_hours_note_en = 'Open daily; advance booking recommended',
  is_free_entry = 0, is_family_friendly = 0, is_wheelchair_accessible = 0
WHERE slug = 'thermen-la-mer-almere';

UPDATE discovery_entries SET
  street_address = 'Muiderweg 10', postal_code = '1351 GJ',
  opening_hours_note = 'Controleer eksternest.nl voor actuele openingsdagen in het bos',
  opening_hours_note_en = 'Check eksternest.nl for seasonal forest tea house hours',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'theehuis-het-eksternest';

UPDATE discovery_entries SET
  street_address = 'Trekweg 31', postal_code = '1338 GA',
  opening_hours_note = 'Dagelijks geopend; baan reserveren aanbevolen in het weekend',
  opening_hours_note_en = 'Open daily; lane booking recommended on weekends',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'bowling-almere';

UPDATE discovery_entries SET
  street_address = 'Trekweg 41', postal_code = '1338 GA',
  opening_hours_note = 'Dagelijks geopend voor binnenspelen',
  opening_hours_note_en = 'Open daily for indoor play',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'funzone-almere-buiten';

UPDATE discovery_entries SET
  street_address = 'Koetsierbaan 2', postal_code = '1315 SE',
  opening_hours_note = 'Geopend voor borrel en diner; zie bierfabriek.com',
  opening_hours_note_en = 'Open for drinks and dinner; check bierfabriek.com',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'bierfabriek-almere';

UPDATE discovery_entries SET
  street_address = 'Marktmeesterstraat 141-143', postal_code = '1315 GD',
  opening_hours_note = 'Overdag geopend voor koffie, gebak en lunch',
  opening_hours_note_en = 'Open daytime for coffee, homemade cakes, and lunch',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'lunchroom-tante-truus';

UPDATE discovery_entries SET
  street_address = 'Veerkade 10', postal_code = '1357 PK',
  opening_hours_note = 'Geopend voor lunch en diner aan de Havenkom',
  opening_hours_note_en = 'Open for waterfront lunch and dinner at the Havenkom',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'restaurant-bakboord';

UPDATE discovery_entries SET
  street_address = 'Zeeduinweg 201', postal_code = '1361 BG',
  opening_hours_note = 'Geopend voor lunch, borrel en diner nabij het strand',
  opening_hours_note_en = 'Open for lunch, drinks, and dinner near the beach',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'restaurant-dunes';

UPDATE discovery_entries SET
  street_address = 'Strandvonder 6', postal_code = '1361 AL',
  opening_hours_note = 'Geopend voor koffie, lunch en diner aan de jachthaven van DUIN',
  opening_hours_note_en = 'Open for coffee, lunch, and dinner on the DUIN marina',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'poortdok-duin';

UPDATE discovery_entries SET
  street_address = 'Watersnipweg 19-21', postal_code = '1341 AA',
  opening_hours_note = 'Golfbaan en terras dagelijks geopend',
  opening_hours_note_en = 'Golf course and public brasserie terrace open daily',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug IN ('golfclub-almeerderhout', 'grand-cafe-t-hout');

UPDATE discovery_entries SET
  street_address = 'Goethelaan 163', postal_code = '1349 EG',
  opening_hours_note = 'Biologische winkel en erf op reguliere winkeluren geopend',
  opening_hours_note_en = 'Organic shop and urban farm open during daytime retail hours',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug IN ('odin-oosterwold', 'de-vliervelden-oosterwold');

UPDATE discovery_entries SET
  street_address = 'Ibisweg 14', postal_code = '3897 MA',
  opening_hours_note = 'Boerderijwinkel en pluktuin (check bboosterwold.nl voor openingstijden)',
  opening_hours_note_en = 'Farm shop and pick-your-own garden (check bboosterwold.nl for hours)',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'burgerboerderij-oosterwold';

UPDATE discovery_entries SET
  street_address = 'Markerkant 10 30', postal_code = '1316 AD',
  opening_hours_note = 'Ma t/m zo geopend (ruime kringloopwinkel)',
  opening_hours_note_en = 'Open Mon–Sun (spacious thrift department store)',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'rataplan-kringloop-almere-stad';

UPDATE discovery_entries SET
  street_address = 'De Steiger 51', postal_code = '1351 AD',
  opening_hours_note = 'Ma t/m za geopend voor kringloop en inbreng',
  opening_hours_note_en = 'Open Mon–Sat for thrift shopping and donations',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'rataplan-kringloop-almere-haven';

UPDATE discovery_entries SET
  street_address = 'Zwenkgrasstraat 4', postal_code = '1313 LA',
  opening_hours_note = 'Ma t/m za geopend; zie dekringloper.nl',
  opening_hours_note_en = 'Open Mon–Sat; check dekringloper.nl for exact hours',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'de-kringloper-almere';

UPDATE discovery_entries SET
  street_address = 'De Steiger 113', postal_code = '1351 AD',
  opening_hours_note = 'Controleer almere.nl voor actuele openingsstatus en recyclingperron',
  opening_hours_note_en = 'Check almere.nl for current opening status and recycling drop-off',
  is_free_entry = 1, is_family_friendly = 0, is_wheelchair_accessible = 1
WHERE slug = 'upcyclecentrum-almere';

UPDATE discovery_entries SET
  street_address = 'Schutterstraat 33', postal_code = '1315 VH',
  opening_hours_note = 'Dagelijks geopend tijdens winkeluren in Almere Centrum',
  opening_hours_note_en = 'Open daily during Almere Centrum shopping hours',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'boekhandel-stumpel-almere';

UPDATE discovery_entries SET
  street_address = 'Bergsmapad 1', postal_code = '1324 ZK',
  opening_hours_note = 'Seizoensgebonden geopend (voorjaar t/m najaar)',
  opening_hours_note_en = 'Seasonal opening (spring through autumn)',
  is_free_entry = 0, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'cablepark-view-almere';

UPDATE discovery_entries SET
  street_address = 'Hospitaaldreef 5', postal_code = '1315 RC',
  opening_hours_note = 'Ma–vr geopend; open dagen en lezingen op windesheim.nl',
  opening_hours_note_en = 'Open Mon–Fri; open days and lectures listed on windesheim.nl',
  is_free_entry = 1, is_family_friendly = 0, is_wheelchair_accessible = 1
WHERE slug = 'windesheim-almere';

UPDATE discovery_entries SET
  street_address = 'Arboretum West 98', postal_code = '1325 WB',
  opening_hours_note = 'Ma–vr geopend; omgeving Hortus dagelijks vrij toegankelijk',
  opening_hours_note_en = 'Campus open Mon–Fri; surrounding Hortus park open daily',
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1
WHERE slug = 'aeres-hogeschool-almere';

-- Practical badges for free public parks, beaches, libraries, markets, and community spots
UPDATE discovery_entries SET
  is_free_entry = 1, is_family_friendly = 1, is_wheelchair_accessible = 1,
  opening_hours_note = COALESCE(opening_hours_note, 'Dagelijks vrij toegankelijk'),
  opening_hours_note_en = COALESCE(opening_hours_note_en, 'Freely open daily')
WHERE slug IN (
  'almeerderstrand', 'pampushout-almere', 'beatrixpark-almere', 'lumierepark-almere',
  'cascadepark-almere-poort', 'kotterbos-almere', 'beginbos-almere-haven',
  'havenkom-almere-haven', 'almeerderhout-bosgebied', 'de-groene-kathedraal',
  'hortus-almere', 'vroege-vogelbos-schaapskooi', 'kustzone-surfstrand-haven',
  'wilgenbos-almere-buiten', 'catamaranstrand-almere-poort', 'oosterwoldpad-wandelroute',
  'regenboogbuurt-architectuur', 'stripheldenbuurt-almere-buiten',
  'kinderboerderij-de-beestenbende', 'kinderboerderij-den-uylpark',
  'weekmarkt-almere-haven', 'boerenmarkt-de-stadsboerderij',
  'almere-centrum-stadshart', 'almere-buiten-centrum', 'winkelcentrum-almere-haven',
  'promenade-speciaalzaken-haven', 'duinhal-almere-poort', 'europakwartier-winkels',
  'doemere-woonboulevard', 'de-nieuwe-bibliotheek-poort', 'de-nieuwe-bibliotheek-buiten',
  'de-nieuwe-bibliotheek-haven', 'repair-cafe-de-ruimte', 'repair-cafe-de-draaikolk',
  'recyclingperron-almere-haven', 'recyclingperron-almere-buiten'
);

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('08_practical_utility_and_tips') ON DUPLICATE KEY UPDATE version = version;
