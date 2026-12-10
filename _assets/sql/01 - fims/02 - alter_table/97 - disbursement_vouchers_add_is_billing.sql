-- ============================================================================
-- fims.disbursement_vouchers — a "Project billing voucher" flag, ticked on the DV form.
--
-- The Administration Fee page ("Select Billing DVs", AdminFeeService::billingDvs()) lists the released DVs that pay a contractor's
-- progress billing on a project. It used to find them by their particulars containing the word "billing"; it now reads this flag:
--   is_billing   BOOLEAN NOT NULL DEFAULT FALSE   TRUE = a project billing voucher (the "Project billing voucher" checkbox on the DV form)
--
-- Backfilled here from the old rule: every DV whose particulars contain "billing" (any case) and that is not an Admin Fee DV itself
-- (admin_fee_id IS NULL) becomes is_billing = TRUE, so no billing drops off the Administration Fee page. Safe to re-run (only ever sets TRUE).
-- Run this BEFORE deploying the API that reads it (DisbursementVoucherService saves it, AdminFeeService::billingDvs() filters on it).
-- ============================================================================
ALTER TABLE fims.disbursement_vouchers
    ADD COLUMN IF NOT EXISTS is_billing BOOLEAN NOT NULL DEFAULT FALSE;

UPDATE fims.disbursement_vouchers
   SET is_billing = TRUE
 WHERE is_billing = FALSE
   AND admin_fee_id IS NULL
   AND particulars ILIKE '%billing%';

COMMENT ON COLUMN fims.disbursement_vouchers.is_billing IS
    'TRUE = a project billing voucher (contractor progress billing) — the "Project billing voucher" checkbox on the DV form; the Administration Fee page lists only these. Never TRUE on an Admin Fee DV.';

CREATE INDEX IF NOT EXISTS idx_disbursement_vouchers_is_billing ON fims.disbursement_vouchers (is_billing) WHERE is_billing;
