-- HappyAlmere R4 Ethical Local Partner Tiers & Mollie/iDEAL-Ready Order Ledger (MariaDB 10.6+ / 11.x)
-- Adds auto-expiring partner tier fields to discovery_entries and a clean partner_orders billing ledger.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE discovery_entries
  ADD COLUMN IF NOT EXISTS partner_tier VARCHAR(24) NOT NULL DEFAULT 'free',
  ADD COLUMN IF NOT EXISTS partner_until DATE NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS partner_tagline VARCHAR(180) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS partner_tagline_en VARCHAR(180) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS partner_cta_label VARCHAR(60) NULL DEFAULT NULL,
  ADD KEY IF NOT EXISTS idx_entries_partner (is_published, partner_tier, partner_until);

CREATE TABLE IF NOT EXISTS partner_orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  entry_slug VARCHAR(120) NOT NULL,
  tier VARCHAR(24) NOT NULL,
  billing_months TINYINT UNSIGNED NOT NULL DEFAULT 12,
  amount_cents INT UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'EUR',
  status VARCHAR(24) NOT NULL DEFAULT 'requested',
  provider VARCHAR(24) NOT NULL DEFAULT 'manual',
  provider_payment_id VARCHAR(80) NULL DEFAULT NULL,
  invoice_reference VARCHAR(40) NOT NULL,
  notes VARCHAR(400) NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at TIMESTAMP NULL DEFAULT NULL,
  activated_until DATE NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_partner_invoice (invoice_reference),
  KEY idx_partner_orders_user (user_id, created_at),
  KEY idx_partner_orders_status (status, created_at),
  CONSTRAINT fk_partner_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('09_local_partner_tiers') ON DUPLICATE KEY UPDATE version = version;
