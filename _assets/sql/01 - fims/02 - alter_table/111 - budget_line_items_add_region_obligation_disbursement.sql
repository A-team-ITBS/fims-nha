-- What a REGION has used of a budget line, beside `obligation` (what the main office has obligated). A Regional Operating Cash Advance is obligated
-- and disbursed at the MAIN office when its LAA is approved and its DV released (budget_line_items.obligation, the BUR's Utilization / Payment); the
-- region then spends that cash through its own RFA/LAA and DV, which must NOT charge the budget a second time:
--   region_obligation   = what the region's own RFA/LAAs (budget_line_item_earmark rows with office = 'region') have committed against the line;
--   region_disbursement = what has actually been paid on those (their DVs Released).
-- Neither is part of `available_amount` (BudgetLineBalanceSql) — they only show how much of the cash advance's obligation the region has used.
-- Written ONLY by BudgetLineItemService::regionObligate() / regionReverse() / regionDisburse() / regionReverseDisbursement(), under the line's row lock;
-- BudgetLineItemService::reconcileRegionColumns() recomputes both from their sources and lists any line that has drifted.
ALTER TABLE fims.budget_line_items
    ADD COLUMN IF NOT EXISTS region_obligation   NUMERIC(18,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS region_disbursement NUMERIC(18,2) NOT NULL DEFAULT 0;

ALTER TABLE fims.budget_line_items DROP CONSTRAINT IF EXISTS chk_budget_line_items_region_amounts;
ALTER TABLE fims.budget_line_items
    ADD CONSTRAINT chk_budget_line_items_region_amounts CHECK (region_obligation >= 0 AND region_disbursement >= 0);

COMMENT ON COLUMN fims.budget_line_items.region_obligation IS 'Committed by regional cash advance RFA/LAAs (earmark rows with office = region) — not part of available_amount';
COMMENT ON COLUMN fims.budget_line_items.region_disbursement IS 'Paid on regional cash advance RFA/LAAs (their DVs Released) — not part of available_amount';
