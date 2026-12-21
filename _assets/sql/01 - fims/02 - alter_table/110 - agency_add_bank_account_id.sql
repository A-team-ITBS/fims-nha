-- ============================================================================
-- Funding Agency: the agency's BANK ACCOUNT.
--
-- bank_account_id = a fims.bank_accounts.bank_account_id (the same list the SARO form's Bank Account No. and the Vendor page read through GET /bank-management/all).
-- Optional. A real foreign key, like the agency's GL / SL ("96 - agency_add_gl_sl.sql"): ON DELETE SET NULL, so a bank account that is ever removed just leaves the agency
-- without one. The Funding Agency page sets it (AgencyServices checks it exists); the Trust Fund / NDRRMC form shows it when that agency is picked and saves it on the
-- fund record as fims.fund_tracking.bank_account_id (which has been there since "61 - fund_tracking_add_dv_bank_account.sql", a soft reference — nothing new on that table).
--
-- Needs "01 - table/26" (fims.bank_accounts). Run it BEFORE deploying the API: AgencyServices reads and writes the column.
-- Safe to re-run.
-- ============================================================================
ALTER TABLE fims.agency ADD COLUMN IF NOT EXISTS bank_account_id INTEGER;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_agency_bank_account_id' AND conrelid = 'fims.agency'::regclass) THEN
        ALTER TABLE fims.agency ADD CONSTRAINT fk_agency_bank_account_id
            FOREIGN KEY (bank_account_id) REFERENCES fims.bank_accounts (bank_account_id) ON DELETE SET NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_agency_bank_account_id ON fims.agency (bank_account_id);

COMMENT ON COLUMN fims.agency.bank_account_id IS 'The agency''s bank account: a fims.bank_accounts.bank_account_id (optional). A Trust Fund / NDRRMC record picks it up when this agency is chosen and keeps it as fims.fund_tracking.bank_account_id.';
