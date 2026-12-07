-- HappyAlmere R4 Verified Business Owner Insights (MariaDB 10.6+ / 11.x)
-- Links approved business submissions and approved ownership claims to a verified local owner,
-- enabling private cookieless owner insights in /portal and a verified owner badge on /ontdek/{slug}.
-- 100% idempotent: safe to re-run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE discovery_entries
  ADD COLUMN IF NOT EXISTS owner_user_id INT UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS owner_verified_at TIMESTAMP NULL DEFAULT NULL,
  ADD KEY IF NOT EXISTS idx_discovery_owner (owner_user_id);

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('06_verified_owner_insights') ON DUPLICATE KEY UPDATE version = version;
