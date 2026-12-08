-- Petty Cash Funds (PCF) — one row per fund established for a Petty Cash
-- Custodian (PCC). The custodian must already exist in the Accountable Officer
-- Registry (fims.accountable_officers): that registry is the SOURCE of the
-- custodian's basic information, so rc_id / coa_account_id / sl_code are copied
-- onto the fund when it is established rather than re-typed here. They are
-- copies on purpose — a fund keeps the office and GL/SL tagging it was
-- established under even if the officer's registry row is edited afterwards.
--
-- Fund Source is fims.type_of_fund (NG SUPPORT - GAA / NF / UF, TRUST FUND, …),
-- the same lookup the COB lines join to, so a PCF can be reported on by fund.
--
-- APPROVAL. status_id points at fims.settings_status (status_for =
-- 'petty_cash_fund'), the shared status lookup every reviewed record in fims
-- uses — so the column, its statuses ("04 - seed_data/44") and the
-- fims.status_change_log trail are all in place already. No review chain is
-- wired up yet: PettyCashFundService::REVIEW_STEPS is deliberately empty, so a
-- new fund is established straight into 'Active'. Filling that constant in (and
-- defaulting new funds to 'Draft') is all a chain needs — no migration.
CREATE SCHEMA IF NOT EXISTS fims;

CREATE TABLE IF NOT EXISTS fims.petty_cash_funds (
    petty_cash_fund_id     SERIAL PRIMARY KEY,
    -- Human reference, generated on create: PCF-<YYYY>-<0001>, unique per year.
    pcf_number             VARCHAR(30) UNIQUE,
    accountable_officer_id INTEGER       NOT NULL REFERENCES fims.accountable_officers(accountable_officer_id),
    -- Responsibility Center the fund belongs to. Defaults to the officer's own
    -- rc_id but is stored separately so a fund can be established for an office
    -- other than the one the officer is registered against.
    rc_id                  VARCHAR(10)   REFERENCES fims.responsibility_code(rc_id),
    type_of_fund_id        INTEGER       REFERENCES fims.type_of_fund(type_of_fund_id),
    authorized_amount      NUMERIC(18,2) NOT NULL DEFAULT 0,
    purpose                TEXT,
    -- GL / sub-ledger the fund posts against — copied from the officer's
    -- registry row at establishment (see the note above).
    coa_account_id         VARCHAR(10)   REFERENCES fims.chart_of_accounts(account_id),
    -- VARCHAR(100), matching fims.accountable_officers.sl_code (it holds a child
    -- account_id from the Chart of Accounts, not a short code).
    sl_code                VARCHAR(100),
    status_id              INTEGER       REFERENCES fims.settings_status(id),
    -- The reason of the last Return, once a review chain exists. Unused today.
    remarks                TEXT,
    -- Supporting Documents: one upload batch (fims.file_attachments ->
    -- fims.ip_filemeta), the same way fims.budget_allocation carries its own.
    multiple_node_id       UUID,
    created_by             INTEGER,
    created_at             TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    updated_at             TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    deleted_at             TIMESTAMPTZ
);

COMMENT ON TABLE  fims.petty_cash_funds IS 'Petty Cash Funds established for accountable officers (Petty Cash Custodians)';
COMMENT ON COLUMN fims.petty_cash_funds.pcf_number IS 'PCF-<year>-<4-digit series>, generated on create';
COMMENT ON COLUMN fims.petty_cash_funds.rc_id IS 'Responsibility Center of the fund; defaults to the officer''s own';
COMMENT ON COLUMN fims.petty_cash_funds.type_of_fund_id IS 'Fund Source — fims.type_of_fund';
COMMENT ON COLUMN fims.petty_cash_funds.coa_account_id IS 'Copied from the accountable officer at establishment';
COMMENT ON COLUMN fims.petty_cash_funds.multiple_node_id IS 'Upload batch holding this fund''s supporting documents';

CREATE INDEX IF NOT EXISTS idx_petty_cash_funds_officer    ON fims.petty_cash_funds (accountable_officer_id);
CREATE INDEX IF NOT EXISTS idx_petty_cash_funds_rc_id      ON fims.petty_cash_funds (rc_id);
CREATE INDEX IF NOT EXISTS idx_petty_cash_funds_status_id  ON fims.petty_cash_funds (status_id);
CREATE INDEX IF NOT EXISTS idx_petty_cash_funds_deleted_at ON fims.petty_cash_funds (deleted_at);
