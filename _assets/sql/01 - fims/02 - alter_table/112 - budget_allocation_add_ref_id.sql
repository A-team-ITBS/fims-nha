-- budget_allocation.ref_id — a reference to ANOTHER request (fims.budget_allocation) that this one is raised against.
-- Today it has exactly one meaning: a REGIONAL cash advance RFA's reference LAA — the release LAA (fims.cash_advance_releases) whose cash the region
-- is spending. It is set only on an RFA, by a regional user, from the form's "Reference LAA" dropdown; CashAdvanceService::checkRegionalReference()
-- is the rule for what it may point at (an LAA linked as a release of an Approved cash advance, confirmed by the region, of the same region, with enough
-- left). Such an RFA does not obligate the COB again (the release already did): on approval it writes office = 'region' earmark rows and
-- budget_line_items.region_obligation instead — BudgetLineItemService::regionObligate().
-- NULL for every other request. A second meaning needs its own rule in validateReferences(), not a reuse of this one without it.
ALTER TABLE fims.budget_allocation
    ADD COLUMN IF NOT EXISTS ref_id INTEGER REFERENCES fims.budget_allocation(allocation_id);

ALTER TABLE fims.budget_allocation DROP CONSTRAINT IF EXISTS chk_budget_allocation_ref_not_self;
ALTER TABLE fims.budget_allocation
    ADD CONSTRAINT chk_budget_allocation_ref_not_self CHECK (ref_id IS NULL OR ref_id <> allocation_id);

CREATE INDEX IF NOT EXISTS idx_budget_allocation_ref_id ON fims.budget_allocation (ref_id) WHERE ref_id IS NOT NULL;
COMMENT ON COLUMN fims.budget_allocation.ref_id IS 'The request this one is raised against: for a regional cash advance RFA, the release LAA it spends from. NULL otherwise.';
