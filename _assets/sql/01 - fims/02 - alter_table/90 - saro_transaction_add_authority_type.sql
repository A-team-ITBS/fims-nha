-- ============================================================================
-- fims.saro_transaction: a fourth kind of movement, AUTHORITY.
--
-- The ledger so far held only what RFAs charge to a SARO (CHARGE / ADJUSTMENT / REVERSAL — every row belongs to an RFA, allocation_id). An approved Fund Adjustment
-- (fims.fund_adjustment, "01 - table/62") that INCREASES or REDUCES a funding authority is not an RFA's doing, so it is recorded as an AUTHORITY row: allocation_id
-- NULL, amount signed (+ increase, − reduction). The funding's own amount (fims.fund_tracking.amount) is still never rewritten, and
--     balance = fund_tracking.amount + SUM(amount)          (so an increase raises the balance, a reduction lowers it — the RFA over-balance check follows)
-- while "charged" (what the RFAs have taken) leaves the AUTHORITY rows out — SaroTransactionService::chargedBySaro() / authorityBySaro().
--
-- A fresh database gets the wider CHECK from "01 - table/59" itself; this file widens it in an existing one. Idempotent: it drops and re-adds the constraint.
-- ============================================================================

DO $$
BEGIN
    IF to_regclass('fims.saro_transaction') IS NOT NULL THEN
        ALTER TABLE fims.saro_transaction DROP CONSTRAINT IF EXISTS chk_saro_transaction_type;
        ALTER TABLE fims.saro_transaction
            ADD CONSTRAINT chk_saro_transaction_type CHECK (transaction_type IN ('CHARGE', 'ADJUSTMENT', 'REVERSAL', 'AUTHORITY'));
        COMMENT ON COLUMN fims.saro_transaction.transaction_type IS 'CHARGE = the SARO was attached to the RFA; ADJUSTMENT = the RFA''s amount changed while attached; REVERSAL = the RFA no longer charges the SARO (taken off, replaced or deleted); AUTHORITY = an approved Fund Adjustment raised (+) or lowered (−) the funding authority (no RFA: allocation_id is NULL).';
    END IF;
END $$;
