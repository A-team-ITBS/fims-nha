-- Regional Operating Cash Advance — Requests for Release of Cash (fims.cash_advance_releases).
-- A cash advance AUTHORITY (fims.cash_advances) is released to the region in cycles (bi-monthly, monthly, ...), so one
-- authority has MANY release requests. Each one is a "Request for Release of Cash": an LAA raised in the
-- RFA/LAA module (fims.budget_allocation, allocation_type = 'LAA'), opened from the Cash Advance page's
-- "Release Requests" tab. This table is only the LINK between the two — the LAA itself (amount, COB lines, supporting
-- documents, approval) stays where it was raised.
--
-- An LAA belongs to at most ONE authority (allocation_id is UNIQUE). CashAdvanceService::linkRelease() checks that the
-- authority is Approved, that the allocation is an LAA, and that its total requested amount does not pass the authority's
-- authorized amount per cycle.
CREATE SCHEMA IF NOT EXISTS fims;

CREATE TABLE IF NOT EXISTS fims.cash_advance_releases (
    cash_advance_release_id SERIAL PRIMARY KEY,
    cash_advance_id         INTEGER NOT NULL REFERENCES fims.cash_advances(cash_advance_id),
    allocation_id           INTEGER NOT NULL UNIQUE REFERENCES fims.budget_allocation(allocation_id),
    created_by              INTEGER,
    created_at              TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_cash_advance_releases_ca ON fims.cash_advance_releases (cash_advance_id);

COMMENT ON TABLE fims.cash_advance_releases IS 'Links a cash advance authority to each LAA (Request for Release of Cash) raised against it';
