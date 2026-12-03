-- Links a POOL_MOVEMENT-type FTLA (fims.fund_transfers.transfer_type = 'POOL_MOVEMENT')
-- back to the fims.cash_pools row it moved funds within — the Cross Access & Reversion
-- page's Pooling tab lists a pool's recent movements by this column
-- (CrossAccessService::getPoolWithBalances()). NULL for every other transfer_type.
ALTER TABLE fims.fund_transfers ADD COLUMN IF NOT EXISTS pool_id INTEGER REFERENCES fims.cash_pools(pool_id);

CREATE INDEX IF NOT EXISTS idx_fund_transfers_pool_id ON fims.fund_transfers (pool_id);

COMMENT ON COLUMN fims.fund_transfers.pool_id IS 'Set only when transfer_type = POOL_MOVEMENT; the fims.cash_pools row the movement was initiated within.';
