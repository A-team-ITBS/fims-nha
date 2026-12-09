-- ============================================================================
-- Cross Access & Reversion — Movement Requests. A "Request Movement" (Cash
-- Movements tab: CROSS_ACCESS/INTER_ACCOUNT/REVERSION) no longer creates the
-- actual fims.fund_transfers row directly — it sits here as PENDING until
-- approved, which is the moment the real row actually gets created (see
-- CrossAccessService::approveMovementRequest(), which delegates to
-- FtlaService::create() the same way createPoolMovement() already does).
-- Rejected requests keep their reason on file; neither Approve nor Reject is
-- reversible (same one-way status model as fims.cash_pool_requests).
-- Editing an EXISTING movement is untouched by this — only the initial
-- creation is gated.
-- ============================================================================

CREATE TABLE IF NOT EXISTS fims.cross_access_requests();
ALTER TABLE fims.cross_access_requests
ADD COLUMN IF NOT EXISTS request_id SERIAL PRIMARY KEY,
ADD COLUMN IF NOT EXISTS transfer_type VARCHAR(40) NOT NULL,
ADD COLUMN IF NOT EXISTS from_bank_account_id INTEGER,
ADD COLUMN IF NOT EXISTS to_bank_account_id INTEGER,
ADD COLUMN IF NOT EXISTS transfer_date DATE,
ADD COLUMN IF NOT EXISTS transfer_amount NUMERIC(18,2) NOT NULL DEFAULT 0,
ADD COLUMN IF NOT EXISTS purpose TEXT NOT NULL DEFAULT '',
ADD COLUMN IF NOT EXISTS justification TEXT,
ADD COLUMN IF NOT EXISTS status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
ADD COLUMN IF NOT EXISTS fund_transfer_id INTEGER,
ADD COLUMN IF NOT EXISTS requested_by INTEGER,
ADD COLUMN IF NOT EXISTS requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
ADD COLUMN IF NOT EXISTS reviewed_by INTEGER,
ADD COLUMN IF NOT EXISTS reviewed_at TIMESTAMP,
ADD COLUMN IF NOT EXISTS rejection_reason TEXT,
ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_cross_access_requests_status') THEN
        ALTER TABLE fims.cross_access_requests
        ADD CONSTRAINT chk_cross_access_requests_status CHECK (status IN ('PENDING', 'APPROVED', 'REJECTED'));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_cross_access_requests_from_bank') THEN
        ALTER TABLE fims.cross_access_requests
        ADD CONSTRAINT fk_cross_access_requests_from_bank FOREIGN KEY (from_bank_account_id) REFERENCES fims.bank_accounts(bank_account_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_cross_access_requests_to_bank') THEN
        ALTER TABLE fims.cross_access_requests
        ADD CONSTRAINT fk_cross_access_requests_to_bank FOREIGN KEY (to_bank_account_id) REFERENCES fims.bank_accounts(bank_account_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_cross_access_requests_fund_transfer') THEN
        ALTER TABLE fims.cross_access_requests
        ADD CONSTRAINT fk_cross_access_requests_fund_transfer FOREIGN KEY (fund_transfer_id) REFERENCES fims.fund_transfers(fund_transfer_id);
    END IF;
END $$;

COMMENT ON TABLE fims.cross_access_requests IS 'Pending/approved/rejected requests to create a Cross Access, Inter-Account, or Reversion movement — approval creates the real fims.fund_transfers row';

CREATE INDEX IF NOT EXISTS idx_cross_access_requests_status ON fims.cross_access_requests (status);
CREATE INDEX IF NOT EXISTS idx_cross_access_requests_transfer_type ON fims.cross_access_requests (transfer_type);
