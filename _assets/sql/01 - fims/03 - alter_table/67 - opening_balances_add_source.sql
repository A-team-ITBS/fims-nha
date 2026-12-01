-- ============================================================================
-- fims.opening_balances.source — where an Opening Balance row came from.
--
--   MANUAL         typed in on the Opening Balance page (the default, and what every row
--                  that existed before this column is treated as).
--   CARRY_FORWARD  created automatically by Closing Balance when it closed the prior
--                  fiscal year (ClosingBalanceService::carryForwardToNextYear()).
--
-- Why: reversing a Closing Entry must undo ITS OWN carried-forward Opening Balance, but
-- must never delete one a user entered by hand. ClosingBalanceService::reverseClosingBalance()
-- used to delete every opening_balances row for the next year/book, whatever its origin;
-- it now removes only CARRY_FORWARD rows (OpeningBalanceService::deleteCarryForwardRows()).
--
-- Rows saved before this migration default to MANUAL, so they are never auto-deleted.
-- Idempotent: safe to run more than once.
-- ============================================================================
ALTER TABLE fims.opening_balances
    ADD COLUMN IF NOT EXISTS source VARCHAR(20) NOT NULL DEFAULT 'MANUAL';

ALTER TABLE fims.opening_balances DROP CONSTRAINT IF EXISTS chk_opening_balances_source;
ALTER TABLE fims.opening_balances
    ADD CONSTRAINT chk_opening_balances_source CHECK (source IN ('MANUAL', 'CARRY_FORWARD'));

COMMENT ON COLUMN fims.opening_balances.source IS 'MANUAL (typed on the Opening Balance page) | CARRY_FORWARD (auto-created when the prior year was closed; removed again if that Closing Entry is reversed).';
