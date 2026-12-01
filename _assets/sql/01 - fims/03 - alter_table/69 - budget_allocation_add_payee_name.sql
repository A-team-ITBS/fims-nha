-- ============================================================
-- ALTER: fims.budget_allocation
-- Adds payee_name — a free-text Payee, alongside the existing vendor_id (fims.vendors) FK, for the
-- Budget Allocation form's own "Payee" field (app/pages/form/budget-allocation-form.php). Picking a
-- real Vendor from the dropdown still sets vendor_id (payee_name stays NULL); typing a name that
-- doesn't match any Vendor on file now saves AS-IS here instead of being rejected — vendor_id stays
-- NULL in that case. The two are mutually exclusive, same "FK pick XOR free-text type" shape as
-- BudgetAllocationService::TYPED_NAME_FIELDS already uses for program/sub_program/project.
-- Nullable: existing rows have none, and CBA (which has no Payee at all) always leaves both NULL.
-- ============================================================

ALTER TABLE fims.budget_allocation
    ADD COLUMN IF NOT EXISTS payee_name VARCHAR(255);

COMMENT ON COLUMN fims.budget_allocation.payee_name IS 'Free-text Payee name, mutually exclusive with vendor_id — set only when the typed name did not match an existing fims.vendors row.';
