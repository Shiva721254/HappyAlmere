-- HappyAlmere Bilingual NL + EN Migration (MariaDB 10.6+ / 11.x)
-- Adds nullable title_en and description_en columns and populates curated, natural English copy
-- for all 60 Almere spots so https://happyalmere.com launches in crisp English on Day 1.
-- 100% idempotent: safe to re-run without duplicating rows or failing if columns already exist.

SET NAMES utf8mb4;

ALTER TABLE discovery_entries
  ADD COLUMN IF NOT EXISTS title_en VARCHAR(180) NULL DEFAULT NULL AFTER title,
  ADD COLUMN IF NOT EXISTS description_en TEXT NULL DEFAULT NULL AFTER description;

-- 1..34 Original Curated Spots (English)
UPDATE discovery_entries SET
  title_en = 'Kunstlinie Arts & Theater',
  description_en = 'Theater, live music, architecture, and rotating exhibitions directly on the Weerwater lake in Almere Centrum, within easy walking distance of Almere Centrum station. Source: kunstlinie.nl.'
WHERE slug = 'kunstlinie-almere';

UPDATE discovery_entries SET
  title_en = 'Stadslandgoed De Kemphaan Estate',
  description_en = 'Green city estate in the heart of Almeerderhout with forest walks, playgrounds, nature activities, and family outings for a relaxed afternoon outdoors. Source: kemphaan.nl.'
WHERE slug = 'stadslandgoed-de-kemphaan';

UPDATE discovery_entries SET
  title_en = 'Corrosia Theater, Expo & Film',
  description_en = 'Cultural hub of Almere Haven offering intimate theater performances, arthouse cinema, and contemporary exhibitions on the Markt square. Source: corrosia.nl.'
WHERE slug = 'corrosia-theater-expo-film';

UPDATE discovery_entries SET
  title_en = 'Almere Jungle',
  description_en = 'Indoor botanical garden and animal park at Stadslandgoed De Kemphaan featuring tropical plants and rescued animals — a favorite family outing year-round. Source: almerejungle.nl.'
WHERE slug = 'almere-jungle';

UPDATE discovery_entries SET
  title_en = 'De Oostvaarders Nature Center',
  description_en = 'Visitor starting point on the edge of the Oostvaardersplassen nature reserve with panoramic wildlife views, binoculars, and marked walking trails. Source: stadennatuur.nl.'
WHERE slug = 'natuurbelevingcentrum-de-oostvaarders';

UPDATE discovery_entries SET
  title_en = 'De Vrijbuiter Swimming Pool',
  description_en = 'Indoor municipal swimming pool in Almere Buiten for family recreational swimming, lap swimming, and swimming lessons. Source: almere.nl.'
WHERE slug = 'vrijetijdscentrum-de-vrijbuiter';

UPDATE discovery_entries SET
  title_en = 'Restaurant Bakboord',
  description_en = 'Waterfront restaurant and brasserie at the Havenkom marina in Almere Haven with views across the harbor and Gooimeer lake. Source: restaurantbakboord.nl.'
WHERE slug = 'restaurant-bakboord';

UPDATE discovery_entries SET
  title_en = 'Brasserie Julia',
  description_en = 'Welcoming waterfront brasserie along the Sluiskade in Almere Haven for coffee, lunch, or an evening dinner by the harbor. Source: brasseriejulia.nl.'
WHERE slug = 'brasserie-julia';

UPDATE discovery_entries SET
  title_en = 'De Harmonie Almere',
  description_en = 'Lively dining spot at the Havenkom in Almere Haven for lunch, dinner, and drinks, steps from the boulevard and small harbor beach. Source: deharmoniealmere.nl.'
WHERE slug = 'de-harmonie-almere';

UPDATE discovery_entries SET
  title_en = 'Restaurant Dunes',
  description_en = 'Coastal restaurant nestled in the dune landscape of Almere Poort near Almeerderstrand, ideal to pair with a beach walk. Source: restaurantdunes.nl.'
WHERE slug = 'restaurant-dunes';

