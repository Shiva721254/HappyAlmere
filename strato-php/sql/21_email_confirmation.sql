-- HappyAlmere e-mail confirmation at sign-up (MariaDB 10.6+ / 11.x)
-- email_unconfirmed: 1 only for accounts created after this script that did not open their link yet.
-- Every existing account, administrators included, gets 0 and keeps working as before.
-- confirm_mail_sent_at: limits how often the message is sent again.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS email_unconfirmed TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS confirm_mail_sent_at DATETIME NULL DEFAULT NULL;

-- Schema version ledger: records that this script has been applied (safe to re-run).
INSERT INTO schema_migrations (version) VALUES ('21_email_confirmation') ON DUPLICATE KEY UPDATE version = version;
