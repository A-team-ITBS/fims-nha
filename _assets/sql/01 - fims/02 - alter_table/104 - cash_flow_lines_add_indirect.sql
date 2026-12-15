-- ============================================================================
-- Cash Flow line config — support the editable Indirect reconciliation layout.
-- layout='indirect' rows are the "Net Income to Operating Cash Flow" reconciliation:
--   reco_source  = how each row's figure is computed
--                  'net_income'      the base surplus (revenue - expenses)
--                  'non_cash'        add-back of non-cash-expense accounts (Depreciation)
--                  'working_capital' the change in current receivables/inventory/payables
--                  'accounts'        a custom movement over mapped account_codes/prefixes
--                  'none'            placeholder (0)
--   reco_op      = 'add' | 'subtract' — how the row combines into operating cash flow
-- ============================================================================
ALTER TABLE fims.cash_flow_detailed_lines
    ADD COLUMN IF NOT EXISTS reco_source VARCHAR(20),
    ADD COLUMN IF NOT EXISTS reco_op     VARCHAR(10);

ALTER TABLE fims.cash_flow_detailed_lines DROP CONSTRAINT IF EXISTS cash_flow_detailed_lines_layout_chk;
ALTER TABLE fims.cash_flow_detailed_lines
    ADD CONSTRAINT cash_flow_detailed_lines_layout_chk CHECK (layout IN ('detailed', 'standard', 'indirect'));

ALTER TABLE fims.cash_flow_detailed_lines DROP CONSTRAINT IF EXISTS cash_flow_detailed_lines_reco_source_chk;
ALTER TABLE fims.cash_flow_detailed_lines
    ADD CONSTRAINT cash_flow_detailed_lines_reco_source_chk
    CHECK (reco_source IS NULL OR reco_source IN ('net_income', 'non_cash', 'working_capital', 'accounts', 'none'));

ALTER TABLE fims.cash_flow_detailed_lines DROP CONSTRAINT IF EXISTS cash_flow_detailed_lines_reco_op_chk;
ALTER TABLE fims.cash_flow_detailed_lines
    ADD CONSTRAINT cash_flow_detailed_lines_reco_op_chk
    CHECK (reco_op IS NULL OR reco_op IN ('add', 'subtract'));