UPDATE discovery_entries SET
  title_en = 'Poortdok Marina Restaurant',
  description_en = 'Waterfront cafe and restaurant right on the marina in DUIN (Almere Poort) for coffee, lunch, or sunset drinks by the water. Source: poortdok.nl.'
WHERE slug = 'poortdok-duin';

UPDATE discovery_entries SET
  title_en = 'Grand Cafe De Waterburght',
  description_en = 'Casual eatery and terrace on Stadslandgoed De Kemphaan — a convenient stop for coffee or lunch during a forest walk or family visit. Source: kemphaan.nl.'
WHERE slug = 'grand-cafe-de-waterburght';

UPDATE discovery_entries SET
  title_en = 'RataPlan Thrift Store Almere Stad',
  description_en = 'Spacious second-hand and thrift department store for affordable furniture, clothing, books, and household goods in Almere Stad. Source: rataplan.nl.'
WHERE slug = 'rataplan-kringloop-almere-stad';

UPDATE discovery_entries SET
  title_en = 'RataPlan Thrift Store Almere Haven',
  description_en = 'Neighborhood thrift store in Almere Haven focused on circular reuse and budget-friendly second-hand homewares and clothing. Source: rataplan.nl.'
WHERE slug = 'rataplan-kringloop-almere-haven';

UPDATE discovery_entries SET
  title_en = 'Upcyclecentrum Almere',
  description_en = 'Municipal circular reuse center where materials get a second life and residents can drop off recyclables or visit creative reuse workshops. Source: almere.nl.'
WHERE slug = 'upcyclecentrum-almere';

UPDATE discovery_entries SET
  title_en = 'De Nieuwe Bibliotheek — Free Help Desks',
  description_en = 'Public library in Almere city center offering free walk-in help desks (Dutch language, digital government, personal finance), study spaces, and swap shelves. Source: denieuwebibliotheek.nl.'
WHERE slug = 'de-nieuwe-bibliotheek-spreekuren';

UPDATE discovery_entries SET
  title_en = 'Food Bank Almere & VLA Support Desk',
  description_en = 'Local community support offering food assistance and essential provisions (including clothing support) for Almere households on a tight budget. Source: voedselbankalmere.nl.'
WHERE slug = 'voedselbank-almere-vla';

UPDATE discovery_entries SET
  title_en = 'Stichting Leergeld Almere',
  description_en = 'Helps lower-income families across Almere ensure children can participate in sports, culture, music, and school activities. Source: leergeld.nl.'
WHERE slug = 'stichting-leergeld-almere';

UPDATE discovery_entries SET
  title_en = 'De Schoor — Community Centers & Welfare',
  description_en = 'Local welfare organization running neighborhood community centers, youth programs, and welcoming local activities across every district of Almere. Source: deschoor.nl.'
WHERE slug = 'de-schoor-welzijn';

UPDATE discovery_entries SET
  title_en = 'Repair Cafe Almere — De Ruimte',
  description_en = 'Friendly neighborhood initiative in Almere Poort where volunteers help residents repair small appliances, clothing, and bicycles together. Source: repaircafe-almere.nl.'
WHERE slug = 'repair-cafe-de-ruimte';

UPDATE discovery_entries SET
  title_en = 'Repair Cafe Almere — De Draaikolk',
  description_en = 'Community repair cafe at De Draaikolk neighborhood center in Almere Stad giving broken household items a second life. Source: repaircafe-almere.nl.'
WHERE slug = 'repair-cafe-de-draaikolk';

UPDATE discovery_entries SET
  title_en = 'VMCA — Volunteer & Caregiver Center',
  description_en = 'Central Almere hub if you want to find local volunteering opportunities, launch a neighborhood initiative, or receive caregiver support. Source: vmca.nl.'
WHERE slug = 'vmca-almere';

UPDATE discovery_entries SET
  title_en = 'Almere City Hall Desk (Stadhuisplein)',
  description_en = 'Municipal public service desk on Stadhuisplein for BSN registration, passports, civil affairs, neighborhood reports, and local resident schemes. Source: almere.nl.'
