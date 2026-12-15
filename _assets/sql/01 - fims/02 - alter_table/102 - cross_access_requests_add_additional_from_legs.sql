-- Cash Pooling (fims.cash_pools/cash_pool_requests) merged into the Movement Request form — see
-- cross-access-and-reversion-page.php's own docblock. A Pool Movement was already nothing but N
-- ordinary fund_transfers rows (one per From account swept into one To account); the Request
-- Movement form now lets a Cross Access request add extra From accounts beyond the primary one
-- (each with its own amount), stored here rather than needing a whole separate pool definition.
-- additional_from_legs: [{ "bank_account_id": int, "amount": numeric }, ...]
-- additional_fund_transfer_ids: the fund_transfers rows CrossAccessService::generateMovementFtla()
-- created for each extra leg on approval (parallel to the existing single fund_transfer_id column,
-- which keeps tracking the primary leg).
ALTER TABLE fims.cross_access_requests
    ADD COLUMN IF NOT EXISTS additional_from_legs jsonb NOT NULL DEFAULT '[]'::jsonb,
    ADD COLUMN IF NOT EXISTS additional_fund_transfer_ids integer[] NOT NULL DEFAULT '{}'::integer[];
