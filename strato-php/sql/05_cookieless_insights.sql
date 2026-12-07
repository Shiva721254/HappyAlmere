-- HappyAlmere Privacy-First Cookieless Insights (MariaDB 10.6+ / 11.x)
-- Strictly aggregate daily counters per listing & locale (NL vs EN).
-- ZERO cookies, ZERO IP addresses, ZERO user IDs, ZERO personal data (100% AVG/GDPR-safe).
-- 100% idempotent: safe to run on live STRATO MariaDB.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS entry_daily_stats (
  entry_slug VARCHAR(120) NOT NULL,
  stat_date DATE NOT NULL,
  locale CHAR(2) NOT NULL DEFAULT 'nl',
  views INT UNSIGNED NOT NULL DEFAULT 0,
  outbound_clicks INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (entry_slug, stat_date, locale),
  KEY idx_stats_date (stat_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('05_cookieless_insights') ON DUPLICATE KEY UPDATE version = version;
