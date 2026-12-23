-- ============================================================================
-- fims.fund_adjustment: a fourth adjustment_type, TRANSFER — Fund Transfer, SARO to SARO.
--
-- A transfer moves `amount` from a project of one SARO (fund_tracking_id, line_role FROM) to a project of ANOTHER SARO (to_fund_tracking_id, line_role TO). When it is approved
-- (FundAdjustmentService) the first SARO's authority goes down and the second's goes up by that amount — two AUTHORITY rows in fims.saro_transaction ("02 - alter_table/90") — and the
-- two projects' fund assignments follow. It goes through the same Draft -> For Approval -> Approved | Returned flow as the other fund adjustments and is numbered TRF-<year>-<nnnn>.
--
--   * to_fund_tracking_id  the SARO the funds go TO (soft reference, like fund_tracking_id — fims.fund_tracking declares no keys and is soft-deleted). NULL for every other type.
--   * chk_fund_adjustment_type      widened to allow 'TRANSFER'
--   * chk_fund_adjustment_transfer_to   a TRANSFER has a to_fund_tracking_id different from fund_tracking_id; any other type has none
--
-- A fresh database gets all of this from "01 - table/62" itself; this file brings an existing one up to date. Idempotent: safe to run any number of times.
-- Run it BEFORE deploying the API that serves the Fund Transfer tab — that code reads the new column.
-- ============================================================================

DO $$
BEGIN
    IF to_regclass('fims.fund_adjustment') IS NOT NULL THEN
        ALTER TABLE fims.fund_adjustment ADD COLUMN IF NOT EXISTS to_fund_tracking_id INTEGER;

        ALTER TABLE fims.fund_adjustment DROP CONSTRAINT IF EXISTS chk_fund_adjustment_type;
        ALTER TABLE fims.fund_adjustment
            ADD CONSTRAINT chk_fund_adjustment_type CHECK (adjustment_type IN ('REALIGNMENT', 'INCREASE', 'REDUCTION', 'TRANSFER'));

        ALTER TABLE fims.fund_adjustment DROP CONSTRAINT IF EXISTS chk_fund_adjustment_transfer_to;
        ALTER TABLE fims.fund_adjustment
            ADD CONSTRAINT chk_fund_adjustment_transfer_to CHECK (
                (adjustment_type = 'TRANSFER' AND to_fund_tracking_id IS NOT NULL AND to_fund_tracking_id <> fund_tracking_id)
                OR (adjustment_type <> 'TRANSFER' AND to_fund_tracking_id IS NULL));

        CREATE INDEX IF NOT EXISTS idx_fund_adjustment_to_fund_tracking_id ON fims.fund_adjustment (to_fund_tracking_id);

        COMMENT ON COLUMN fims.fund_adjustment.to_fund_tracking_id IS 'TRANSFER only: fims.fund_tracking.id of the SARO the funds go TO (fund_tracking_id is the SARO they leave). NULL for every other type (soft reference, no FK).';
        COMMENT ON COLUMN fims.fund_adjustment.adjustment_type IS 'REALIGNMENT (from project -> to project), INCREASE or REDUCTION of the funding authority (one project), or TRANSFER (a SARO''s funds moved to another SARO).';
    END IF;
END $$;
