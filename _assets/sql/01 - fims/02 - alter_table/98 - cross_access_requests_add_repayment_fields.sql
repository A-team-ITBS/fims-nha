-- The Request Movement modal (cross-access-and-reversion-page.php's "This is a temporary /
-- repayable transfer" checkbox + Repayment Due Date) was always shown for CROSS_ACCESS/
-- INTER_ACCOUNT, but cross_access_requests had no column to store either value — so a request
-- submitted with these filled in silently lost them, and the FTLA generateMovementFtla() later
-- created never got flagged is_temporary/repayment_due_date either, meaning Reversion Monitoring
-- never picked it up. Mirrors fims.fund_transfers' own is_temporary/repayment_due_date columns.
ALTER TABLE fims.cross_access_requests
    ADD COLUMN IF NOT EXISTS is_temporary boolean NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS repayment_due_date date;
