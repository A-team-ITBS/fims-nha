-- The requesting office's own Request Date (RFA / LAA — budget-allocation-form.php, #request_date_section): the day
-- the request was made. Shown locked in the form (never typed) and used as the certificate's printed date before
-- the Budget Officer approves it (PrintPayloadService::forAllocation() — "89" adds budget_officer_processed_at,
-- which takes over once that approval happens).
--
-- Stamped once, by the database itself, at creation — DEFAULT CURRENT_DATE, the same convention created_at already
-- uses (DEFAULT CURRENT_TIMESTAMP) — and never accepted on an update: BudgetAllocationService::normalize() has no
-- "request_date" key in any of its writable field lists, so a client sending one has no effect. It stays fixed for
-- the life of the record.
ALTER TABLE fims.budget_allocation
    ADD COLUMN IF NOT EXISTS request_date DATE DEFAULT CURRENT_DATE;

COMMENT ON COLUMN fims.budget_allocation.request_date IS
    'The day this request was made (the requesting office''s own date); stamped once at creation, never updated afterward.';
