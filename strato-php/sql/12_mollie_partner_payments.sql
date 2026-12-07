-- HappyAlmere R4 partner billing: Mollie payment creation (MariaDB 10.6+ / 11.x)
-- Stores the VAT-inclusive amount charged through Mollie so the webhook can verify it,
-- and makes provider_payment_id unique for fast, unambiguous webhook lookups.
-- 100% idempotent: safe to run on live STRATO MariaDB without downtime.

SET NAMES utf8mb4;

ALTER TABLE partner_orders
  ADD COLUMN IF NOT EXISTS amount_gross_cents INT UNSIGNED NULL DEFAULT NULL AFTER amount_cents,
  ADD UNIQUE KEY IF NOT EXISTS uq_partner_provider_payment (provider_payment_id);
