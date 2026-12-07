-- Fund Allocation and Assignment of a SARO, a Trust Fund or an NDRRMC record (Part 2 of their registry forms): the projects the fund has been assigned to, and how much
-- of it each one gets. One row per project; a fund has one or more (none for one saved before this existed).
--   fund_tracking_id  -> fims.fund_tracking.id        (the SARO / Trust Fund / NDRRMC record; soft reference — fims.fund_tracking declares no FKs either)
--   project_code      -> fims.project.project_code     (soft reference, checked by FundTrackingAllocationService)
--   sub_program       the project's sub-program CODE at the time it was saved (a copy, like fims.fund_tracking.sub_program)
--   approved_budget   the project's Approved Amount on the COB for the SARO's fiscal year AS SEEN when this row was saved — a snapshot,
--                     so a submitted allocation can always be shown with the budget it was checked against.
--                     "Approved Amount" = budget_line_items.suggested_amount (what FMD suggested in the Budget Proposal), the COB's own
--                     approved_amount; not the revised amount (see CobService).
--   allocated_amount  what the SARO gives this project (typed by the user)
-- The rows are replaced as a set whenever the SARO is saved with its allocations (FundTrackingAllocationService::replace()).
-- A Trust Fund and an NDRRMC record use this same table (FundTrackingAllocationService works out which kind a row's fund is from its tracking type).
CREATE TABLE IF NOT EXISTS fims.fund_tracking_allocation (
    id SERIAL PRIMARY KEY,
    fund_tracking_id INT4 NOT NULL,
    project_code VARCHAR(64) NOT NULL,
    sub_program VARCHAR(225),
    approved_budget NUMERIC(18,2),
    allocated_amount NUMERIC(18,2) NOT NULL DEFAULT 0,
    sort_order INT4 NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_fund_tracking_allocation_fund_tracking_id ON fims.fund_tracking_allocation (fund_tracking_id);
CREATE INDEX IF NOT EXISTS idx_fund_tracking_allocation_project_code ON fims.fund_tracking_allocation (project_code);

COMMENT ON TABLE fims.fund_tracking_allocation IS 'The projects a SARO is assigned to (Fund Allocation and Assignment), with the amount each one gets';
COMMENT ON COLUMN fims.fund_tracking_allocation.approved_budget IS 'The project''s COB Approved Amount (budget_line_items.suggested_amount) for the SARO''s fiscal year, as seen when the row was saved';
