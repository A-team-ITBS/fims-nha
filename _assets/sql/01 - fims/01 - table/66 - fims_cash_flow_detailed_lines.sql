-- ============================================================================
-- Cash Flow — Detailed statement line configuration
-- Makes the "Detailed Statements of Cash Flow" layout data-driven: each printed
-- line (its section, Cash Inflows/Outflows group, optional sub-group header,
-- label, order and chart-of-accounts mapping) is a row here, so it can be added,
-- edited, reordered and deleted from the "Cash Flow Line Setup" page instead of
-- being hardcoded. See app/services/CashFlowDetailedLineService.php.
--
-- The table is seeded on first use from CashFlowService::detailedSpec() (the
-- original hardcoded layout), so a fresh install shows exactly the same Detailed
-- report until someone changes it. mode/normal/account_codes/prefixes mirror the
-- meta that CashFlowService::lineValue() reads for every line.
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.cash_flow_detailed_lines (
    id                 SERIAL PRIMARY KEY,
    section            VARCHAR(20)  NOT NULL,                 -- 'operating' | 'investing' | 'financing'
    group_kind         VARCHAR(10)  NOT NULL,                 -- 'inflow' | 'outflow' (Cash Inflows / Cash Outflows)
    subgroup           VARCHAR(200),                          -- optional sub-group header (e.g. 'Borrowed (Revert) from Trust Funds:')
    label              VARCHAR(300) NOT NULL,                 -- the printed line label
    sort_order         INT          NOT NULL DEFAULT 0,       -- global display order
    mode               VARCHAR(10)  NOT NULL DEFAULT 'none',  -- 'net' (pulls from the GL) | 'none' (prints 0, placeholder)
    normal             VARCHAR(10),                           -- 'debit' | 'credit' for mode 'net'
    account_codes      JSONB        NOT NULL DEFAULT '[]',    -- exact chart_of_accounts.account_code list
    prefixes           JSONB        NOT NULL DEFAULT '[]',    -- account_code prefixes (advanced), e.g. ["5-01"]
    exclude_prefixes   JSONB        NOT NULL DEFAULT '[]',    -- prefixes to subtract out of a prefix match
    exclude_title_like VARCHAR(100),                          -- drop matched accounts whose title contains this (e.g. 'Accumulated')
    is_active          BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at         TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at         TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CONSTRAINT cash_flow_detailed_lines_section_chk    CHECK (section IN ('operating', 'investing', 'financing')),
    CONSTRAINT cash_flow_detailed_lines_group_chk      CHECK (group_kind IN ('inflow', 'outflow')),
    CONSTRAINT cash_flow_detailed_lines_mode_chk       CHECK (mode IN ('net', 'none')),
    CONSTRAINT cash_flow_detailed_lines_normal_chk     CHECK (normal IS NULL OR normal IN ('debit', 'credit'))
);

CREATE INDEX IF NOT EXISTS idx_cash_flow_detailed_lines_order
    ON fims.cash_flow_detailed_lines (section, group_kind, sort_order);

COMMENT ON TABLE fims.cash_flow_detailed_lines IS
    'Data-driven line layout for the Detailed Statement of Cash Flows; seeded on first use from CashFlowService::detailedSpec().';
