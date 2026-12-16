-- Petty Cash Vouchers (PCV) — step 4 of the Petty Cash flow (app/pages/form/pcv-form.php): once a
-- Petty Cash Fund (fims.petty_cash_funds) has been established and acknowledged by its custodian,
-- the custodian records disbursements against it here, one PCV at a time, and eventually liquidates
-- each one (Section II / Box C-D of the paper form).
--
-- Line-level content (expense lines, the ATC withholding rows, Other Deductions, and the manual
-- Accounting Entries grid) is kept as JSONB rather than child tables — each PCV owns its own lines
-- outright (nothing else ever joins to a line by id the way, say, budget_allocation lines do), so a
-- JSONB array is the same shape pcv-form.php's JS already builds and saves a join for nothing.
--
-- APPROVAL. status_id points at fims.settings_status (status_for = 'petty_cash_voucher', seeded by
-- "04 - seed_data/49"). No review chain exists yet (PettyCashVoucherService::REVIEW_STEPS is
-- deliberately empty, same convention as PettyCashFundService) — a new PCV is issued straight into
-- 'Issued'. Liquidation is a separate action (the fields below from total_amount_granted onward),
-- not a further status in the chain: a PCV moves straight from 'Issued' to 'Liquidated'.
CREATE SCHEMA IF NOT EXISTS fims;

CREATE TABLE IF NOT EXISTS fims.petty_cash_vouchers (
    petty_cash_voucher_id  SERIAL PRIMARY KEY,
    -- Human reference, generated on create: PCV-<YYYY>-<0001>, unique per year.
    pcv_number             VARCHAR(30)   UNIQUE,
    petty_cash_fund_id     INTEGER       NOT NULL REFERENCES fims.petty_cash_funds(petty_cash_fund_id),

    -- Expense lines: [{expense_name, expense_amount}]
    particulars            JSONB         NOT NULL DEFAULT '[]',
    vat_inclusive          BOOLEAN       NOT NULL DEFAULT TRUE,
    vat_rate               NUMERIC(5,2)  NOT NULL DEFAULT 0,
    -- Withholding Tax Classification (ATC) rows: [{atc_code, ewt_rate, tax_base, withholding_tax}]
    atc_lines              JSONB         NOT NULL DEFAULT '[]',
    -- Other Deductions: [{description, amount}]
    other_deductions       JSONB         NOT NULL DEFAULT '[]',
    -- Manual Accounting Entries grid: [{account_id, sl_code, debit, credit}] — not yet posted to a
    -- Journal Entry Voucher; this is the PCV's own record of how it was coded.
    entries                JSONB         NOT NULL DEFAULT '[]',

    -- Totals, server-computed from the lines above at save time (never trusted from the client).
    gross_amount           NUMERIC(18,2) NOT NULL DEFAULT 0,
    total_vat_amount       NUMERIC(18,2) NOT NULL DEFAULT 0,
    total_ewt_amount       NUMERIC(18,2) NOT NULL DEFAULT 0,
    total_other_amount     NUMERIC(18,2) NOT NULL DEFAULT 0,
    net_amount             NUMERIC(18,2) NOT NULL DEFAULT 0,

    -- Signatories (Box A/B) — plain typed fields for now; no signatory-workflow source exists yet
    -- for Petty Cash (see pcv-form.php's own docblock).
    requested_by_name      VARCHAR(255),
    requested_by_position  VARCHAR(255),
    approved_by_name       VARCHAR(255),
    approved_by_position   VARCHAR(255),

    status_id              INTEGER       REFERENCES fims.settings_status(id),
    remarks                TEXT,

    -- Liquidation (Section II + Box C/D) — all NULL until pcv_liquidate() runs.
    total_amount_granted   NUMERIC(18,2),
    or_number              VARCHAR(100),
    total_amount_paid      NUMERIC(18,2),
    amount_refunded        NUMERIC(18,2),
    payee_signature_date   DATE,
    received_refund        BOOLEAN       NOT NULL DEFAULT FALSE,
    reimbursement_paid     BOOLEAN       NOT NULL DEFAULT FALSE,
    liquidation_submitted  BOOLEAN       NOT NULL DEFAULT FALSE,
    reimbursement_received BOOLEAN       NOT NULL DEFAULT FALSE,
    custodian_name         VARCHAR(255),
    custodian_position     VARCHAR(255),
    payee_name             VARCHAR(255),
    payee_position         VARCHAR(255),
    liquidated_at          TIMESTAMPTZ,

    created_by             INTEGER,
    created_at             TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    updated_at             TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    deleted_at             TIMESTAMPTZ
);

COMMENT ON TABLE  fims.petty_cash_vouchers IS 'Petty Cash Vouchers (PCV) recorded against an established Petty Cash Fund';
COMMENT ON COLUMN fims.petty_cash_vouchers.pcv_number IS 'PCV-<year>-<4-digit series>, generated on create';
COMMENT ON COLUMN fims.petty_cash_vouchers.particulars IS 'Expense lines: [{expense_name, expense_amount}]';
COMMENT ON COLUMN fims.petty_cash_vouchers.atc_lines IS 'Withholding Tax Classification rows: [{atc_code, ewt_rate, tax_base, withholding_tax}]';
COMMENT ON COLUMN fims.petty_cash_vouchers.other_deductions IS 'Other Deductions: [{description, amount}]';
COMMENT ON COLUMN fims.petty_cash_vouchers.entries IS 'Manual Accounting Entries grid: [{account_id, sl_code, debit, credit}]';

CREATE INDEX IF NOT EXISTS idx_petty_cash_vouchers_fund_id   ON fims.petty_cash_vouchers (petty_cash_fund_id);
CREATE INDEX IF NOT EXISTS idx_petty_cash_vouchers_status_id ON fims.petty_cash_vouchers (status_id);
CREATE INDEX IF NOT EXISTS idx_petty_cash_vouchers_deleted_at ON fims.petty_cash_vouchers (deleted_at);
