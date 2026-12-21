-- ============================================================================
-- Bank Reconciliation Manual Lines — add `side` so a free-form reconciling
-- item can belong to either worksheet column: BOOKS (feeds Adjusted Book
-- Balance, the existing "Other Reconciling Items" under Per Books) or BANK
-- (feeds Adjusted Bank Balance, the new "Other Reconciling Items" under Per
-- Bank — see BankReconciliationService::addManualLine()/save()).
--
-- Existing rows predate this column and were all Per Books items, hence the
-- default.
-- ============================================================================
ALTER TABLE fims.bank_reconciliation_manual_lines
    ADD COLUMN IF NOT EXISTS side VARCHAR(10) NOT NULL DEFAULT 'BOOKS';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'bank_reconciliation_manual_lines_side_check'
    ) THEN
        ALTER TABLE fims.bank_reconciliation_manual_lines
            ADD CONSTRAINT bank_reconciliation_manual_lines_side_check CHECK (side IN ('BOOKS', 'BANK'));
    END IF;
END $$;

COMMENT ON COLUMN fims.bank_reconciliation_manual_lines.side IS 'Which worksheet column this item belongs to: BOOKS (Adjusted Book Balance) or BANK (Adjusted Bank Balance).';
