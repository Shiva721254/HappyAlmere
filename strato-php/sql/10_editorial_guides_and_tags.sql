-- HappyAlmere High-Intent Bilingual SEO Guides & Tag Collections (MariaDB 10.6+ / 11.x)
-- Normalized entry_tags table powering curated NL (/gids/*) & EN (/guide/*) editorial collections.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime or duplicates.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS entry_tags (
  entry_slug VARCHAR(120) NOT NULL,
  tag_slug VARCHAR(60) NOT NULL,
  PRIMARY KEY (entry_slug, tag_slug),
  KEY idx_entry_tags_tag (tag_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO entry_tags (entry_slug, tag_slug) VALUES
  -- 1. Expat & Newcomer Guide (expat)
  ('international-school-almere', 'expat'),
  ('gemeenteloket-almere', 'expat'),
  ('de-nieuwe-bibliotheek-spreekuren', 'expat'),
  ('de-nieuwe-bibliotheek-poort', 'expat'),
  ('flevoziekenhuis-almere', 'expat'),
  ('kunstlinie-almere', 'expat'),
  ('kinepolis-almere', 'expat'),
  ('boekhandel-stumpel-almere', 'expat'),
  ('duinhal-almere-poort', 'expat'),
  ('poortdok-duin', 'expat'),
  ('almeerderstrand', 'expat'),
  ('windesheim-almere', 'expat'),
  ('aeres-hogeschool-almere', 'expat'),
  ('vmca-almere', 'expat'),
  ('het-poorthuis-almere-poort', 'expat'),
  ('bierfabriek-almere', 'expat'),

  -- 2. With Kids & Families (kids)
  ('stadslandgoed-de-kemphaan', 'kids'),
  ('almere-jungle', 'kids'),
  ('klimbos-fun-forest-almere', 'kids'),
  ('funzone-almere-buiten', 'kids'),
  ('bowling-almere', 'kids'),
  ('kinderboerderij-de-beestenbende', 'kids'),
  ('kinderboerderij-den-uylpark', 'kids'),
  ('theatergezelschap-bontehond', 'kids'),
  ('zwembad-almere-stad', 'kids'),
  ('zwembad-almere-poort', 'kids'),
  ('vrijetijdscentrum-de-vrijbuiter', 'kids'),
  ('almeerderstrand', 'kids'),
  ('kinepolis-almere', 'kids'),
  ('natuurbelevingcentrum-de-oostvaarders', 'kids'),
  ('vroege-vogelbos-schaapskooi', 'kids'),
  ('stichting-aap-kemphaan', 'kids'),

  -- 3. Free & Budget-Friendly Outings (free)
  ('stadslandgoed-de-kemphaan', 'free'),
  ('natuurbelevingcentrum-de-oostvaarders', 'free'),
  ('almeerderstrand', 'free'),
  ('pampushout-almere', 'free'),
  ('kotterbos-almere', 'free'),
  ('beatrixpark-almere', 'free'),
  ('lumierepark-almere', 'free'),
  ('cascadepark-almere-poort', 'free'),
  ('beginbos-almere-haven', 'free'),
  ('de-groene-kathedraal', 'free'),
  ('hortus-almere', 'free'),
  ('vroege-vogelbos-schaapskooi', 'free'),
  ('regenboogbuurt-architectuur', 'free'),
  ('stripheldenbuurt-almere-buiten', 'free'),
  ('havenkom-almere-haven', 'free'),
  ('de-nieuwe-bibliotheek-spreekuren', 'free'),
  ('repair-cafe-de-ruimte', 'free'),
  ('repair-cafe-de-draaikolk', 'free'),

  -- 4. Rainy Day Indoor Picks (rainy-day)
  ('kunstlinie-almere', 'rainy-day'),
  ('corrosia-theater-expo-film', 'rainy-day'),
  ('kinepolis-almere', 'rainy-day'),
  ('almere-jungle', 'rainy-day'),
  ('funzone-almere-buiten', 'rainy-day'),
  ('bowling-almere', 'rainy-day'),
  ('zwembad-almere-stad', 'rainy-day'),
  ('zwembad-almere-poort', 'rainy-day'),
  ('vrijetijdscentrum-de-vrijbuiter', 'rainy-day'),
  ('thermen-la-mer-almere', 'rainy-day'),
  ('poppodium-de-meester', 'rainy-day'),
  ('de-nieuwe-bibliotheek-spreekuren', 'rainy-day'),
  ('boekhandel-stumpel-almere', 'rainy-day'),
  ('bierfabriek-almere', 'rainy-day'),
  ('lunchroom-tante-truus', 'rainy-day'),

  -- 5. Sustainable, Local Food & Thrift (sustainable)
  ('odin-oosterwold', 'sustainable'),
  ('de-vliervelden-oosterwold', 'sustainable'),
  ('burgerboerderij-oosterwold', 'sustainable'),
  ('voko-oosterwold', 'sustainable'),
  ('boerderij-uniek-leven-oosterwold', 'sustainable'),
  ('stadsboerderij-almere-kemphaan', 'sustainable'),
  ('boerenmarkt-de-stadsboerderij', 'sustainable'),
  ('rataplan-kringloop-almere-stad', 'sustainable'),
  ('rataplan-kringloop-almere-haven', 'sustainable'),
  ('de-kringloper-almere', 'sustainable'),
  ('repair-cafe-de-ruimte', 'sustainable'),
  ('repair-cafe-de-draaikolk', 'sustainable'),
  ('upcyclecentrum-almere', 'sustainable'),
  ('vla-kleding-en-meubelbank', 'sustainable'),
  ('stadslandbouw-kwekerijen-oosterwold', 'sustainable'),

  -- 6. Waterfront, Beaches & Marinas (waterfront)
  ('almeerderstrand', 'waterfront'),
  ('catamaranstrand-almere-poort', 'waterfront'),
  ('marina-muiderzand', 'waterfront'),
  ('haddock-watersport-muiderzand', 'waterfront'),
  ('poortdok-duin', 'waterfront'),
  ('restaurant-dunes', 'waterfront'),
  ('havenkom-almere-haven', 'waterfront'),
  ('passantenhaven-almere-haven', 'waterfront'),
  ('kustzone-surfstrand-haven', 'waterfront'),
  ('restaurant-bakboord', 'waterfront'),
  ('brasserie-julia', 'waterfront'),
  ('de-harmonie-almere', 'waterfront'),
  ('lumierepark-almere', 'waterfront'),
  ('cablepark-view-almere', 'waterfront'),
  ('kunstlinie-almere', 'waterfront'),
  ('hortus-almere', 'waterfront');

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('10_editorial_guides_and_tags') ON DUPLICATE KEY UPDATE version = version;
