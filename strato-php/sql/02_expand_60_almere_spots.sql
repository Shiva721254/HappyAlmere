-- HappyAlmere Expansion Pack — 26 Additional Verified Almere Spots (Total: 60 Curated Spots)
-- 100% idempotent: safe to run on existing STRATO MariaDB (dbs16406191) without duplicating rows.

SET NAMES utf8mb4;

INSERT INTO discovery_entries (slug, category, title, description, district, is_published) VALUES
  -- Almere Stad (+6)
  ('poppodium-de-meester', 'activiteiten', 'Poppodium De Meester',
   'Poppodium aan de Rentmeesterstraat in Almere Stad voor live muziek, concerten, lokale bands, talentontwikkeling en clubavonden. Bron: poppodiumdemeester.nl.',
   'Almere Stad', 1),
  ('beatrixpark-almere', 'activiteiten', 'Beatrixpark Almere',
   'Ruim stadspark tussen Kruidenwijk en het centrum met verharde wandelpaden, waterpartijen, sportvelden en speelplekken. Bron: almere.nl.',
   'Almere Stad', 1),
  ('lumierepark-almere', 'activiteiten', 'Lumièrepark & Lumièrestrand',
   'Groen stadspark en stadsstrand langs het Weerwater in Filmwijk voor wandelen, picknicken en zwemmen op zonnige dagen. Bron: almere.nl.',
   'Almere Stad', 1),
  ('zwembad-almere-stad', 'activiteiten', 'Zwembad Almere Stad',
   'Gemeentelijk overdekt zwembad in Muziekwijk voor banenzwemmen, recreatief zwemmen, aquasport en zwemlessen. Bron: almere.nl.',
   'Almere Stad', 1),
  ('flevoziekenhuis-almere', 'diensten', 'Flevoziekenhuis Almere',
   'Regionaal ziekenhuis aan de Hospitaalweg in het centrum van Almere voor poliklinieken, diagnostiek en medische zorg. Bron: flevoziekenhuis.nl.',
   'Almere Stad', 1),
  ('de-kringloper-almere', 'besparen', 'De Kringloper Almere',
   'Grote kringloopwinkel aan de Zwenkgrasstraat in Almere Stad met betaalbare tweedehands meubels, boeken, kleding en woonartikelen. Bron: dekringloper.nl.',
   'Almere Stad', 1),

  -- Almere Poort (+6)
  ('topsportcentrum-almere', 'activiteiten', 'Topsportcentrum Almere',
   'Grote sporthal in het Olympiakwartier voor wedstrijden, lokale sportverenigingen en grootschalige sportevenementen. Bron: almere.nl.',
   'Almere Poort', 1),
  ('zwembad-almere-poort', 'activiteiten', 'Zwembad Almere Poort',
   'Modern overdekt zwembad in het Olympiakwartier (Almere Poort) voor banenzwemmen, gezinszwemmen en zwemlessen. Bron: almere.nl.',
   'Almere Poort', 1),
  ('cascadepark-almere-poort', 'activiteiten', 'Cascadepark',
   'Langgerekt stadspark dwars door Almere Poort met groene wandel- en fietspaden, speeltuinen en ontmoetingsplekken in de wijk. Bron: almere.nl.',
   'Almere Poort', 1),
  ('duinhal-almere-poort', 'winkelen', 'DUIN Hal & Jachthavenboulevard',
   'Wijkplein en promenade in DUIN nabij de jachthaven en het Almeerderstrand met dagelijkse voorzieningen en horeca. Bron: duin.nl.',
   'Almere Poort', 1),
  ('europakwartier-winkels', 'winkelen', 'Winkelgebied Europakwartier',
   'Wijkwinkels, supermarkten en lokale eetgelegenheden rond de Europalaan op loopafstand van station Almere Poort. Bron: visitalmere.com.',
   'Almere Poort', 1),
  ('de-nieuwe-bibliotheek-poort', 'diensten', 'De Nieuwe Bibliotheek Poort',
   'Wijkbibliotheek in Almere Poort voor het lenen van boeken, rustige werkplekken en laagdrempelige buurtactiviteiten. Bron: denieuwebibliotheek.nl.',
   'Almere Poort', 1),

  -- Almere Buiten (+4)
  ('kotterbos-almere', 'activiteiten', 'Kotterbos',
   'Uitgestrekt bosgebied tussen Almere Buiten en de Oostvaardersplassen met rustige wandelroutes, fietspaden en waterpartijen. Bron: staatsbosbeheer.nl.',
   'Almere Buiten', 1),
  ('de-nieuwe-bibliotheek-buiten', 'diensten', 'De Nieuwe Bibliotheek Buiten',
   'Openbare bibliotheek in het centrum van Almere Buiten met collectie voor jong en oud, studieplekken en gratis spreekuren. Bron: denieuwebibliotheek.nl.',
   'Almere Buiten', 1),
  ('kinderboerderij-de-beestenbende', 'activiteiten', 'Kinderboerderij De Beestenbende',
   'Gezellige kinderboerderij en speelplek in Almere Buiten (Stichting Stad & Natuur) waar kinderen dieren van dichtbij kunnen ontmoeten. Bron: stadennatuur.nl.',
   'Almere Buiten', 1),
  ('regenboogbuurt-architectuur', 'activiteiten', 'Regenboogbuurt (Architectuurwandeling)',
   'Kleurrijke wijk in Almere Buiten die bekendstaat om opvallende hedendaagse architectuur en aangename wandelroutes langs het water. Bron: visitalmere.com.',
   'Almere Buiten', 1),

  -- Almere Haven (+4)
  ('havenkom-almere-haven', 'activiteiten', 'Havenkom & Boulevard Almere Haven',
   'Sfeervolle jachthaven en wandelboulevard aan het Gooimeer met terrassen, waterrecreatie en dorps karakter. Bron: visitalmere.com.',
   'Almere Haven', 1),
  ('beginbos-almere-haven', 'activiteiten', 'Beginbos & Vliegerpark',
   'Oudste bos van Almere aan de rand van Almere Haven met beschutte wandelpaden en groen rond het Vliegerpark. Bron: staatsbosbeheer.nl.',
   'Almere Haven', 1),
  ('de-nieuwe-bibliotheek-haven', 'diensten', 'De Nieuwe Bibliotheek Haven',
   'Wijkbibliotheek in het centrum van Almere Haven voor boeken, kranten, digitale hulp en lokale ontmoetingen. Bron: denieuwebibliotheek.nl.',
   'Almere Haven', 1),
  ('winkelcentrum-almere-haven', 'winkelen', 'Centrum Almere Haven (Markt & Brink)',
   'Kleinschalig dorps winkelcentrum in het oudste stadsdeel van Almere met speciaalzaken, bakkers en dagelijkse winkels. Bron: visitalmere.com.',
   'Almere Haven', 1),

  -- Almere Hout (+3)
  ('stichting-aap-kemphaan', 'activiteiten', 'Stichting AAP (De Kemphaan)',
   'Europees opvangcentrum voor exotische zoogdieren op Stadslandgoed De Kemphaan met voorlichting en rondleidingen op reservering. Bron: aap.nl.',
   'Almere Hout', 1),
  ('almeerderhout-bosgebied', 'activiteiten', 'Boswachterij Almeerderhout',
   'Groene boswachterij met gemarkeerde wandelroutes, fietsroutes en open velden verspreid door Almere Hout. Bron: staatsbosbeheer.nl.',
   'Almere Hout', 1),
  ('de-groene-kathedraal', 'activiteiten', 'De Groene Kathedraal',
   'Bijzonder landschapskunstwerk van Marinus Boezem in Almere Hout, opgebouwd uit populieren op de plattegrond van de kathedraal van Reims. Bron: landartflevoland.nl.',
   'Almere Hout', 1),

  -- Almere Oosterwold (+3)
  ('burgerboerderij-oosterwold', 'winkelen', 'Burgerboerderij Oosterwold',
   'Regeneratieve boerderij in Almere Oosterwold met boerderijwinkel voor verse zuivel, kaas en lokale streekproducten plus pluktuin. Bron: bboosterwold.nl.',
   'Almere Oosterwold', 1),
  ('voko-oosterwold', 'besparen', 'VoKo Oosterwold (Voedselcollectief)',
   'Lokaal bewonersinitiatief in Almere Oosterwold waar leden gezamenlijk biologische en regionale producten rechtstreeks bij telers inkopen. Bron: voko-oosterwold.nl.',
   'Almere Oosterwold', 1),
  ('boerderij-uniek-leven-oosterwold', 'eten', 'Boerderij Uniek Leven',
   'Lunchroom, theehuis en streekwinkel in Almere Oosterwold met gerechten bereid met zoveel mogelijk lokale producten uit de buurt. Bron: visitalmere.com.',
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
INSERT INTO schema_migrations (version) VALUES ('02_expand_60_almere_spots') ON DUPLICATE KEY UPDATE version = version;
