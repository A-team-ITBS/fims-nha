-- ALTER: fims.chart_of_accounts
-- Marks which accounts are selectable for a Budget Proposal (budget request
-- line item) — not every posting-allowed account applies there. Defaults to
-- FALSE; the backfill flipping it to TRUE for the accounts highlighted in the source
-- chart-of-accounts spreadsheet now runs in
-- "04 - seed_data/42 - chart_of_accounts_backfill_for_budget_proposal.sql" instead — it matches
-- against account_code values that don't exist yet when this alter-phase file runs.
ALTER TABLE fims.chart_of_accounts
    ADD COLUMN IF NOT EXISTS for_budget_proposal BOOLEAN NOT NULL DEFAULT FALSE;
