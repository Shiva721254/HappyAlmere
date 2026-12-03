-- HappyAlmere R4 Verified Business Owner Insights (MariaDB 10.6+ / 11.x)
-- Links approved business submissions and approved ownership claims to a verified local owner,
-- enabling private cookieless owner insights in /portal and a verified owner badge on /ontdek/{slug}.
-- 100% idempotent: safe to re-run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE discovery_entries
  ADD COLUMN IF NOT EXISTS owner_user_id INT UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS owner_verified_at TIMESTAMP NULL DEFAULT NULL,
  ADD KEY IF NOT EXISTS idx_discovery_owner (owner_user_id);
