-- Investment Management (ported from TREASURY: treasury.investments -> fims.investments).
-- Log tables (investment_interest_log, investment_reports_log, interest_income) are also
-- self-created by InvestmentsService / InterestsService; they are listed here for fresh installs.
-- fund_source_id references fims.type_of_fund.type_of_fund_id (no FK, same as other loose refs).
CREATE TABLE IF NOT EXISTS fims.investments (
    investment_id              SERIAL PRIMARY KEY,
    reference_no               VARCHAR(50),
    bank_account_id            INTEGER,
    fund_source_id             INTEGER,
    investment_type            VARCHAR(30),
    principal_amount           NUMERIC(15,2) NOT NULL DEFAULT 0,
    interest_rate              NUMERIC(10,4),
    investment_date            DATE,
    maturity_date              DATE,
    duration_days              INT,
    status                     VARCHAR(20) DEFAULT 'ACTIVE',
    remarks                    TEXT,
    fiscal_year                VARCHAR(4),
    placement_status           VARCHAR(30) DEFAULT 'CONFIRMED',
    fund_classification        VARCHAR(30) DEFAULT 'CORPORATE_RECEIPTS',
    accumulated_interest       NUMERIC(15,2) DEFAULT 0,
    maturity_action            VARCHAR(20),
    maturity_approved          BOOLEAN DEFAULT FALSE,
    maturity_decision_remarks  TEXT,
    bank_name                  VARCHAR(100),
    account_no_investment      VARCHAR(50),
    investment_term            VARCHAR(50),
    proposed_name              VARCHAR(200),
    placement_request_date     DATE,
    placement_confirmed_date   DATE,
    gdrive_link                TEXT,
    created_at                 TIMESTAMPTZ DEFAULT NOW(),
    updated_at                 TIMESTAMPTZ DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_investments_bank_account ON fims.investments (bank_account_id);
CREATE TABLE IF NOT EXISTS fims.investment_interest_log (
    log_id SERIAL PRIMARY KEY, investment_id INT, transaction_date DATE NOT NULL,
    transaction_type VARCHAR(20) NOT NULL, amount NUMERIC(15,2) NOT NULL DEFAULT 0,
    validation_status VARCHAR(20) DEFAULT 'PENDING', reference_no VARCHAR(100), remarks TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW());
CREATE TABLE IF NOT EXISTS fims.investment_reports_log (
    report_id SERIAL PRIMARY KEY, report_name VARCHAR(200), report_type VARCHAR(50),
    reporting_period VARCHAR(50), date_from DATE, date_to DATE, bank_filter VARCHAR(100),
    fund_classification_filter VARCHAR(100), report_format VARCHAR(20) DEFAULT 'PDF',
    generated_by_name VARCHAR(200), generation_status VARCHAR(20) DEFAULT 'GENERATED',
    created_at TIMESTAMPTZ DEFAULT NOW());
CREATE TABLE IF NOT EXISTS fims.interest_income (
    interest_id SERIAL PRIMARY KEY, investment_id INT, bank_account_id INT, fund_source_id INT,
    accrual_date DATE NOT NULL DEFAULT CURRENT_DATE, interest_amount NUMERIC(15,2) NOT NULL DEFAULT 0,
    tax_withheld NUMERIC(15,2) NOT NULL DEFAULT 0, net_interest NUMERIC(15,2) NOT NULL DEFAULT 0,
    interest_type VARCHAR(30) NOT NULL DEFAULT 'INVESTMENT', period_start DATE, period_end DATE,
    fiscal_year VARCHAR(4), status VARCHAR(20) NOT NULL DEFAULT 'ACCRUED', remarks TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(), created_by INT);
