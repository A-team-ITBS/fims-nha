-- ============================================================================
-- fims.bank_reconciliation_cleared_items.soa_transaction_id — the EXPLICIT pairing
-- of a book (GL) line with the bank statement (SOA) line it cleared against.
--
-- Why: matching on amount + date alone is a guess (two lines of the same amount can be
-- different transactions, and the SOA carries no reference for e.g. fund transfers).
-- The Bank Reconciliation page now treats "Matched" as a recorded fact:
--   * a book line ticked Cleared is paired to a bank line by the user (or by the
--     check-number suggestion the user accepts), and that exact pair is stored here;
--   * un-ticking clears the pair.
--
-- NULL = cleared by the user with no bank line paired (no bank evidence).
-- One bank line can be paired to at most one book line (partial unique index).
-- Idempotent: safe to run more than once.
-- ============================================================================
ALTER TABLE fims.bank_reconciliation_cleared_items
    ADD COLUMN IF NOT EXISTS soa_transaction_id INTEGER;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_brci_soa_transaction') THEN
        ALTER TABLE fims.bank_reconciliation_cleared_items
            ADD CONSTRAINT fk_brci_soa_transaction
            FOREIGN KEY (soa_transaction_id) REFERENCES fims.soa_transactions (soa_transaction_id) ON DELETE SET NULL;
    END IF;
END $$;

CREATE UNIQUE INDEX IF NOT EXISTS uq_brci_soa_transaction
    ON fims.bank_reconciliation_cleared_items (soa_transaction_id)
    WHERE soa_transaction_id IS NOT NULL;

COMMENT ON COLUMN fims.bank_reconciliation_cleared_items.soa_transaction_id IS 'The bank statement (SOA) line this book line was explicitly paired with. NULL = cleared with no bank line paired.';
