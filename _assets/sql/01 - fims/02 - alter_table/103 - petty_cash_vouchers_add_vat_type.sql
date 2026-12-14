-- ============================================================
-- ALTER: fims.petty_cash_vouchers
-- The PCV form now treats VAT the way the Disbursement Voucher form does: Inclusive / Exclusive / Non-VAT (statutory 12%),
-- with an optional Withholding VAT rate applied to the VAT tax base (vat_rate). vat_inclusive (boolean) can't tell Exclusive
-- from Non-VAT, so the type is kept in its own column; vat_inclusive stays in sync (TRUE only for 'inclusive').
-- total_vat_amount = the Withholding VAT amount (deducted for Inclusive / Non-VAT, added on top for Exclusive).
-- Safe to re-run.
-- ============================================================
ALTER TABLE fims.petty_cash_vouchers
    ADD COLUMN IF NOT EXISTS vat_type VARCHAR(10);

UPDATE fims.petty_cash_vouchers SET vat_type = CASE WHEN vat_inclusive THEN 'inclusive' ELSE 'none' END WHERE vat_type IS NULL;

COMMENT ON COLUMN fims.petty_cash_vouchers.vat_type IS 'inclusive | exclusive | none (Non-VAT) — see the DV form''s VAT row';