WHERE slug = 'gemeenteloket-almere';

UPDATE discovery_entries SET
  title_en = 'De Glasbak Theater & Community Center',
  description_en = 'Neighborhood cultural center and theater right by Almere Muziekwijk station for courses, music lessons, performances, and community meetups. Source: deglasbak-almere.nl.'
WHERE slug = 'cultuurhuis-de-glasbak';

UPDATE discovery_entries SET
  title_en = 'Almere Centrum (City Center Shopping)',
  description_en = 'Almere''s main pedestrian shopping district known for bold modern architecture, specialty shops, department stores, and lively cafes around Grote Markt. Source: almerecentrum.nl.'
WHERE slug = 'almere-centrum-stadshart';

UPDATE discovery_entries SET
  title_en = 'Stumpel Bookstore Almere',
  description_en = 'Large bookstore and stationery shop with an in-store coffee corner in Almere city center for literature, English and Dutch books, children''s titles, and gifts. Source: stumpel.nl.'
WHERE slug = 'boekhandel-stumpel-almere';

UPDATE discovery_entries SET
  title_en = 'Almere Buiten Shopping Center',
  description_en = 'Easy-to-navigate shopping center right next to Almere Buiten train station for everyday groceries, fashion, fresh food shops, and the weekly market. Source: almerebuitencentrum.nl.'
WHERE slug = 'almere-buiten-centrum';

UPDATE discovery_entries SET
  title_en = 'DoeMere Home & DIY Boulevard',
  description_en = 'Large retail boulevard in Almere Buiten bringing together furniture stores, hardware/DIY outlets, garden supplies, and home interior shops in one place. Source: doemere.nl.'
WHERE slug = 'doemere-woonboulevard';

UPDATE discovery_entries SET
  title_en = 'Almere Haven Weekly Market',
  description_en = 'Traditional weekly outdoor market around De Brink and Markt in Almere Haven with fresh produce, flowers, cheese, and local stalls. Source: almere.nl.'
WHERE slug = 'weekmarkt-almere-haven';

UPDATE discovery_entries SET
  title_en = 'De Stadsboerderij Organic Farmers Market',
  description_en = 'Weekly organic farmers market at Stadslandgoed De Kemphaan featuring fresh seasonal produce directly from local Flevoland growers and makers. Source: stadsboerderijalmere.nl.'
WHERE slug = 'boerenmarkt-de-stadsboerderij';

UPDATE discovery_entries SET
  title_en = 'Almeerderstrand City Beach',
  description_en = 'Wide lakeside beach along the IJmeer in Almere Poort for waterfront walking, swimming, watersports, and open sunsets near DUIN. Source: almere.nl.'
WHERE slug = 'almeerderstrand';

UPDATE discovery_entries SET
  title_en = 'Pampushout City Forest',
  description_en = 'Peaceful woodland in Almere Poort with paved and unpaved walking and cycling paths, playgrounds, and green routes leading toward the IJmeer. Source: staatsbosbeheer.nl.'
WHERE slug = 'pampushout-almere';

UPDATE discovery_entries SET
  title_en = 'Odin Organic Supermarket Oosterwold',
  description_en = 'Organic food cooperative and grocery store in Almere Oosterwold offering fresh organic vegetables, artisan bread, and sustainable local goods. Source: odin.nl.'
WHERE slug = 'odin-oosterwold';

UPDATE discovery_entries SET
  title_en = 'De Vliervelden Urban Farm',
  description_en = 'Biodynamic urban farm in Almere Oosterwold with a farm shop, seasonal organic harvest, and relaxing coffee in green surroundings. Source: vliervelden.nl.'
WHERE slug = 'de-vliervelden-oosterwold';

-- 35..60 Expanded Almere Spots (English)
UPDATE discovery_entries SET
  title_en = 'Poppodium De Meester Music Venue',
  description_en = 'Live music venue on Rentmeesterstraat in Almere Stad hosting concerts, local bands, emerging talent, and club nights. Source: poppodiumdemeester.nl.'
WHERE slug = 'poppodium-de-meester';

