-- ============================================================================
-- Bank Reconciliation -> month RANGE.
--
-- A reconciliation used to cover exactly one month (period_year/period_month).
-- It can now cover a From-To range of months: period_year/period_month remain
-- the END ("To") month, so the unique key (bank_account_id, period_year,
-- period_month) and as_of_date (= last day of the To month) are unchanged, and
-- period_start is the first day of the FROM month. NULL (every record saved
-- before this change) means a single month: the start of the To month.
-- ============================================================================
ALTER TABLE fims.bank_reconciliations
    ADD COLUMN IF NOT EXISTS period_start DATE;
