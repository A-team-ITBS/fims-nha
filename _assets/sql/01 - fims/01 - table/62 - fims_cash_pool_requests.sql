-- ============================================================================
-- Cash Pooling — Pool Requests. "New Pool" no longer creates the actual
-- fims.cash_pools row directly — it sits here as PENDING until approved,
-- which is the moment the real pool actually gets created (see
-- CrossAccessService::approvePoolRequest(), which delegates to the same
-- createPool() an approved request would have gone through directly before).
-- Only the INITIAL creation of a pool is gated this way — editing an
-- existing pool (members, status, etc.) is untouched and stays immediate.
-- ============================================================================

CREATE TABLE IF NOT EXISTS fims.cash_pool_requests();
ALTER TABLE fims.cash_pool_requests
ADD COLUMN IF NOT EXISTS request_id SERIAL PRIMARY KEY,
ADD COLUMN IF NOT EXISTS pool_name VARCHAR(255) NOT NULL,
ADD COLUMN IF NOT EXISTS fund_source VARCHAR(100),
ADD COLUMN IF NOT EXISTS description TEXT,
ADD COLUMN IF NOT EXISTS member_accounts JSONB NOT NULL DEFAULT '[]',
ADD COLUMN IF NOT EXISTS authorized_approvers TEXT,
ADD COLUMN IF NOT EXISTS effective_date DATE,
ADD COLUMN IF NOT EXISTS justification TEXT,
ADD COLUMN IF NOT EXISTS status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
ADD COLUMN IF NOT EXISTS pool_id INTEGER,
ADD COLUMN IF NOT EXISTS requested_by INTEGER,
ADD COLUMN IF NOT EXISTS requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
ADD COLUMN IF NOT EXISTS reviewed_by INTEGER,
ADD COLUMN IF NOT EXISTS reviewed_at TIMESTAMP,
ADD COLUMN IF NOT EXISTS rejection_reason TEXT,
ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_cash_pool_requests_status') THEN
        ALTER TABLE fims.cash_pool_requests
        ADD CONSTRAINT chk_cash_pool_requests_status CHECK (status IN ('PENDING', 'APPROVED', 'REJECTED'));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_cash_pool_requests_pool') THEN
        ALTER TABLE fims.cash_pool_requests
        ADD CONSTRAINT fk_cash_pool_requests_pool FOREIGN KEY (pool_id) REFERENCES fims.cash_pools(pool_id);
    END IF;
END $$;

COMMENT ON TABLE fims.cash_pool_requests IS 'Pending/approved/rejected requests to create a new Cash Pool — approval creates the real fims.cash_pools row';

CREATE INDEX IF NOT EXISTS idx_cash_pool_requests_status ON fims.cash_pool_requests (status);
