-- ============================================================================
-- Flag Depreciation & Amortization EXPENSE accounts as non-cash expenses.
-- CashFlowService (Indirect method, "Add: Depreciation & Amortization") adds these
-- back to Net Income. Only the P&L expense objects under 5-05-01 (Depreciation) and
-- 5-05-02 (Amortization) are flagged — NOT the 1-06.. "Accumulated Depreciation"
-- contra-asset accounts. See fims.chart_of_accounts.is_non_cash_expense (alter 91).
-- ============================================================================
UPDATE fims.chart_of_accounts
   SET is_non_cash_expense = TRUE
 WHERE account_type = 'Expense'
   AND (account_code LIKE '5-05-01%' OR account_code LIKE '5-05-02%');
