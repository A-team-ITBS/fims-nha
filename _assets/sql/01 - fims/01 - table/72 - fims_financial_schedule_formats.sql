-- Financial Schedule Formats (app/pages/financial-schedules-page.php, app/services/FinancialScheduleService.php) —
-- lets ANY account code define its own custom "Schedule of ..." report layout from an admin page
-- (Financial Schedule Format Setup) instead of a hardcoded JS/PHP branch per account the way the
-- Work-in-Process / Merchandise Inventory / Investment Property layouts are today (those three are
-- left as-is; an account with no row here still falls back to them, or to the generic default).
--
-- source_type decides where the rows come from:
--   'gl'       — computed live from fims.general_ledger, responsibility-center + project grouping
--                (the existing default FinancialScheduleService logic; a format row here only
--                overrides presentation — title/columns/footnote/signature block).
--   'registry' — computed live from a built-in officer-registry table (fims.accountable_officers /
--                fims.petty_cash_* for Petty Cash, fims.collecting_officers / fims.collection_reports
--                for Collecting Officers) — see registry_kind. Grouped by responsibility center with
--                one row per officer, since these custodians have no project dimension.
--   'manual'   — rows typed in on the Financial Schedule Manual Entries page, stored in
--                fims.financial_schedule_entries — for accounts with no live source table at all
--                (e.g. Loans Receivable-LGU, its Allowance for Impairment, Due from NGO/CSO), which
--                today exist only as offline Excel working papers.
CREATE SCHEMA IF NOT EXISTS fims;

CREATE TABLE IF NOT EXISTS fims.financial_schedule_formats (
    format_id            SERIAL PRIMARY KEY,
    account_code         VARCHAR(30)   NOT NULL UNIQUE REFERENCES fims.chart_of_accounts(account_code),
    format_name          VARCHAR(150)  NOT NULL,
    group_dimension      VARCHAR(20)   NOT NULL DEFAULT 'category'
                          CHECK (group_dimension IN ('rc_project', 'rc_officer', 'category', 'flat', 'bank_monthly')),
    -- ordered column definitions: [{"key":"particulars","label":"PARTICULARS","type":"text"}, ...]
    -- type is one of: text | date | money | aging (aging = CURRENT/LONG TERM/DORMANT sub-columns in one field)
    columns              JSONB         NOT NULL DEFAULT '[]',
    has_sections         BOOLEAN       NOT NULL DEFAULT FALSE,
    -- e.g. [{"key":"advances","label":"01 - ADVANCES"},{"key":"receivables","label":"02 - RECEIVABLES"}]
    section_labels       JSONB         NOT NULL DEFAULT '[]',
    title_template       VARCHAR(255),
    -- the caption on the schedule's single final total row (e.g. "ACCUMULATED SURPLUS (DEFICIT) - MAIN
    -- OFFICE"); defaults to "GRAND TOTAL". Every group/section subtotal above it is always printed bare
    -- (no caption), matching the reference working papers this format system replaces.
    grand_total_label    VARCHAR(255),
    -- for 'gl'/'registry' sources only: which side of a posting counts as a positive balance on this
    -- schedule — 'debit' (assets, the default — a cash/receivable/advance account) or 'credit' (liabilities
    -- like Accounts Payable, where a normal payable balance is a credit and should still print as a
    -- positive "amount owed", not a negative number).
    normal_side           VARCHAR(10)   DEFAULT 'debit' CHECK (normal_side IN ('debit', 'credit')),
    show_signature_block BOOLEAN       NOT NULL DEFAULT FALSE,
    source_type          VARCHAR(10)   NOT NULL DEFAULT 'manual' CHECK (source_type IN ('gl', 'registry', 'manual')),
    -- which built-in registry computation to run when source_type = 'registry': 'petty_cash' | 'collecting_officer'
    registry_kind        VARCHAR(30)   CHECK (registry_kind IN ('petty_cash', 'collecting_officer')),
    footnote             TEXT,
    active               BOOLEAN       NOT NULL DEFAULT TRUE,
    created_by           INTEGER,
    created_at           TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP
);

COMMENT ON TABLE fims.financial_schedule_formats IS 'Per-account custom layout for the Financial Schedules report; an account with a row here is rendered generically from this definition instead of a hardcoded branch.';

CREATE INDEX IF NOT EXISTS idx_fsf_account_code ON fims.financial_schedule_formats (account_code);
CREATE INDEX IF NOT EXISTS idx_fsf_active        ON fims.financial_schedule_formats (active);

-- Manually maintained rows for source_type = 'manual' formats — one snapshot per (account, as-of date),
-- since these working papers are prepared periodically (e.g. quarterly), not derived from live postings.
CREATE TABLE IF NOT EXISTS fims.financial_schedule_entries (
    entry_id      SERIAL PRIMARY KEY,
    account_code  VARCHAR(30)   NOT NULL REFERENCES fims.chart_of_accounts(account_code),
    as_of_date    DATE          NOT NULL,
    -- matches one of financial_schedule_formats.section_labels[].key when has_sections is true; NULL otherwise
    section_key   VARCHAR(50),
    -- the bold group header a row falls under (a program name, a region, ...) — mirrors the sector
    -- grouping of the GL-based schedules
    group_label   VARCHAR(255)  NOT NULL DEFAULT '',
    -- an optional 3rd nesting level under group_label (e.g. a category under a sector, before the
    -- individual project/payee rows); blank (the default) collapses to the same 2-level rendering as
    -- every other 'manual' format — most accounts never set this
    subgroup_label VARCHAR(255),
    -- one value per financial_schedule_formats.columns[].key for this account,
    -- e.g. {"region":"6","particulars":"Bacolod","amount":81528.67}
    row_data      JSONB         NOT NULL DEFAULT '{}',
    sort_order    INTEGER       NOT NULL DEFAULT 0,
    created_by    INTEGER,
    created_at    TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    deleted_at    TIMESTAMPTZ
);

COMMENT ON TABLE fims.financial_schedule_entries IS 'Manually entered rows for Financial Schedule formats with source_type=manual — replaces the offline Excel working papers for accounts with no live DB source (Loans Receivable-LGU, its Allowance for Impairment, Due from NGO/CSO).';

CREATE INDEX IF NOT EXISTS idx_fse_account_asof ON fims.financial_schedule_entries (account_code, as_of_date);
CREATE INDEX IF NOT EXISTS idx_fse_deleted_at    ON fims.financial_schedule_entries (deleted_at);
