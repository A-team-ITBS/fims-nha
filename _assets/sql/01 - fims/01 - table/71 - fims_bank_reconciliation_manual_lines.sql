-- ============================================================================
-- Bank Reconciliation Manual Lines — free-form Per Books reconciling item the
-- preparer adds alongside the fixed Add/Less categories on
-- fims.bank_reconciliations (Unrecorded Deposits, Credit Memo, etc.), for an
-- item those categories don't cover (e.g. a specific credit memo with its own
-- reference), entered as Particulars / Doc Type / Ref. No. / Amount.
--
-- Backs the PER BOOKS panel's "Add Line" control in the Bank Reconciliation
-- module (see app/services/BankReconciliationService.php::addManualLine()/
-- deleteManualLine()/manualLines()). The net SUM(amount) for a reconciliation
-- is added into its Adjusted Book Balance on every save (amount is signed:
-- positive = add, negative = less) — recomputed from this table each time,
-- never trusted from the client, same convention as Deposit in
-- Transit/Outstanding Checks. Unrelated to fims.general_ledger — these items
-- never post there and are not part of the module's adjusting JEV.
--
-- Keyed by reconciliation_id (unlike cleared_items, which is keyed by the
-- transaction itself): a manual line only makes sense within the worksheet
-- it was added to, and reconciliation_id does not exist yet until the
-- worksheet has been saved at least once (same "save first" rule as the
-- adjusting JEV panel).
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.bank_reconciliation_manual_lines (
    manual_line_id    SERIAL PRIMARY KEY,
    reconciliation_id INTEGER NOT NULL REFERENCES fims.bank_reconciliations(reconciliation_id) ON DELETE CASCADE,
    particulars       VARCHAR(255) NOT NULL,
    doc_type          VARCHAR(50),
    ref_no            VARCHAR(100),
    amount            NUMERIC(18,2) NOT NULL, -- signed: positive = add, negative = less
    created_by        INTEGER,
    created_at        TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

COMMENT ON TABLE fims.bank_reconciliation_manual_lines IS 'Free-form Per Books reconciling items (Particulars/Doc Type/Ref/Amount) alongside the fixed Add/Less categories — see BankReconciliationService::addManualLine()/manualLines().';

CREATE INDEX IF NOT EXISTS idx_bank_reconciliation_manual_lines_recon_id ON fims.bank_reconciliation_manual_lines (reconciliation_id);
