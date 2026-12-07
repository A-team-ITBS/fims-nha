-- The RFA a petty cash fund was established by.
--
-- "Create RFA" on the registry (app/pages/pcf-page.php) used to be a convenience shortcut and nothing
-- more: it opened the RFA/LAA Memo Request form pre-filled, and the saved fims.budget_allocation row had
-- no idea which fund it came from. This is the missing half — the fund now points at that RFA, so the
-- registry can show its reference, and the action becomes "View RFA" once one exists instead of silently
-- offering to raise a second.
--
-- ONE RFA, not a history: a fund is ESTABLISHED once, and this is that establishment's RFA. Replenishment
-- is a separate RFA each time, so when that side of the module is built it wants its own table
-- (petty_cash_fund_replenishments or similar) keyed back to this fund — not more columns here.
--
-- ON DELETE SET NULL, not CASCADE: deleting the RFA must not delete the fund. A fund whose RFA is gone is
-- simply a fund with no RFA again, which is exactly the state it was established in.
ALTER TABLE fims.petty_cash_funds
    ADD COLUMN IF NOT EXISTS allocation_id INTEGER
        REFERENCES fims.budget_allocation(allocation_id) ON DELETE SET NULL;

COMMENT ON COLUMN fims.petty_cash_funds.allocation_id IS
    'The RFA (fims.budget_allocation) this fund was established by; NULL until one is raised from the registry';

CREATE INDEX IF NOT EXISTS idx_petty_cash_funds_allocation_id ON fims.petty_cash_funds (allocation_id);
