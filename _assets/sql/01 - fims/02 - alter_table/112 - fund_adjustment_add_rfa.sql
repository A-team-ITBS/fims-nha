-- ============================================================================
-- fims.fund_adjustment: an optional RFA attached to a request.
--
-- The New Fund Adjustment form has an "RFA No." picker (a search over the Approved RFAs) on the Increase / Reduction in Funding Authority kind only — not on a realignment or a transfer. What is
-- saved is the RFA's fims.budget_allocation.allocation_id; the request shows its RFA No., payee and project from there. It is a reference only: it does not change what an approval does. The API
-- requires it when an increase / reduction is SUBMITTED (a draft may be without it, so the column stays nullable), and refuses it on any other type (NULL = no RFA attached).
--
--   * rfa_allocation_id  fims.budget_allocation.allocation_id of an Approved RFA (soft reference, like fund_tracking_id — no FK).
--
-- A fresh database gets this from "01 - table/62" itself; this file brings an existing one up to date. Idempotent: safe to run any number of times.
-- Run it BEFORE deploying the API that serves the RFA picker — that code reads the new column (and "111 - fund_adjustment_add_transfer.sql" before it).
-- ============================================================================

DO $$
BEGIN
    IF to_regclass('fims.fund_adjustment') IS NOT NULL THEN
        ALTER TABLE fims.fund_adjustment ADD COLUMN IF NOT EXISTS rfa_allocation_id INTEGER;

        CREATE INDEX IF NOT EXISTS idx_fund_adjustment_rfa_allocation_id ON fims.fund_adjustment (rfa_allocation_id);

        COMMENT ON COLUMN fims.fund_adjustment.rfa_allocation_id IS 'The RFA an Increase / Reduction is attached to — fims.budget_allocation.allocation_id of an Approved RFA (soft reference, no FK). NULL for a realignment / transfer; required (by the API) when an increase / reduction is submitted, a draft may be without it. Display / reference only: it does not change what an approval does.';
    END IF;
END $$;
