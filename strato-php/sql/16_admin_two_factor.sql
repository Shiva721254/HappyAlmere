-- HappyAlmere two-step login for administrators (MariaDB 10.6+ / 11.x), G06 finding S1
-- totp_secret is encrypted by the application with a key derived from app_secret, and recovery codes
-- are stored as hashes, so a leaked database or backup is not enough to pass the second step.
-- After this script an administrator sets up two-step login on the first visit to /admin.
-- Lost phone and recovery codes: see docs/operations/RUNBOOK-STRATO-PHP.md, 5f.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS totp_last_step BIGINT UNSIGNED NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS user_recovery_codes (
  user_id INT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  PRIMARY KEY (user_id, code_hash),
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('16_admin_two_factor') ON DUPLICATE KEY UPDATE version = version;
