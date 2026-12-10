-- HappyAlmere G07 privacy fixes (MariaDB 10.6+ / 11.x)
-- P1: partner orders are invoice records that Dutch tax law requires to be kept for 7 years
--     (art. 52 AWR). Deleting an account must therefore no longer delete them: the link to the
--     user becomes NULL and the e-mail address at the time of ordering is kept on the order.
-- P4: users.last_login_at makes a later clean-up of inactive accounts possible (period: owner decision).
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE partner_orders
  ADD COLUMN IF NOT EXISTS customer_email VARCHAR(190) NULL DEFAULT NULL AFTER user_id;

-- Keep the invoice address of existing orders before the link to the account can disappear.
UPDATE partner_orders o JOIN users u ON u.id = o.user_id
  SET o.customer_email = u.email
  WHERE o.customer_email IS NULL;

-- Replace ON DELETE CASCADE by ON DELETE SET NULL (drop + add, so a re-run ends in the same state).
ALTER TABLE partner_orders DROP FOREIGN KEY IF EXISTS fk_partner_orders_user;
ALTER TABLE partner_orders MODIFY user_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE partner_orders
  ADD CONSTRAINT fk_partner_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS last_login_at TIMESTAMP NULL DEFAULT NULL AFTER locked_until;

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('14_privacy_retention') ON DUPLICATE KEY UPDATE version = version;
