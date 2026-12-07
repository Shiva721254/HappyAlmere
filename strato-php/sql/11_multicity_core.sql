-- HappyAlmere R5 Multi-City Core Architecture (MariaDB 10.6+ / 11.x)
-- Adds host-driven city_slug scoping to discovery_entries and local_events so a single
-- STRATO PHP + MariaDB deployment can scale cleanly from Almere to additional Dutch cities.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE discovery_entries
  ADD COLUMN IF NOT EXISTS city_slug VARCHAR(40) NOT NULL DEFAULT 'almere',
  ADD KEY IF NOT EXISTS idx_entries_city_pub (city_slug, is_published);

ALTER TABLE local_events
  ADD COLUMN IF NOT EXISTS city_slug VARCHAR(40) NOT NULL DEFAULT 'almere',
  ADD KEY IF NOT EXISTS idx_events_city_status (city_slug, status, starts_at);
