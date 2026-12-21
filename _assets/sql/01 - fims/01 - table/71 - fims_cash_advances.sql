-- Regional Operating Cash Advance — Authority and Schedule Registry (fims.cash_advances).
-- One row per cash advance AUTHORITY granted to a regional Special Disbursing Officer (SDO): who holds it,
-- which bank account the cash is credited to, the COB budget behind it, and how much may be released per cycle
-- and how often. The page is app/pages/ca-page.php; the API app/routes/cash_advance.php ->
-- CashAdvanceService.
--
-- The SDO must already be in the Accountable Officer Registry (fims.accountable_officers). That registry is the
-- SOURCE of the officer's designation order, fidelity bond and approved accountability, so they are COPIED onto
-- the row when it is saved (designation_order_no, fidelity_bond_no, bond_expiration_date, approved_accountability)
-- rather than re-typed: the authority keeps what was true when it was registered even if the registry moves on.
-- cob_approved_amount is the same kind of copy — the region's approved COB budget for the fiscal year at the time.
--
-- Later steps of the flow (Request for Release -> LAA, DV, Regional Cash in Bank, Utilization, Liquidation) refer
-- back to this row through ca_number ("Cash Advance Registration No.") / cash_advance_id.
--
-- APPROVAL: status_id points at fims.settings_status (status_for = 'cash_advance', seeded by
-- "04 - seed_data/54"); every change is written to fims.status_change_log.
CREATE SCHEMA IF NOT EXISTS fims;

CREATE TABLE IF NOT EXISTS fims.cash_advances (
    cash_advance_id SERIAL PRIMARY KEY,
    -- Registration No., generated on create: RCA-<YYYY>-<0001>, unique per year.
    ca_number                VARCHAR(30) UNIQUE,

    -- 1st part: General Information
    fiscal_yr                SMALLINT      REFERENCES fims.fiscal_year(fiscal_yr),
    rc_id                    VARCHAR(10)   REFERENCES fims.responsibility_code(rc_id),
    type_of_fund_id          INTEGER       REFERENCES fims.type_of_fund(type_of_fund_id),
    purpose                  TEXT,

    -- 2nd part: Accountable Officer (SDO) + the bank account the advance is credited to
    accountable_officer_id   INTEGER       NOT NULL REFERENCES fims.accountable_officers(accountable_officer_id),
    designation_order_no     VARCHAR(100),
    fidelity_bond_no         VARCHAR(50),
    bond_expiration_date     DATE,
    approved_accountability  NUMERIC(18,2) NOT NULL DEFAULT 0,
    bank_account_id          INTEGER       REFERENCES fims.bank_accounts(bank_account_id),

    -- 3rd part: Budget reference — the region's approved COB budget for the fiscal year
    cob_approved_amount      NUMERIC(18,2) NOT NULL DEFAULT 0,

    -- 4th part: Cash advance release
    release_frequency        VARCHAR(20)   NOT NULL DEFAULT 'BI_MONTHLY',   -- MONTHLY | BI_MONTHLY | TWICE_MONTHLY | AS_AUTHORIZED
    effectivity_date         DATE,
    authorized_amount        NUMERIC(18,2) NOT NULL DEFAULT 0,               -- authorized amount PER CYCLE

    remarks                  TEXT,
    -- Why the approver last returned it for revision (the trail is in fims.status_change_log).
    return_remarks           TEXT,
    status_id                INTEGER       REFERENCES fims.settings_status(id),
    -- Supporting documents: one upload batch (fims.file_attachments -> fims.ip_filemeta).
    multiple_node_id         UUID,
    created_by               INTEGER,
    created_at               TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    updated_at               TIMESTAMPTZ   DEFAULT CURRENT_TIMESTAMP,
    deleted_at               TIMESTAMPTZ
);

COMMENT ON TABLE  fims.cash_advances IS 'Regional Operating Cash Advance authority and release schedule, per accountable officer (SDO)';
COMMENT ON COLUMN fims.cash_advances.ca_number IS 'RCA-<year>-<4-digit series>, generated on create (Cash Advance Registration No.)';
COMMENT ON COLUMN fims.cash_advances.release_frequency IS 'MONTHLY | BI_MONTHLY (every two months, default) | TWICE_MONTHLY | AS_AUTHORIZED';
COMMENT ON COLUMN fims.cash_advances.authorized_amount IS 'Authorized amount per release cycle — a Request for Release (LAA) may not exceed it';
COMMENT ON COLUMN fims.cash_advances.approved_accountability IS 'Copied from the accountable officer registry when saved';
COMMENT ON COLUMN fims.cash_advances.cob_approved_amount IS 'The region''s approved COB budget for fiscal_yr, copied when saved';

CREATE INDEX IF NOT EXISTS idx_cash_advances_officer    ON fims.cash_advances (accountable_officer_id);
CREATE INDEX IF NOT EXISTS idx_cash_advances_rc_id      ON fims.cash_advances (rc_id);
CREATE INDEX IF NOT EXISTS idx_cash_advances_fiscal_yr  ON fims.cash_advances (fiscal_yr);
CREATE INDEX IF NOT EXISTS idx_cash_advances_status_id  ON fims.cash_advances (status_id);
CREATE INDEX IF NOT EXISTS idx_cash_advances_deleted_at ON fims.cash_advances (deleted_at);
