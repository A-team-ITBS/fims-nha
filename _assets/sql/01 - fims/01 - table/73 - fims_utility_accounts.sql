-- ============================================================================
-- Utility accounts (electricity/water/telephone/internet/gas) — the manual
-- "Index of Payment" spreadsheet header block (Type of Utilities, Name of
-- Project/Department, Application Number, SI Number, Customer Account No.,
-- TIN No.). One row per metered/billed account with a utility company
-- (fims.vendors, vendor_type = 'SERVICE_PROVIDER' — e.g. Meralco, Maynilad).
-- Bills against the account are tracked in fims.utility_bills.
--
-- "Name of Project / Department" is NOT kept as free text here — it is read
-- live through project_code -> fims.project.project_name, the same existing
-- table the Status of Payment on Contracts report's project data comes from
-- (via fims.statement_work_accomplishments -> fims.budget_allocation ->
-- fims.project). See IndexOfPaymentService.php.
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.utility_accounts (
    utility_account_id   SERIAL PRIMARY KEY,
    utility_type         VARCHAR(30) NOT NULL,
    vendor_id            INTEGER NOT NULL REFERENCES fims.vendors(vendor_id),
    project_code         VARCHAR(30) REFERENCES fims.project(project_code),
    application_number   VARCHAR(100),
    si_number            VARCHAR(100),
    customer_account_no  VARCHAR(100),
    tin_no               VARCHAR(50),
    status               VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    remarks              TEXT,
    created_by           INTEGER,
    created_at           TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by           INTEGER,
    updated_at           TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_utility_accounts_type CHECK (utility_type IN (
        'ELECTRICITY', 'WATER', 'TELEPHONE', 'INTERNET', 'GAS', 'OTHER'
    )),
    CONSTRAINT chk_utility_accounts_status CHECK (status IN ('ACTIVE', 'CLOSED')),
    CONSTRAINT uq_utility_accounts_customer_account_no UNIQUE (vendor_id, customer_account_no)
);

COMMENT ON TABLE fims.utility_accounts IS 'Metered/billed utility accounts (electricity/water/telephone/etc.) backing the Index of Payment report';

CREATE INDEX IF NOT EXISTS idx_utility_accounts_vendor_id     ON fims.utility_accounts (vendor_id);
CREATE INDEX IF NOT EXISTS idx_utility_accounts_project_code  ON fims.utility_accounts (project_code);
CREATE INDEX IF NOT EXISTS idx_utility_accounts_utility_type  ON fims.utility_accounts (utility_type);

-- ============================================================================
-- Individual bills on a utility account — one row per billing period, the
-- repeating line of the Index of Payment report (DV#, Billing Period,
-- Previous/Present Reading, Current Charges, Other Charges, Withholding Tax
-- [2% FT / 2% EWT / 5% VAT], Net Amount, Remarks). Withholding tax is read
-- live from the linked DV's fims.disbursement_voucher_atc_lines, same source
-- of truth as the Status of Payment on Contracts report — not stored here.
-- is_bill_deposit marks the one-time "BILL DEPOSIT" row the spreadsheet shows
-- before the first metered bill (no readings/charges, just the deposit dates).
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.utility_bills (
    bill_id              SERIAL PRIMARY KEY,
    utility_account_id   INTEGER NOT NULL REFERENCES fims.utility_accounts(utility_account_id) ON DELETE CASCADE,
    dv_id                INTEGER REFERENCES fims.disbursement_vouchers(dv_id),
    billing_period_from  DATE,
    billing_period_to    DATE,
    previous_reading     NUMERIC(14,2),
    present_reading      NUMERIC(14,2),
    current_charges      NUMERIC(18,2) NOT NULL DEFAULT 0,
    other_charges        NUMERIC(18,2) NOT NULL DEFAULT 0,
    is_bill_deposit       BOOLEAN NOT NULL DEFAULT FALSE,
    remarks              TEXT,
    created_at           TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

COMMENT ON TABLE  fims.utility_bills IS 'One row per utility billing period; withholding tax (2% FT/2% EWT/5% VAT) is read live from the linked DV''s ATC lines, not stored here';
COMMENT ON COLUMN fims.utility_bills.dv_id IS 'The DV that pays this bill; NULL until the bill has been processed for payment';
COMMENT ON COLUMN fims.utility_bills.is_bill_deposit IS 'TRUE for the one-time deposit row shown before the first metered bill (readings/charges blank)';

CREATE INDEX IF NOT EXISTS idx_utility_bills_utility_account_id ON fims.utility_bills (utility_account_id);
CREATE INDEX IF NOT EXISTS idx_utility_bills_dv_id              ON fims.utility_bills (dv_id);
