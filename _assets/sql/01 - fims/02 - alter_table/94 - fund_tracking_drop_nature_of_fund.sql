-- ============================================================================
-- fims.fund_tracking — DROP the Nature of Fund (nature_of_fund_id).
--
-- 12-21: the Nature of Fund was brought back on the Funding Registry — "109 - fund_tracking_readd_nature_of_fund.sql" adds the column again (empty; only the Supplemental
-- funds get their SUPPLEMENTAL nature back). This file stays as it is: a database runs 94, then 109.
--
-- The Nature of Fund (Insertions / Equity / GAAAO / Unprogrammed / SUPPLEMENTAL) is no longer part of fund tracking: it is off the SARO form and every fund
-- register, off the API, and the GAAAO auto-generated reference number is gone (a Reference No. is always typed). The only meaning the application kept is
-- "is this a Supplemental fund", which now lives in fims.fund_tracking.is_supplemental ("93 - fund_tracking_add_is_supplemental.sql").
--
-- THIS DELETES DATA: each record's nature_of_fund_id is lost for good. Everything but the SUPPLEMENTAL marker is simply discarded; that one is copied to
-- is_supplemental first — so 93 must have been run (this file refuses to drop the column otherwise).
--
-- Run it only AFTER the new API (which no longer selects nature_of_fund_id) is live: until then the old API reads the column and fails if it is gone.
-- The lookup table fims.nature_of_fund is left as it is (its own settings page / API still work); nothing in fund tracking reads it any more.
-- Safe to re-run.
-- ============================================================================
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'fims' AND table_name = 'fund_tracking' AND column_name = 'nature_of_fund_id')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns
                        WHERE table_schema = 'fims' AND table_name = 'fund_tracking' AND column_name = 'is_supplemental') THEN
        RAISE EXCEPTION 'Run "93 - fund_tracking_add_is_supplemental.sql" first: it keeps the SUPPLEMENTAL marker before the Nature of Fund is dropped.';
    END IF;
END $$;

DROP INDEX IF EXISTS fims.idx_fund_tracking_nature_of_fund_id;

ALTER TABLE fims.fund_tracking
    DROP COLUMN IF EXISTS nature_of_fund_id;
