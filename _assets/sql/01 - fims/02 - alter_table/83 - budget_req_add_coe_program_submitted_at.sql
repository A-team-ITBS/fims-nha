-- ============================================================
-- ALTER: fims.budget_req — add coe_submitted_at, program_submitted_at
-- One shared header per (fiscal_yr, rc_id) can carry a region-filed COE side (headless
-- budget_line_items) and an FMD-filed CO/Program side (budget_req_program + its line items)
-- at once — see migration 45. Both used to be gated by the ONE status_id: once either side
-- pushed the header past Draft/Returned, BudgetReqService::addProgram()/addCoeRequest() both
-- refused ANY further addition, even on the side that had nothing in it yet (e.g. a region
-- submits its COE for review and FMD can no longer even start a CO Program for that same
-- region/fiscal year, although a CO Program has nothing to do with the COE review).
--
-- These two columns let each side's own lock live independently of the shared status_id:
--   coe_submitted_at     — stamped once the COE side has been submitted into review
--   program_submitted_at — stamped once the CO/Program side has been submitted into review
-- addCoeRequest()/addProgram() now check their own column instead of the header's overall
-- status_name. Cleared back to NULL by returnRequest() whenever the WHOLE header bounces back
-- to the originating office ("Returned") — that reopens both sides for a fresh edit/resubmit
-- cycle, same as today's Draft/Returned editing rules.
--
-- Also: BudgetReqService::submitForReview() no longer sends a CO-only submission straight to
-- "For Endorsement" — a CO Program now goes through "For Review" too, same chain as COE, so
-- nothing skips the Budget Officer's own review step. See submitForReview()'s own doc comment.
--
-- Idempotent: safe to run any number of times.
-- ============================================================
ALTER TABLE fims.budget_req
    ADD COLUMN IF NOT EXISTS coe_submitted_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS program_submitted_at TIMESTAMPTZ;

COMMENT ON COLUMN fims.budget_req.coe_submitted_at IS
    'When the COE side of this header was submitted into review. NULL = not yet submitted (new COE line items may still be added). Cleared when the header is fully Returned to the originating office.';
COMMENT ON COLUMN fims.budget_req.program_submitted_at IS
    'When the CO/Program side of this header was submitted into review. NULL = not yet submitted (new Programs may still be added). Cleared when the header is fully Returned to the originating office.';
