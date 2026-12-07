-- ============================================================================
-- fims.saro_transaction — the ledger of a SARO: what has been charged against it
--
-- A SARO (fims.fund_tracking, tracking type SARO) keeps its ORIGINAL amount for ever — nothing ever rewrites fund_tracking.amount. What an RFA takes out of it is
-- recorded HERE instead, one row per movement, so a SARO's balance is worked out, not stored:
--
--     SARO balance  =  fund_tracking.amount  +  SUM(saro_transaction.amount)          (the amounts are signed: a charge is negative)
--
-- (the same idea as fims.budget_line_item_revision_transaction, "01 - table/50", for a budget line's revisions).
--
-- Who writes it: SaroTransactionService::apply(), called by BudgetAllocationService when an RFA gets its LAST approval and whenever an RFA is created, changed (its SARO, its
-- project blocks and so its amount) or deleted. It makes the ledger say what the RFA says NOW — the RFA's amount (the total of its lines' requested amounts) against the SARO
-- picked on the RFA form (budget_allocation.fund_tracking_id, "02 - alter_table/68") — by appending the difference. An RFA charges its SARO only once it is APPROVED (its last
-- approval): picking a SARO on a Draft / under-review RFA writes nothing.
--   CHARGE      the RFA was approved with this SARO on it: amount = −(the RFA's amount)
--   ADJUSTMENT  the amount of the approved RFA changed: amount = the change (signed)
--   REVERSAL    the RFA no longer charges this SARO (taken off, another SARO picked, or the RFA deleted): amount = + what had been charged
-- Rows are never updated or deleted, so the history stays: an RFA's own rows add up to what it charges the SARO now (0 once reversed).
--
-- allocation_id is the RFA (fims.budget_allocation.allocation_id). Both references are SOFT (no FK), like fims.fund_tracking's own — fund_tracking declares no keys and is
-- soft-deleted — and BudgetAllocationService checks that the SARO exists, is live and is a SARO before an RFA can name it.
--
-- Idempotent (IF NOT EXISTS): safe to run any number of times, on any environment. "02 - alter_table/83 - saro_transaction_backfill.sql" posts the charge of the
-- RFAs that already named a SARO before this table existed.
-- ============================================================================

CREATE TABLE IF NOT EXISTS fims.saro_transaction (
    saro_transaction_id SERIAL PRIMARY KEY,
    fund_tracking_id    INTEGER       NOT NULL,
    allocation_id       INTEGER,
    transaction_type    VARCHAR(20)   NOT NULL,
    amount              NUMERIC(18,2) NOT NULL,
    remarks             VARCHAR(255),
    created_by          INTEGER,
    created_at          TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_saro_transaction_type CHECK (transaction_type IN ('CHARGE', 'ADJUSTMENT', 'REVERSAL', 'AUTHORITY'))
);

COMMENT ON TABLE fims.saro_transaction IS 'Ledger of a SARO: what RFAs have been charged against it. A SARO''s balance = fund_tracking.amount + SUM(amount) here (a charge is negative); fund_tracking.amount itself is never changed. Written only by SaroTransactionService::syncAllocation(), append-only.';
COMMENT ON COLUMN fims.saro_transaction.fund_tracking_id IS 'fims.fund_tracking.id of the SARO (soft reference, no FK).';
COMMENT ON COLUMN fims.saro_transaction.allocation_id IS 'fims.budget_allocation.allocation_id of the RFA this movement belongs to (soft reference, no FK).';
COMMENT ON COLUMN fims.saro_transaction.transaction_type IS 'CHARGE = the SARO was attached to the RFA; ADJUSTMENT = the RFA''s amount changed while attached; REVERSAL = the RFA no longer charges the SARO (taken off, replaced or deleted); AUTHORITY = an approved Fund Adjustment raised (+) or lowered (-) the funding authority (no RFA: allocation_id is NULL, "02 - alter_table/90").';
COMMENT ON COLUMN fims.saro_transaction.amount IS 'The signed change to the SARO''s balance: a charge (RFA attached / amount up) is negative, a reversal (detached / deleted / amount down) positive.';
COMMENT ON COLUMN fims.saro_transaction.remarks IS 'Why, in words ("SARO attached to the RFA", "RFA amount changed", "RFA deleted" …).';
COMMENT ON COLUMN fims.saro_transaction.created_by IS 'uac.users.user_id of who saved the RFA that caused the movement (NULL when not known).';

-- saro_transaction indexes
CREATE INDEX IF NOT EXISTS idx_saro_transaction_fund_tracking_id ON fims.saro_transaction (fund_tracking_id);
CREATE INDEX IF NOT EXISTS idx_saro_transaction_allocation_id ON fims.saro_transaction (allocation_id);