UPDATE discovery_entries SET
  title_en = 'Beatrixpark Almere',
  description_en = 'Spacious city park between Kruidenwijk and the city center with paved walking paths, ponds, sports fields, and playgrounds. Source: almere.nl.'
WHERE slug = 'beatrixpark-almere';

UPDATE discovery_entries SET
  title_en = 'Lumierepark & Lumiere Beach',
  description_en = 'Green lakeside park and urban beach along the Weerwater in Filmwijk for walking, picnicking, and summer swimming. Source: almere.nl.'
WHERE slug = 'lumierepark-almere';

UPDATE discovery_entries SET
  title_en = 'Almere Stad Swimming Pool',
  description_en = 'Municipal indoor swimming pool in Muziekwijk offering lap swimming, recreational sessions, aquasports, and swimming lessons. Source: almere.nl.'
WHERE slug = 'zwembad-almere-stad';

UPDATE discovery_entries SET
  title_en = 'Flevoziekenhuis Hospital Almere',
  description_en = 'Regional hospital on Hospitaalweg in central Almere providing outpatient clinics, diagnostics, and medical care. Source: flevoziekenhuis.nl.'
WHERE slug = 'flevoziekenhuis-almere';

UPDATE discovery_entries SET
  title_en = 'De Kringloper Thrift Store Almere',
  description_en = 'Large thrift store on Zwenkgrasstraat in Almere Stad with affordable second-hand furniture, books, clothing, and home decor. Source: dekringloper.nl.'
WHERE slug = 'de-kringloper-almere';

UPDATE discovery_entries SET
  title_en = 'Topsportcentrum Almere Arena',
  description_en = 'Modern indoor sports arena in the Olympiakwartier hosting major sporting matches, local clubs, and community events. Source: almere.nl.'
WHERE slug = 'topsportcentrum-almere';

UPDATE discovery_entries SET
  title_en = 'Almere Poort Swimming Pool',
  description_en = 'Modern indoor swimming pool in the Olympiakwartier (Almere Poort) for lap swimming, family swimming, and children''s lessons. Source: almere.nl.'
WHERE slug = 'zwembad-almere-poort';

UPDATE discovery_entries SET
  title_en = 'Cascadepark Almere Poort',
  description_en = 'Linear green park running through Almere Poort with scenic walking and cycling paths, playgrounds, and neighborhood gathering spaces. Source: almere.nl.'
WHERE slug = 'cascadepark-almere-poort';

UPDATE discovery_entries SET
  title_en = 'DUIN Hall & Marina Boulevard',
  description_en = 'Neighborhood plaza and waterfront promenade in DUIN near the marina and Almeerderstrand with everyday shops and cafes. Source: duin.nl.'
WHERE slug = 'duinhal-almere-poort';

UPDATE discovery_entries SET
  title_en = 'Europakwartier Local Shops',
  description_en = 'Neighborhood shops, supermarkets, and local eateries along Europalaan within walking distance of Almere Poort station. Source: visitalmere.com.'
WHERE slug = 'europakwartier-winkels';

UPDATE discovery_entries SET
  title_en = 'De Nieuwe Bibliotheek Poort',
  description_en = 'Neighborhood public library in Almere Poort for borrowing books, quiet remote workspaces, and local community activities. Source: denieuwebibliotheek.nl.'
WHERE slug = 'de-nieuwe-bibliotheek-poort';

UPDATE discovery_entries SET
  title_en = 'Kotterbos Forest',
  description_en = 'Expansive woodland between Almere Buiten and the Oostvaardersplassen featuring peaceful walking trails, cycling paths, and ponds. Source: staatsbosbeheer.nl.'
WHERE slug = 'kotterbos-almere';

UPDATE discovery_entries SET
  title_en = 'De Nieuwe Bibliotheek Buiten',
  description_en = 'Public library in the center of Almere Buiten offering books for all ages, quiet study desks, and free walk-in help desks. Source: denieuwebibliotheek.nl.'
WHERE slug = 'de-nieuwe-bibliotheek-buiten';

