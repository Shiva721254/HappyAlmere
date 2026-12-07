-- HappyAlmere STRATO Shared Hosting Edition — MySQL 8 / MariaDB 10.6+ Schema & 34 Almere Spots
-- Import this single file once in STRATO Klantenlogin -> Databases -> phpMyAdmin -> Import.
-- 100% idempotent: safe to re-import without duplicating listings.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS discovery_entries (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(120) NOT NULL,
  category VARCHAR(40) NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT NOT NULL,
  district VARCHAR(80) NOT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_discovery_slug (slug),
  KEY idx_discovery_cat_pub (is_published, category),
  KEY idx_discovery_dist_pub (is_published, district),
  FULLTEXT KEY ft_discovery_search (title, description, district, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  pass_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'user',
  failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_favorites (
  user_id INT UNSIGNED NOT NULL,
  entry_slug VARCHAR(120) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, entry_slug),
  KEY idx_fav_slug (entry_slug),
  CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_submissions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(140) NOT NULL,
  category VARCHAR(40) NOT NULL,
  district VARCHAR(80) NOT NULL,
  description TEXT NOT NULL,
  official_domain VARCHAR(100) NULL DEFAULT NULL,
  contact_note VARCHAR(300) NULL DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  moderator_note VARCHAR(400) NULL DEFAULT NULL,
  published_slug VARCHAR(120) NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_sub_user (user_id, created_at),
  KEY idx_sub_status (status, created_at),
  CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS business_claims (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  entry_slug VARCHAR(120) NOT NULL,
  claimant_role VARCHAR(80) NOT NULL,
  proposed_changes TEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  moderator_note VARCHAR(400) NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_claim_user (user_id, created_at),
  KEY idx_claim_status (status, created_at),
  CONSTRAINT fk_claim_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_audit_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_user_id INT UNSIGNED NULL DEFAULT NULL,
  action VARCHAR(60) NOT NULL,
  summary VARCHAR(300) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_rate_limits (
  bucket_key VARCHAR(96) NOT NULL,
  window_start INT UNSIGNED NOT NULL,
  hit_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (bucket_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 34 Curated Public Almere Spots (original neutral factual Dutch copy, zero PII)
INSERT INTO discovery_entries (slug, category, title, description, district, is_published) VALUES
  -- 1. activiteiten
  ('kunstlinie-almere', 'activiteiten', 'Kunstlinie',
   'Theater, muziek, architectuur en wisselende exposities direct aan het Weerwater in Almere Centrum. Goed bereikbaar te voet vanaf station Almere Centrum. Bron: kunstlinie.nl.',
   'Almere Stad', 1),
  ('stadslandgoed-de-kemphaan', 'activiteiten', 'Stadslandgoed De Kemphaan',
   'Groen landgoed midden in het Almeerderhout met boswandelingen, speelplekken, natuuractiviteiten en gezinsuitjes. Ideaal voor een ontspannen middag buiten. Bron: kemphaan.nl.',
   'Almere Hout', 1),
  ('corrosia-theater-expo-film', 'activiteiten', 'Corrosia Theater, Expo & Film',
   'Cultureel hart van Almere Haven met intieme theatervoorstellingen, filmhuisprogramma en eigentijdse tentoonstellingen op de Markt. Bron: corrosia.nl.',
   'Almere Haven', 1),
  ('almere-jungle', 'activiteiten', 'Almere Jungle',
   'Overdekte botanische tuin en dierenpark op Stadslandgoed De Kemphaan met tropische planten en opvangdieren. Populair gezinsuitje voor jong en oud. Bron: almerejungle.nl.',
   'Almere Hout', 1),
  ('natuurbelevingcentrum-de-oostvaarders', 'activiteiten', 'Natuurbelevingcentrum De Oostvaarders',
   'Startpunt aan de rand van de Oostvaardersplassen met panoramisch uitzicht over het natuurgebied, verrekijkers en gemarkeerde wandelroutes. Bron: stadennatuur.nl.',
   'Almere Buiten', 1),
  ('vrijetijdscentrum-de-vrijbuiter', 'activiteiten', 'Vrijetijdscentrum De Vrijbuiter',
   'Overdekt zwembad in Almere Buiten voor recreatief zwemmen met het gezin, banenzwemmen en zwemlessen. Bron: almere.nl.',
   'Almere Buiten', 1),

  -- 2. eten
  ('restaurant-bakboord', 'eten', 'Restaurant Bakboord',
   'Restaurant en brasserie aan de Havenkom in Almere Haven met uitzicht over de jachthaven en het Gooimeer. Bron: restaurantbakboord.nl.',
   'Almere Haven', 1),
  ('brasserie-julia', 'eten', 'Brasserie Julia',
   'Gezellige brasserie aan de Sluiskade bij het water in Almere Haven voor koffie, lunch of een uitgebreid diner. Bron: brasseriejulia.nl.',
   'Almere Haven', 1),
  ('de-harmonie-almere', 'eten', 'De Harmonie Almere',
   'Horecaplek aan de levendige Havenkom voor lunch, diner en borrel, op loopafstand van de boulevard en het strandje. Bron: deharmoniealmere.nl.',
   'Almere Haven', 1),
  ('restaurant-dunes', 'eten', 'Restaurant Dunes',
   'Restaurant in het duinlandschap van Almere Poort nabij het Almeerderstrand, goed te combineren met een strandwandeling. Bron: restaurantdunes.nl.',
   'Almere Poort', 1),
  ('poortdok-duin', 'eten', 'Poortdok',
   'Horecalocatie direct aan de jachthaven en het water in DUIN (Almere Poort) voor een kop koffie, lunch of borrel. Bron: poortdok.nl.',
   'Almere Poort', 1),
  ('grand-cafe-de-waterburght', 'eten', 'Grand Café De Waterburght',
   'Eet- en drinkgelegenheid op Stadslandgoed De Kemphaan, ideaal als tussenstop tijdens een boswandeling of gezinsbezoek. Bron: kemphaan.nl.',
   'Almere Hout', 1),

  -- 3. besparen
  ('rataplan-kringloop-almere-stad', 'besparen', 'RataPlan Kringloopwinkel Almere Stad',
   'Ruime kringloopwinkel voor tweedehands meubels, kleding, boeken en huishoudelijke spullen. Een duurzame manier om betaalbaar te winkelen in Almere Stad. Bron: rataplan.nl.',
   'Almere Stad', 1),
  ('rataplan-kringloop-almere-haven', 'besparen', 'RataPlan Kringloopwinkel Almere Haven',
   'Kringloopwinkel in Almere Haven gericht op hergebruik en scherp geprijsde tweedehands artikelen voor huis en garderobe. Bron: rataplan.nl.',
   'Almere Haven', 1),
  ('upcyclecentrum-almere', 'besparen', 'Upcyclecentrum Almere',
   'Gemeentelijk circulair centrum waar materialen een tweede leven krijgen en inwoners terechtkunnen voor duurzaam hergebruik en werkplaatsen. Bron: almere.nl.',
   'Almere Stad', 1),
  ('de-nieuwe-bibliotheek-spreekuren', 'besparen', 'De Nieuwe Bibliotheek — Gratis Spreekuren',
   'Openbare bibliotheek in het Stadshart met gratis inloopspreekuren (o.a. digitale overheid, taal en geldzaken), studieplekken en ruilacties. Bron: denieuwebibliotheek.nl.',
   'Almere Stad', 1),
  ('voedselbank-almere-vla', 'besparen', 'Voedselbank Almere & Stichting VLA',
   'Lokale ondersteuning met voedselhulp en het voorzieningenloket (o.a. kledingloket) voor Almeerse huishoudens met een krap budget. Bron: voedselbankalmere.nl.',
   'Almere Stad', 1),
  ('stichting-leergeld-almere', 'besparen', 'Stichting Leergeld Almere',
   'Helpt gezinnen in heel Almere met een laag inkomen zodat kinderen toch kunnen meedoen aan sport, cultuur, muziek en schoolactiviteiten. Bron: leergeld.nl.',
   'Almere (stadsbreed)', 1),

  -- 4. diensten
  ('de-schoor-welzijn', 'diensten', 'De Schoor — Welzijn & Buurtcentra',
   'Welzijnsorganisatie voor buurtcentra, jongerenwerk, wijkactiviteiten en laagdrempelige ondersteuning in alle stadsdelen van Almere. Bron: deschoor.nl.',
   'Almere (stadsbreed)', 1),
  ('repair-cafe-de-ruimte', 'diensten', 'Repair Café Almere — De Ruimte',
   'Buurtinitiatief in Almere Poort waar vrijwilligers samen met bewoners kleine huishoudelijke apparaten, kleding en fietsen repareren. Bron: repaircafe-almere.nl.',
   'Almere Poort', 1),
  ('repair-cafe-de-draaikolk', 'diensten', 'Repair Café Almere — De Draaikolk',
   'Lokaal reparatie-initiatief in buurtcentrum De Draaikolk (Almere Stad) om kapotte spullen samen een tweede leven te geven. Bron: repaircafe-almere.nl.',
   'Almere Stad', 1),
  ('vmca-almere', 'diensten', 'VMCA — Vrijwilligers- & Mantelzorg Centrale',
   'Centraal steunpunt in Almere voor wie vrijwilligerswerk zoekt, een buurtinitiatief wil starten of ondersteuning nodig heeft als mantelzorger. Bron: vmca.nl.',
   'Almere Stad', 1),
  ('gemeenteloket-almere', 'diensten', 'Gemeenteloket Almere (Stadhuisplein)',
   'Publieksbalie van Gemeente Almere op het Stadhuisplein voor paspoorten, burgerzaken, meldingen openbare ruimte en lokale regelingen. Bron: almere.nl.',
   'Almere Stad', 1),
  ('cultuurhuis-de-glasbak', 'diensten', 'Theater & Cultuurcentrum De Glasbak',
   'Buurtcentrum en theater in Muziekwijk (direct bij station Muziekwijk) voor cursussen, muzieklessen, voorstellingen en wijkbijeenkomsten. Bron: deglasbak-almere.nl.',
   'Almere Stad', 1),

  -- 5. winkelen
  ('almere-centrum-stadshart', 'winkelen', 'Almere Centrum (Stadshart)',
   'Hoofdwinkelgebied van Almere met moderne architectuur, speciaalzaken, warenhuizen en gezellige horecapleinen rondom de Grote Markt. Bron: almerecentrum.nl.',
   'Almere Stad', 1),
  ('boekhandel-stumpel-almere', 'winkelen', 'Boekhandel Stumpel Almere',
   'Ruime boek- en kantoorboekhandel met eigen koffiehoek in het centrum van Almere voor literatuur, kinderboeken en cadeaus. Bron: stumpel.nl.',
   'Almere Stad', 1),
  ('almere-buiten-centrum', 'winkelen', 'Almere Buiten Centrum',
   'Overzichtelijk winkelcentrum rondom station Almere Buiten voor dagelijkse boodschappen, mode, verswinkels en weekmarkt. Bron: almerebuitencentrum.nl.',
   'Almere Buiten', 1),
  ('doemere-woonboulevard', 'winkelen', 'DoeMere Woonboulevard',
   'Grote woon- en doe-het-zelfboulevard in Almere Buiten met winkels voor meubels, klussen, tuin en woninginrichting bij elkaar. Bron: doemere.nl.',
   'Almere Buiten', 1),
  ('weekmarkt-almere-haven', 'winkelen', 'Weekmarkt Almere Haven',
   'Wekelijkse warenmarkt rond de Brink en Markt in het dorpscentrum van Almere Haven met verse producten, bloemen en lokale kramen. Bron: almere.nl.',
   'Almere Haven', 1),
  ('boerenmarkt-de-stadsboerderij', 'winkelen', 'Biologische Boerenmarkt De Stadsboerderij',
   'Wekelijkse biologische boerenmarkt op Stadslandgoed De Kemphaan met verse streekproducten rechtstreeks van lokale telers en makers. Bron: stadsboerderijalmere.nl.',
   'Almere Hout', 1),

  -- 6. Extra stadsdeel coverage: Almere Poort & Almere Oosterwold
  ('almeerderstrand', 'activiteiten', 'Almeerderstrand',
   'Uitgestrekt stadsstrand aan het IJmeer in Almere Poort voor wandelen langs het water, zwemmen, watersport en zonsondergangen nabij DUIN. Bron: almere.nl.',
   'Almere Poort', 1),
  ('pampushout-almere', 'activiteiten', 'Stadsbos Pampushout',
   'Rustig stadsbos in Almere Poort met verharde en onverharde wandel- en fietspaden, speelplekken en groene routes richting het IJmeer. Bron: staatsbosbeheer.nl.',
   'Almere Poort', 1),
  ('odin-oosterwold', 'winkelen', 'Odin Biologische Supermarkt Oosterwold',
   'Biologische voedselcoöperatie en winkel in Almere Oosterwold met verse biologische groenten, brood en duurzame streekproducten. Bron: odin.nl.',
   'Almere Oosterwold', 1),
  ('de-vliervelden-oosterwold', 'eten', 'Stadsboerderij De Vliervelden',
   'Biologisch-dynamische stadsboerderij in Almere Oosterwold met boerderijwinkel, verse oogst uit het seizoen en koffie in het groen. Bron: vliervelden.nl.',
   'Almere Oosterwold', 1)
ON DUPLICATE KEY UPDATE
  category = VALUES(category),
  title = VALUES(title),
  description = VALUES(description),
  district = VALUES(district),
  is_published = VALUES(is_published);

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('01_schema_and_seed_almere') ON DUPLICATE KEY UPDATE version = version;
