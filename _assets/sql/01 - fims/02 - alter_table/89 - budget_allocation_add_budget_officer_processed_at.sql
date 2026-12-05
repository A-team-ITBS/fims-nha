-- The date the Budget Officer endorsed this request (the first review step, BudgetAllocationService::REVIEW_STEPS
-- STATUS_FOR_REVIEW / STATUS_RETURNED_TO_BUDGET_OFFICER) — set by process() on that specific approval, left alone by
-- every later step (Division Chief, Division Manager, Department Manager) and by a Return. If the Budget Officer
-- returns it and later re-endorses it, this is overwritten with the later time.
--
-- Printed as the certificate's date (CBA / RFA / LAA, PrintPayloadService::forAllocation()) in place of
-- created_at (the day the request was drafted, which can be well before anyone reviewed it) — falls back to
-- created_at for a request this column predates, or that hasn't reached the Budget Officer's approval yet.
ALTER TABLE fims.budget_allocation
    ADD COLUMN IF NOT EXISTS budget_officer_processed_at TIMESTAMP;

COMMENT ON COLUMN fims.budget_allocation.budget_officer_processed_at IS
    'When the Budget Officer (the first REVIEW_STEPS step) approved this request; null until then. Printed as the certificate date.';
