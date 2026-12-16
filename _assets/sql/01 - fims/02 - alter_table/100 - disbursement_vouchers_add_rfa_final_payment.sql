-- ============================================================
-- ALTER: fims.disbursement_vouchers
-- Adds rfa_final_payment JSONB (default '{}') — per RFA selected on this DV
-- (fims.disbursement_vouchers.rfa_allocation_ids), whether THIS DV is the final payment against it:
-- { "<rfa allocation_id>": true|false, ... }. Keys are a subset of rfa_allocation_ids; an RFA not present
-- in the map is treated as not-final (the same as explicit false) — see DisbursementVoucherService's own
-- validation, which only ever accepts keys that are also in rfa_allocation_ids.
--
-- Once THIS DV reaches its terminal RELEASED status, every RFA flagged true here is marked Fully Utilized
-- the same way a CBA is (fims.budget_allocation.is_fully_utilized — "97 - budget_allocation_add_is_fully_
-- utilized.sql" — extended here from CBA-only to RFA too): whatever that RFA was approved for but never
-- actually disbursed (its ceiling less every non-cancelled DV's net_amount against it, DisbursementVoucher
-- Service::priorPaymentsForRfa()'s own figure) is released back to the COB line's available balance
-- (BudgetLineItemService::releaseUnusedRfaRemainder()) and the RFA's own SARO charge, if it has one
-- (BudgetAllocationService::syncSaroLedger()/markRfaFullyUtilized()) — mirroring the CBA feature exactly,
-- just system-triggered by this DV reaching Released instead of an FMD officer's own manual click.
-- A DV with multiple RFAs can mark some final and others not — a partial payment against one RFA on the
-- same voucher that finalizes another.
-- Safe to re-run.
-- ============================================================

ALTER TABLE fims.disbursement_vouchers
    ADD COLUMN IF NOT EXISTS rfa_final_payment JSONB NOT NULL DEFAULT '{}'::jsonb;

COMMENT ON COLUMN fims.disbursement_vouchers.rfa_final_payment IS
    'Per RFA on this DV (rfa_allocation_ids), whether THIS DV is the final payment against it: {"<allocation_id>": true|false}. On this DV reaching RELEASED, every RFA flagged true is marked Fully Utilized (is_fully_utilized) — its unused ceiling released back to the COB and its SARO.';
