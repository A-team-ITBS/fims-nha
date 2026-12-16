-- ============================================================================
-- Cash Flow line config — support a second "standard" layout in the same table.
-- The Detailed report uses layout='detailed' (Cash Inflows/Outflows groups); the
-- Consolidated and Condensed reports share layout='standard' (the flat section
-- lines + "Disbursements made for:" group, formerly CashFlowService::LINE_ITEMS).
-- Both are editable from the one "Cash Flow Line Setup" page via a Layout picker.
-- ============================================================================
ALTER TABLE fims.cash_flow_detailed_lines
    ADD COLUMN IF NOT EXISTS layout VARCHAR(20) NOT NULL DEFAULT 'detailed',   -- 'detailed' | 'standard'
    ADD COLUMN IF NOT EXISTS indent BOOLEAN     NOT NULL DEFAULT FALSE;         -- standard: line sits under "Disbursements made for:"

-- Standard lines have no Cash Inflows/Outflows grouping.
ALTER TABLE fims.cash_flow_detailed_lines ALTER COLUMN group_kind DROP NOT NULL;

-- Standard lines also use the gross one-side movements LINE_ITEMS had ('debit'/'credit').
ALTER TABLE fims.cash_flow_detailed_lines DROP CONSTRAINT IF EXISTS cash_flow_detailed_lines_mode_chk;
ALTER TABLE fims.cash_flow_detailed_lines
    ADD CONSTRAINT cash_flow_detailed_lines_mode_chk CHECK (mode IN ('net', 'none', 'debit', 'credit'));

ALTER TABLE fims.cash_flow_detailed_lines DROP CONSTRAINT IF EXISTS cash_flow_detailed_lines_layout_chk;
ALTER TABLE fims.cash_flow_detailed_lines
    ADD CONSTRAINT cash_flow_detailed_lines_layout_chk CHECK (layout IN ('detailed', 'standard', 'indirect'));  -- 'indirect' is added by 104; listed here so re-running 103 on a migrated DB doesn't fail

CREATE INDEX IF NOT EXISTS idx_cash_flow_detailed_lines_layout
    ON fims.cash_flow_detailed_lines (layout, section, group_kind, sort_order);
