-- HappyAlmere G07 retention of accounts (MariaDB 10.6+ / 11.x)
-- inactive_warned_at: when the e-mail that announces the deletion of an unused account was accepted
--   by the mail server. An account is never deleted for inactivity without this date.
-- Recording this script also switches on the clean-up in app/retention.php.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS inactive_warned_at TIMESTAMP NULL DEFAULT NULL;

-- Schema version ledger: records that this script has been applied (safe to re-run).
INSERT INTO schema_migrations (version) VALUES ('25_account_retention') ON DUPLICATE KEY UPDATE version = version;
