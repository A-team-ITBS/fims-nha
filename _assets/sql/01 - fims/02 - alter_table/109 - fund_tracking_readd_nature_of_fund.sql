-- ============================================================================
-- fims.fund_tracking — put the Nature of Fund (nature_of_fund_id) BACK.
--
-- "94 - fund_tracking_drop_nature_of_fund.sql" dropped the column on 12-08; the Funding Registry's SARO form and register list it again (12-21), so the column is
-- re-added here, as it was: nature_of_fund_id INT4 -> fims.nature_of_fund.nature_of_fund_id (soft reference, no FOREIGN KEY, like the file's other lookups), optional.
--
-- WHAT COMES BACK AND WHAT DOES NOT
--   * The values 94 threw away are gone for good: every record starts with NO nature of fund and the SARO form sets it again.
--   * The one exception is the Supplemental funds. Their nature was SUPPLEMENTAL (that is what "93 - fund_tracking_add_is_supplemental.sql" turned into the
--     is_supplemental flag), so every record that has is_supplemental = TRUE and no nature yet gets the SUPPLEMENTAL one back (when that lookup row exists).
--   * is_supplemental STAYS — it is still what the Supplemental page lists and the registries leave out. The Nature of Fund is a plain label beside it.
--
-- Run it BEFORE deploying the API that reads it — baseSelect() selects the column, so until it exists EVERY fund_tracking read fails.
-- Needs "01 - table/27" (fims.nature_of_fund; the backfill is skipped without it). Safe to re-run (it only ever fills a NULL).
-- ============================================================================
ALTER TABLE fims.fund_tracking
    ADD COLUMN IF NOT EXISTS nature_of_fund_id INT4;

CREATE INDEX IF NOT EXISTS idx_fund_tracking_nature_of_fund_id ON fims.fund_tracking (nature_of_fund_id);

DO $$
BEGIN
    IF to_regclass('fims.nature_of_fund') IS NOT NULL THEN
        UPDATE fims.fund_tracking
           SET nature_of_fund_id = (SELECT nature_of_fund_id FROM fims.nature_of_fund WHERE UPPER(TRIM(name)) = 'SUPPLEMENTAL' ORDER BY nature_of_fund_id LIMIT 1)
         WHERE is_supplemental = TRUE
           AND nature_of_fund_id IS NULL;
    END IF;
END $$;

COMMENT ON COLUMN fims.fund_tracking.nature_of_fund_id IS
    'Nature of Fund (fims.nature_of_fund: Insertions, Equity, GAAAO, Unprogrammed, SUPPLEMENTAL) — optional; a SARO''s on the Funding Registry. A Supplemental fund is marked by is_supplemental, not by this.';
