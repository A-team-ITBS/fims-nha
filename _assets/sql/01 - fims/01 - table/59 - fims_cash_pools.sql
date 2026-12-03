-- ============================================================================
-- Cash Pooling Arrangements — ported from TREASURY's treasury.cash_pools
-- (app/services/CrossAccessOfCashService.php), backing the Cross Access &
-- Reversion page's "Cash Pooling" tab (app/pages/cross-access-reversion-page.php).
--
-- member_accounts follows fims.fund_transfers.from_accounts/to_accounts' own
-- "plain JSONB array, no join table" convention: [{bank_account_id, role}],
-- role MEMBER|MASTER. fund_source is plain text, same convention as
-- fims.bank_accounts.fund_source/fims.disbursement_vouchers.fund_source
-- (this project has no fund_sources lookup table).
--
-- total_pooled/available_balance are plain, service-maintained columns (not
-- generated, unlike fims.cash_position.available_balance) — "available" here
-- means "not yet committed to an in-flight Pool Movement", a concept
-- CrossAccessService computes itself, not a pure function of cash_position.
-- ============================================================================

CREATE TABLE IF NOT EXISTS fims.cash_pools();
ALTER TABLE fims.cash_pools
ADD COLUMN IF NOT EXISTS pool_id SERIAL PRIMARY KEY,
ADD COLUMN IF NOT EXISTS pool_name VARCHAR(255) NOT NULL,
ADD COLUMN IF NOT EXISTS fund_source VARCHAR(100),
ADD COLUMN IF NOT EXISTS description TEXT,
ADD COLUMN IF NOT EXISTS member_accounts JSONB NOT NULL DEFAULT '[]',
ADD COLUMN IF NOT EXISTS authorized_approvers TEXT,
ADD COLUMN IF NOT EXISTS effective_date DATE,
ADD COLUMN IF NOT EXISTS status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
ADD COLUMN IF NOT EXISTS total_pooled NUMERIC(18,2) NOT NULL DEFAULT 0,
ADD COLUMN IF NOT EXISTS available_balance NUMERIC(18,2) NOT NULL DEFAULT 0,
ADD COLUMN IF NOT EXISTS created_by INTEGER,
ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

ALTER TABLE fims.cash_pools DROP CONSTRAINT IF EXISTS chk_cash_pools_status;
ALTER TABLE fims.cash_pools ADD CONSTRAINT chk_cash_pools_status CHECK (status IN ('ACTIVE', 'INACTIVE'));

COMMENT ON TABLE fims.cash_pools IS 'Cash Pooling Arrangements — groups of bank accounts a Pool Movement (fims.fund_transfers.transfer_type = ''POOL_MOVEMENT'') can move funds between';
COMMENT ON COLUMN fims.cash_pools.member_accounts IS '[{bank_account_id, role}], role MEMBER|MASTER — same "plain JSONB array, no join table" convention as fund_transfers.from_accounts/to_accounts';
COMMENT ON COLUMN fims.cash_pools.available_balance IS 'Plain, service-maintained column (not generated) — "not yet committed to an in-flight Pool Movement" against this pool';

CREATE INDEX IF NOT EXISTS idx_cash_pools_status ON fims.cash_pools (status);
