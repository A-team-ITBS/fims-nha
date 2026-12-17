-- Actual Fund Receipt: the General Ledger (GL) and Subsidiary Ledger (SL) account a receipt is booked to, taken straight from the chart of accounts —
-- the same idea and the same convention as the Funding Agency page ("96 - agency_add_gl_sl"): coa_account_id = the GL account (a chart_of_accounts.account_id),
-- sl_code = the SL account (also a chart_of_accounts.account_id, despite the name). By account code: the GL is the 4-segment object code (e.g. 1-06-03-010) and the
-- SL is a child of it with the 5th segment (e.g. 1-06-03-010-01) — ActualFundReceiptService checks both when a receipt is saved. Both are optional.
-- Needs "01 - table/65" (fims.actual_fund_receipts). Safe to re-run.

ALTER TABLE fims.actual_fund_receipts ADD COLUMN IF NOT EXISTS coa_account_id VARCHAR(10);
ALTER TABLE fims.actual_fund_receipts ADD COLUMN IF NOT EXISTS sl_code VARCHAR(10);

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_actual_fund_receipts_coa_account_id' AND conrelid = 'fims.actual_fund_receipts'::regclass) THEN
        ALTER TABLE fims.actual_fund_receipts ADD CONSTRAINT fk_actual_fund_receipts_coa_account_id
            FOREIGN KEY (coa_account_id) REFERENCES fims.chart_of_accounts (account_id) ON DELETE SET NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_actual_fund_receipts_sl_code' AND conrelid = 'fims.actual_fund_receipts'::regclass) THEN
        ALTER TABLE fims.actual_fund_receipts ADD CONSTRAINT fk_actual_fund_receipts_sl_code
            FOREIGN KEY (sl_code) REFERENCES fims.chart_of_accounts (account_id) ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_actual_fund_receipts_coa_account_id ON fims.actual_fund_receipts (coa_account_id);
CREATE INDEX IF NOT EXISTS idx_actual_fund_receipts_sl_code ON fims.actual_fund_receipts (sl_code);

COMMENT ON COLUMN fims.actual_fund_receipts.coa_account_id IS 'General Ledger account the receipt is booked to: a chart_of_accounts.account_id whose account_code has 4 segments (e.g. 1-06-03-010); NULL = none';
COMMENT ON COLUMN fims.actual_fund_receipts.sl_code IS 'Subsidiary Ledger account of the receipt: the account_id (not the code) of a child of coa_account_id, 5th segment (e.g. 1-06-03-010-01); NULL = none';
