-- Add is_non_cash_expense flag to identify depreciation, amortization, and other non-cash expense accounts
-- Used by CashFlowService for indirect method reconciliation

ALTER TABLE fims.chart_of_accounts
ADD COLUMN IF NOT EXISTS is_non_cash_expense BOOLEAN DEFAULT FALSE;

-- Flag depreciation and amortization accounts (NGAS naming convention)
UPDATE fims.chart_of_accounts
SET is_non_cash_expense = TRUE
WHERE account_title ILIKE '%Accumulated Depreciation%'
   OR account_title ILIKE '%Allowance for%'
   OR account_title ILIKE '%Amortization%'
   OR account_title ILIKE '%Deferred Tax%';

-- Add index for performance
CREATE INDEX IF NOT EXISTS idx_chart_of_accounts_non_cash_expense
ON fims.chart_of_accounts(is_non_cash_expense)
WHERE is_non_cash_expense = TRUE;
