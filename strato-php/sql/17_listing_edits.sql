-- HappyAlmere owner edits of a listing (MariaDB 10.6+ / 11.x)
-- A verified owner proposes new values in a form; nothing changes on the site until an administrator
-- approves. `changes` holds only the changed fields as JSON. A new proposal gets a new row and
-- withdraws the previous one, so what an administrator approves is always what they saw.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS listing_edits (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  entry_slug VARCHAR(120) NOT NULL,
  changes TEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  moderator_note VARCHAR(400) NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_edit_status (status, created_at),
  KEY idx_edit_user (user_id, created_at),
  CONSTRAINT fk_edit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('17_listing_edits') ON DUPLICATE KEY UPDATE version = version;
