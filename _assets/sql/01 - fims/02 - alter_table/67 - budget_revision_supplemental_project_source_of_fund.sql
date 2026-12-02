-- ============================================================
-- ALTER: fims.budget_revision_supplemental_project
-- The project card of a SUPPLEMENTAL budget request follows the Budget Request form's again: that card gained two fields —
--   source_of_fund      the project's Source of Fund, a fixed short list (BEGINNING BALANCE / NEW FUNDS / ACCOUNTS PAYABLE), plain text — required on the form
--   program_source_id   the project's "Program Source" (fims.program_source, a flat list of specific named source programs / projects) — optional
-- (see "03 - alter_table/65 - budget_line_items_add_source_of_fund.sql" and "66 - budget_line_items_add_program_source_id.sql", which add the same two columns
-- to fims.budget_line_items). They are kept here while the request is Saved / Submitted and copied to the budget line BudgetRevisionService::approveSupplemental()
-- creates for the project.
--
-- Both are nullable: requests filed before this file have neither, and the API only REQUIRES a Source of Fund when a request is filed or edited, so a request that
-- was already Submitted can still be approved. No FK on program_source_id — same convention as the other pickers of this table (type_of_fund_id, component_id,
-- sub_component_id): the API checks that the program source exists.
--
-- Idempotent (IF NOT EXISTS): safe to run any number of times, on any environment.
-- ============================================================

ALTER TABLE fims.budget_revision_supplemental_project
    ADD COLUMN IF NOT EXISTS source_of_fund    VARCHAR(50),
    ADD COLUMN IF NOT EXISTS program_source_id INTEGER;

COMMENT ON COLUMN fims.budget_revision_supplemental_project.source_of_fund IS 'Source of Fund — fixed list (BEGINNING BALANCE / NEW FUNDS / ACCOUNTS PAYABLE), plain text. Required when the request is filed / edited; copied to the budget line created on approval. NULL on requests filed before this column existed.';
COMMENT ON COLUMN fims.budget_revision_supplemental_project.program_source_id IS 'fims.program_source.program_source_id (optional) — copied to the budget line created on approval. Soft reference, checked by the API.';
