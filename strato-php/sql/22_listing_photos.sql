-- HappyAlmere photos of a listing (MariaDB 10.6+ / 11.x)
-- A verified owner sends in a photo; visitors only see it after an administrator approved it.
-- The picture is stored here, not as a file: it is then part of the database backup, disappears with
-- the account, and the web root needs no folder that visitors can write to.
-- `image` always holds a JPEG made by app/photos.php, never the uploaded file itself.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS listing_photos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  entry_slug VARCHAR(120) NOT NULL,
  alt_text VARCHAR(160) NOT NULL,
  image MEDIUMBLOB NULL DEFAULT NULL,
  width SMALLINT UNSIGNED NOT NULL,
  height SMALLINT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  moderator_note VARCHAR(400) NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_photo_entry (entry_slug, status),
  KEY idx_photo_status (status, created_at),
  CONSTRAINT fk_photo_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schema version ledger: records that this script has been applied (safe to re-run).
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO schema_migrations (version) VALUES ('22_listing_photos') ON DUPLICATE KEY UPDATE version = version;
