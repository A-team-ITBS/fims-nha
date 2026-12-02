-- ============================================================================
-- ALTER: fims.budget_allocation — the SARO an RFA is charged to
--
-- The RFA form (Memo Request → RFA / LAA) has a SARO field: the SARO whose release funds the request. It is saved here:
--   fund_tracking_id  INTEGER NULL  — fims.fund_tracking.id of that SARO (a record whose tracking type is SARO). NULL = no SARO picked
--                                     (optional on the form, and every request made before this column has none).
--
-- What reads it:
--   * the printed RFA — its "C. Funding Source" block prints the SARO's number and date (RfaPrintService, PrintPayloadService);
--   * Status of Funds — a SARO's statement lists the RFAs connected to it exactly, instead of guessing them from the SARO's Sub-Program
--     (StatusOfFundService::loadObligations()).
--
-- Soft link, like budget_allocation.dv_id ("23") and budget_revision.supp_fund_tracking_id ("62"): fund_tracking declares no keys and is soft-deleted, so
-- a hard FK would only get in the way. BudgetAllocationService checks that the SARO exists, is live and is a SARO, and that the request is an RFA.
--
-- Idempotent (IF NOT EXISTS): safe to run any number of times, on any environment. No backfill: an RFA made before this has no SARO to carry over.
-- ============================================================================

ALTER TABLE fims.budget_allocation
    ADD COLUMN IF NOT EXISTS fund_tracking_id INTEGER;

COMMENT ON COLUMN fims.budget_allocation.fund_tracking_id IS 'RFA only: fims.fund_tracking.id of the SARO the RFA is charged to (picked on the RFA form; optional). Printed in the RFA''s Funding Source block and read by Status of Funds. Soft reference, no FK — checked by BudgetAllocationService. NULL = none.';

CREATE INDEX IF NOT EXISTS idx_budget_allocation_fund_tracking_id
    ON fims.budget_allocation (fund_tracking_id) WHERE fund_tracking_id IS NOT NULL;
