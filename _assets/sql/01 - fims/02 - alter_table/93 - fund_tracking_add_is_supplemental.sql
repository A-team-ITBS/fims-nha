-- ============================================================================
-- fims.fund_tracking — a plain "is Supplemental" flag, to take the place of the Nature of Fund.
--
-- The Nature of Fund is being removed from fund tracking ("94 - fund_tracking_drop_nature_of_fund.sql" drops the column). The ONE thing it still told the
-- application is whether a record is a SUPPLEMENTAL fund: the Supplemental Fund Tracking page lists exactly those, the Funding Registry / SARO Registry /
-- NDRRMC Registry leave them out, and the Fund Sourcing dashboard totals them apart. That is what this column keeps.
--   is_supplemental   BOOLEAN NOT NULL DEFAULT FALSE   TRUE = the record is a Supplemental fund (entered on the Supplemental Fund Tracking page)
--
-- Backfilled here from the Nature of Fund while that column still exists: every record whose nature is SUPPLEMENTAL becomes is_supplemental = TRUE.
-- Safe to re-run (the backfill only ever sets TRUE).
-- Run this BEFORE deploying the API that reads it — baseSelect() selects the column, so until it exists EVERY fund_tracking read fails — and run
-- "94 - fund_tracking_drop_nature_of_fund.sql" only AFTER the new API is live.
-- ============================================================================
ALTER TABLE fims.fund_tracking
    ADD COLUMN IF NOT EXISTS is_supplemental BOOLEAN NOT NULL DEFAULT FALSE;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'fims' AND table_name = 'fund_tracking' AND column_name = 'nature_of_fund_id')
       AND to_regclass('fims.nature_of_fund') IS NOT NULL THEN
        EXECUTE 'UPDATE fims.fund_tracking
                    SET is_supplemental = TRUE
                  WHERE is_supplemental = FALSE
                    AND nature_of_fund_id IN (SELECT nature_of_fund_id FROM fims.nature_of_fund WHERE UPPER(TRIM(name)) = ''SUPPLEMENTAL'')';
    END IF;
END $$;

COMMENT ON COLUMN fims.fund_tracking.is_supplemental IS
    'TRUE = a Supplemental fund (listed on the Supplemental Fund Tracking page, left out of the Funding / SARO / NDRRMC registries). Replaced nature_of_fund_id = SUPPLEMENTAL.';

CREATE INDEX IF NOT EXISTS idx_fund_tracking_is_supplemental ON fims.fund_tracking (is_supplemental) WHERE is_supplemental;