UPDATE discovery_entries SET
  title_en = 'De Beestenbende Petting Farm',
  description_en = 'Welcoming neighborhood petting zoo and play area in Almere Buiten (Stad & Natuur) where families and children can meet farm animals up close. Source: stadennatuur.nl.'
WHERE slug = 'kinderboerderij-de-beestenbende';

UPDATE discovery_entries SET
  title_en = 'Regenboogbuurt (Rainbow Architecture Walk)',
  description_en = 'Colorful residential district in Almere Buiten famous for playful contemporary Dutch architecture and pleasant waterside walks. Source: visitalmere.com.'
WHERE slug = 'regenboogbuurt-architectuur';

UPDATE discovery_entries SET
  title_en = 'Almere Haven Harbor & Boulevard',
  description_en = 'Charming marina and lakeside promenade on the Gooimeer featuring terraces, boating views, and a relaxed village feel. Source: visitalmere.com.'
WHERE slug = 'havenkom-almere-haven';

UPDATE discovery_entries SET
  title_en = 'Beginbos & Vliegerpark',
  description_en = 'Almere''s oldest forest on the edge of Almere Haven with sheltered walking trails and green open space around Vliegerpark. Source: staatsbosbeheer.nl.'
WHERE slug = 'beginbos-almere-haven';

UPDATE discovery_entries SET
  title_en = 'De Nieuwe Bibliotheek Haven',
  description_en = 'Neighborhood library in central Almere Haven for books, newspapers, digital assistance, and friendly community meetups. Source: denieuwebibliotheek.nl.'
WHERE slug = 'de-nieuwe-bibliotheek-haven';

UPDATE discovery_entries SET
  title_en = 'Almere Haven Village Center (Markt & Brink)',
  description_en = 'Intimate village-style shopping center in Almere''s oldest district with specialty shops, bakeries, and everyday essentials. Source: visitalmere.com.'
WHERE slug = 'winkelcentrum-almere-haven';

UPDATE discovery_entries SET
  title_en = 'Stichting AAP Animal Sanctuary (De Kemphaan)',
  description_en = 'European sanctuary for rescued exotic mammals at Stadslandgoed De Kemphaan offering educational info and guided visits by reservation. Source: aap.nl.'
WHERE slug = 'stichting-aap-kemphaan';

UPDATE discovery_entries SET
  title_en = 'Almeerderhout Forestry Area',
  description_en = 'Lush forest area with marked walking loops, cycling routes, and open meadows stretching across Almere Hout. Source: staatsbosbeheer.nl.'
WHERE slug = 'almeerderhout-bosgebied';

UPDATE discovery_entries SET
  title_en = 'The Green Cathedral (De Groene Kathedraal)',
  description_en = 'Iconic Dutch land-art installation by Marinus Boezem in Almere Hout planted with poplar trees matching the floorplan of Reims Cathedral. Source: landartflevoland.nl.'
WHERE slug = 'de-groene-kathedraal';

UPDATE discovery_entries SET
  title_en = 'Burgerboerderij Oosterwold Community Farm',
  description_en = 'Regenerative community farm in Almere Oosterwold with a farm shop selling fresh dairy, cheese, local produce, and a pick-your-own garden. Source: bboosterwold.nl.'
WHERE slug = 'burgerboerderij-oosterwold';

UPDATE discovery_entries SET
  title_en = 'VoKo Oosterwold Food Collective',
  description_en = 'Resident-run food cooperative in Almere Oosterwold where members collectively order organic regional produce directly from local growers. Source: voko-oosterwold.nl.'
WHERE slug = 'voko-oosterwold';

UPDATE discovery_entries SET
  title_en = 'Boerderij Uniek Leven Tea Room & Farm Shop',
  description_en = 'Cozy lunchroom, tea house, and local farm shop in Almere Oosterwold serving dishes made with fresh ingredients from the neighborhood. Source: visitalmere.com.'
WHERE slug = 'boerderij-uniek-leven-oosterwold';

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('03_bilingual_en_support') ON DUPLICATE KEY UPDATE version = version;
