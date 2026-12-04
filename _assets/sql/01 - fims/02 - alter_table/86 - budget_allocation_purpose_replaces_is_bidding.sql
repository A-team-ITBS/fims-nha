-- ============================================================
-- ALTER: fims.budget_allocation — purpose replaces is_bidding
-- is_bidding BOOLEAN only ever meant "true = Bidding Purpose, false = Others" — a meaning no column name or
-- type told you, only readable by finding the Memo Request form's Purpose dropdown. purpose VARCHAR(100)
-- stores that same choice as its own label (e.g. 'Bidding Purpose', 'Others') instead, free text so a future
-- purpose option needs no column/type change. BudgetAllocationService, PrintPayloadService, CbaPrintService
-- and the Memo Request form/list no longer read or write is_bidding.
--
-- THIS DELETES THE DATA in is_bidding: existing rows are not backfilled into purpose (left NULL) — the two
-- columns don't share a value space (boolean vs. free text) worth guessing a mapping for.
-- Idempotent: safe to run any number of times (a database that never had is_bidding, or already has purpose,
-- is left alone).
-- ============================================================

ALTER TABLE fims.budget_allocation
    DROP COLUMN IF EXISTS is_bidding;

ALTER TABLE fims.budget_allocation
    ADD COLUMN IF NOT EXISTS purpose VARCHAR(100);

COMMENT ON COLUMN fims.budget_allocation.purpose IS 'The Memo Request form''s Purpose selection (e.g. ''Bidding Purpose'', ''Others''), stored as its own label. Replaces is_bidding BOOLEAN.';
