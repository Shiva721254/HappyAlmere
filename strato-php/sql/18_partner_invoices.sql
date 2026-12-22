-- HappyAlmere invoices for partner packages (MariaDB 10.6+ / 11.x)
-- Invoice numbers are consecutive per series and year without gaps: the counter moves in the same
-- transaction that stores the invoice. `data` is a frozen copy of everything printed on it, so a
-- later change of address, price or VAT rate never alters an invoice that was already issued.
-- Payments with a Mollie test key use the separate series TEST and never take a real number.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE partner_orders
  ADD COLUMN IF NOT EXISTS billing_name VARCHAR(120) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS billing_street VARCHAR(120) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS billing_city VARCHAR(120) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS billing_vat_id VARCHAR(20) NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS invoice_counters (
  series VARCHAR(8) NOT NULL,
  invoice_year SMALLINT UNSIGNED NOT NULL,
  last_number INT UNSIGNED NOT NULL,
  PRIMARY KEY (series, invoice_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS partner_invoices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  invoice_number VARCHAR(24) NOT NULL,
  net_cents INT NOT NULL,
  vat_cents INT NOT NULL,
  data TEXT NOT NULL,
  issued_on DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invoice_number (invoice_number),
  UNIQUE KEY uq_invoice_order_kind (order_id, kind),
  CONSTRAINT fk_invoice_order FOREIGN KEY (order_id) REFERENCES partner_orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('18_partner_invoices') ON DUPLICATE KEY UPDATE version = version;
