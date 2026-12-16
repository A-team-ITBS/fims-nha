-- Liquidation Voucher — GLOBAL: one row per liquidated source document. Not tied to Petty Cash: source_type says what was liquidated
-- ('PCV' = fims.petty_cash_vouchers, 'DV' = fims.disbursement_vouchers) and source_id is that document's id. (No FK on source_id because
-- it points at different tables by source_type; the services that write it check the source exist.)
-- The custodian / claimant records, for each expense line of the source, the ACTUAL amount paid and the document presented
-- (OR / SI, number, date). Summary:
--   Amount Granted - Actual Amount Paid = Excess Cash for Return, or Additional Reimbursement Requested.
-- With excess cash, the amount actually returned, the date, and the confirmation that it was received are recorded too.
-- Per-line rows: fims.liquidation_line_items.
CREATE SCHEMA IF NOT EXISTS fims;

CREATE TABLE IF NOT EXISTS fims.liquidations_voucher (
    liquidation_voucher_id    SERIAL PRIMARY KEY,
    lv_number                 VARCHAR(30)   UNIQUE,                -- LV-<YYYY>-<0001>, generated on create
    source_type               VARCHAR(10)   NOT NULL CHECK (source_type IN ('PCV', 'DV')),
    source_id                 INTEGER       NOT NULL,

    amount_granted            NUMERIC(18,2) NOT NULL DEFAULT 0,
    total_amount_paid         NUMERIC(18,2) NOT NULL DEFAULT 0,
    excess_cash               NUMERIC(18,2) NOT NULL DEFAULT 0,   -- granted - paid, when positive
    additional_reimbursement  NUMERIC(18,2) NOT NULL DEFAULT 0,   -- paid - granted, when positive

    amount_returned           NUMERIC(18,2),
    returned_date             DATE,
    return_received           BOOLEAN       NOT NULL DEFAULT FALSE,

    -- Supporting documents (OR / SI scans etc.): one upload batch (fims.file_attachments -> fims.ip_filemeta)
    multiple_node_id          UUID,

    liquidated_by_name        VARCHAR(255),
    liquidated_by_position    VARCHAR(255),

    liquidated_at             TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    created_by                INTEGER,
    created_at                TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    updated_at                TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (source_type, source_id)
);

-- (for a database where the table already exists without the documents column)
ALTER TABLE fims.liquidations_voucher ADD COLUMN IF NOT EXISTS multiple_node_id UUID;

COMMENT ON TABLE fims.liquidations_voucher IS 'Liquidation of a PCV or DV: actual amount + OR/SI per expense line, excess cash return / additional reimbursement';

-- One row per expense line: what was granted for it, what was actually paid, and the document (OR / SI) that proves it.
CREATE TABLE IF NOT EXISTS fims.liquidation_line_items (
    liquidation_line_item_id SERIAL PRIMARY KEY,
    liquidation_voucher_id   INTEGER       NOT NULL REFERENCES fims.liquidations_voucher(liquidation_voucher_id) ON DELETE CASCADE,
    line_no                  INTEGER       NOT NULL,
    expense_name             VARCHAR(255),
    account_code             VARCHAR(50),                          -- the expense's account, carried over from the source's accounting entry
    account_title            VARCHAR(255),
    amount_granted           NUMERIC(18,2) NOT NULL DEFAULT 0,
    actual_amount            NUMERIC(18,2) NOT NULL DEFAULT 0,
    doc_type                 VARCHAR(2)    NOT NULL DEFAULT 'OR' CHECK (doc_type IN ('OR', 'SI')),
    doc_no                   VARCHAR(100),
    doc_date                 DATE,
    created_at               TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP
);

-- (for a database where the table already exists without the account columns)
ALTER TABLE fims.liquidation_line_items ADD COLUMN IF NOT EXISTS account_code VARCHAR(50), ADD COLUMN IF NOT EXISTS account_title VARCHAR(255);

CREATE INDEX IF NOT EXISTS idx_liq_items_voucher ON fims.liquidation_line_items(liquidation_voucher_id);

COMMENT ON TABLE fims.liquidation_line_items IS 'Per-expense-line detail of a liquidation voucher: actual amount paid and the OR/SI presented';
