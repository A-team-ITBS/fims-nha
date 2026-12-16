-- ============================================================
-- ALTER: fims.disbursement_vouchers
-- Adds bank_account_id — the bank account a COE DV draws its funds from (a COE RFA has no SARO, unlike CO,
-- whose bank comes from the SARO: fims.fund_tracking.bank_account_id). Picked on the DV form; FMD sees
-- the account's available (GL book) balance at review. NULL for CO / SARO-backed DVs.
-- Safe to re-run.
-- ============================================================

ALTER TABLE fims.disbursement_vouchers
    ADD COLUMN IF NOT EXISTS bank_account_id INTEGER;

COMMENT ON COLUMN fims.disbursement_vouchers.bank_account_id IS
    'fims.bank_accounts.bank_account_id — fund source of a COE DV (no SARO). NULL for CO/SARO-backed DVs.';
