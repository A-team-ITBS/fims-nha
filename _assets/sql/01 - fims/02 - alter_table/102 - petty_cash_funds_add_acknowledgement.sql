-- ============================================================
-- ALTER: fims.petty_cash_funds
-- Custodian acknowledgement of the fund's funding. A fund is "funded" once the Disbursement Voucher raised against its
-- RFA (petty_cash_funds.allocation_id) is RELEASED; the custodian then acknowledges having received that money, and
-- only after that can Petty Cash Vouchers be recorded against it (PettyCashVoucherService::create()).
--
-- The acknowledgement itself is a row in fims.status_change_log (status_for = 'petty_cash_fund', status = 'ACKNOWLEDGED'):
-- its changed_at / changed_by / remarks are the when / who / note. Only what that log can't say is kept here:
--   acknowledged_amount   the amount confirmed received (the funding DV's net amount)
--   acknowledged_dv_id    the released DV that funded it
-- Safe to re-run.
-- ============================================================
ALTER TABLE fims.petty_cash_funds
    ADD COLUMN IF NOT EXISTS acknowledged_amount NUMERIC(18,2),
    ADD COLUMN IF NOT EXISTS acknowledged_dv_id INTEGER;

-- Only if an earlier version of this script already added them (the log replaces them):
ALTER TABLE fims.petty_cash_funds
    DROP COLUMN IF EXISTS acknowledged_at,
    DROP COLUMN IF EXISTS acknowledged_by,
    DROP COLUMN IF EXISTS acknowledgement_remarks;
