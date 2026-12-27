-- HappyAlmere event times, decline reason and first-submission details (MariaDB 10.6+ / 11.x)
-- times_vary: the public agenda shows the start and end time of a recurring event, except when this is 1.
-- moderator_note: why an event was declined, visible to the submitter in the portal.
-- business_submissions: address and opening hours, copied to the listing on approval.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE local_events
  ADD COLUMN IF NOT EXISTS times_vary TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS moderator_note VARCHAR(400) NULL DEFAULT NULL;

ALTER TABLE business_submissions
  ADD COLUMN IF NOT EXISTS street_address VARCHAR(160) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS postal_code VARCHAR(16) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS opening_hours_note VARCHAR(220) NULL DEFAULT NULL;

-- These four have no fixed time: their text already sends visitors to the organiser's website.
-- Only on the first run, so a re-run never undoes a later choice of an administrator.
UPDATE local_events SET times_vary = 1
  WHERE slug IN ('repair-cafe-de-ruimte-poort', 'repair-cafe-de-draaikolk-stad', 'bibliotheek-gratis-inloopspreekuren', 'natuurwandelingen-oostvaardersplassen')
    AND NOT EXISTS (SELECT 1 FROM schema_migrations WHERE version = '19_event_times_and_details');

-- Schema version ledger: records that this script has been applied (safe to re-run).
INSERT INTO schema_migrations (version) VALUES ('19_event_times_and_details') ON DUPLICATE KEY UPDATE version = version;
