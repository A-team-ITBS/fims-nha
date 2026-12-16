-- ============================================================================
-- A RELEASED Disbursement Voucher's own link back to the Cash In Bank Register
-- (CIBR) entry it was grouped into — see "60 - fims_cibr.sql" and
-- CibrService::create()/update()/delete(). Nullable: most DVs are never
-- added to a CIBR entry at all, and even a RELEASED one may sit unlinked
-- until a preparer groups it in. No hard FK (same "soft reference" precedent
-- as disbursement_vouchers.rfa_allocation_id) — CibrService enforces the
-- actual one-entry-at-a-time rule in the application layer.
-- ============================================================================

ALTER TABLE fims.disbursement_vouchers
ADD COLUMN IF NOT EXISTS cibr_id INTEGER;

COMMENT ON COLUMN fims.disbursement_vouchers.cibr_id IS 'The fims.cibr entry (if any) this RELEASED DV has been grouped into — set/cleared by CibrService, never by DisbursementVoucherService itself';

CREATE INDEX IF NOT EXISTS idx_disbursement_vouchers_cibr_id ON fims.disbursement_vouchers (cibr_id);
