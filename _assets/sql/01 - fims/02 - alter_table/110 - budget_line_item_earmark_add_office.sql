-- Which office an earmark row belongs to: 'main' (the main office's CBA/CFA reservations and the RFA/LAA draws against them — everything that
-- existed before this column) or 'region' (a Regional Operating Cash Advance's own RFA/LAA, raised by the region against cash the main office
-- has ALREADY obligated and released — see CashAdvanceService / BudgetLineItemService::regionObligate()).
--
-- A 'region' row uses the same statuses as a main one, so every reader that sums 'converted' / 'active' rows for the main office's balances
-- (the COB, BUR, FAR, Status of Fund, the DV line balance, the RFA/LAA monitoring) filters `office = 'main'`; otherwise a region's spending
-- would be counted a second time on top of the release that already obligated it. A new reader of this table MUST do the same.
ALTER TABLE fims.budget_line_item_earmark
    ADD COLUMN IF NOT EXISTS office VARCHAR(10) NOT NULL DEFAULT 'main';

ALTER TABLE fims.budget_line_item_earmark
    DROP CONSTRAINT IF EXISTS chk_budget_line_item_earmark_office;
ALTER TABLE fims.budget_line_item_earmark
    ADD CONSTRAINT chk_budget_line_item_earmark_office CHECK (office IN ('main', 'region'));

COMMENT ON COLUMN fims.budget_line_item_earmark.office IS 'main = the main office''s reservation / draw (default, all existing rows); region = a regional cash advance utilization RFA/LAA — never part of the main office''s committed / reserved amounts';

CREATE INDEX IF NOT EXISTS idx_budget_line_item_earmark_office ON fims.budget_line_item_earmark (office) WHERE office <> 'main';
