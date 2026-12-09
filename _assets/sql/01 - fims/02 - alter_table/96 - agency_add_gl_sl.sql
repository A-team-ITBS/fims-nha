-- Funding Agency: the agency's General Ledger (GL) and Subsidiary Ledger (SL) accounts, taken straight from the chart of accounts.
-- Same convention as fims.vendors / fims.bank_accounts ("71", "74"): coa_account_id = the GL account (a chart_of_accounts.account_id),
-- sl_code = the SL account (also a chart_of_accounts.account_id, despite the name). By account code: the GL is the 4-segment object code
-- (e.g. 1-06-03-010) and the SL is a child of it with the 5th segment (e.g. 1-06-03-010-01) — AgencyServices checks both. Both are optional.
-- fund_cluster is the agency's Fund Cluster (free text, e.g. "01 - Regular Agency Fund"). No link tables: an earlier draft of this feature
-- created fims.agency_gl_account / fims.agency_sl_account — they are dropped here (nothing else reads them) if a database has them.
-- Needs "02 - alter_table/95" (uacs_code, acronym). Safe to re-run.

ALTER TABLE fims.agency ADD COLUMN IF NOT EXISTS coa_account_id VARCHAR(10);
ALTER TABLE fims.agency ADD COLUMN IF NOT EXISTS sl_code VARCHAR(10);
ALTER TABLE fims.agency ADD COLUMN IF NOT EXISTS fund_cluster VARCHAR(100);

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_agency_coa_account_id' AND conrelid = 'fims.agency'::regclass) THEN
        ALTER TABLE fims.agency ADD CONSTRAINT fk_agency_coa_account_id
            FOREIGN KEY (coa_account_id) REFERENCES fims.chart_of_accounts (account_id) ON DELETE SET NULL;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_agency_sl_code' AND conrelid = 'fims.agency'::regclass) THEN
        ALTER TABLE fims.agency ADD CONSTRAINT fk_agency_sl_code
            FOREIGN KEY (sl_code) REFERENCES fims.chart_of_accounts (account_id) ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_agency_coa_account_id ON fims.agency (coa_account_id);
CREATE INDEX IF NOT EXISTS idx_agency_sl_code ON fims.agency (sl_code);

COMMENT ON COLUMN fims.agency.coa_account_id IS 'General Ledger account of the agency: a chart_of_accounts.account_id whose account_code has 4 segments (e.g. 1-06-03-010)';
COMMENT ON COLUMN fims.agency.sl_code IS 'Subsidiary Ledger account of the agency: the account_id (not the code) of a child of coa_account_id, 5th segment (e.g. 1-06-03-010-01)';
COMMENT ON COLUMN fims.agency.fund_cluster IS 'Fund Cluster of the agency, free text (e.g. 01 - Regular Agency Fund)';

DROP TABLE IF EXISTS fims.agency_sl_account;
DROP TABLE IF EXISTS fims.agency_gl_account;
