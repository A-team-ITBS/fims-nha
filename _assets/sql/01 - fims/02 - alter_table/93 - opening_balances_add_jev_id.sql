-- ============================================================================
-- fims.opening_balances.jev_id — every saved Opening Balance now gets its own
-- OPENING-classified Journal Entry Voucher, as the voucher record of the entry
-- (JEV number, lines, viewable/printable on the Journal Entry Voucher page).
--
-- That JEV is a RECORD ONLY: it is created straight at POSTED status but is
-- NEVER written to fims.general_ledger. The figures themselves still live in
-- fims.opening_balances, which fims.v_trial_balance and every report already
-- add on top of GL activity — posting the JEV to the GL as well would count
-- every opening amount twice. (See OpeningBalanceService::createOpeningJev().)
--
-- Telling the two kinds of OPENING JEV apart:
--   record-only (this design)  -> no fims.general_ledger rows for its jev_id
--   legacy (pre alter 56)      -> posted to fims.general_ledger
-- GeneralLedgerService::reverseJev() refuses a record-only OPENING JEV; it is
-- only ever retired (status REVERSED) by ClosingBalanceService when the Closing
-- Entry that carried it forward is reversed.
--
-- Backfill: every fiscal_yr/book that already has opening_balances rows but no
-- JEV gets one now (dated Jan 1 of that fiscal year). Idempotent: safe to run
-- more than once.
-- ============================================================================
ALTER TABLE fims.opening_balances
    ADD COLUMN IF NOT EXISTS jev_id INTEGER REFERENCES fims.journal_entry_vouchers(jev_id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_opening_balances_jev_id ON fims.opening_balances(jev_id);

COMMENT ON COLUMN fims.opening_balances.jev_id IS 'The OPENING Journal Entry Voucher recording this opening balance — a record-only JEV (POSTED status, never written to fims.general_ledger; the figures are read from this table instead).';

DO $$
DECLARE
    grp        RECORD;
    v_posted   INTEGER;
    v_prefix   TEXT;
    v_next     INTEGER;
    v_jev_no   TEXT;
    v_jev_id   INTEGER;
BEGIN
    SELECT id INTO v_posted FROM fims.settings_status
     WHERE status_for = 'journal_entry_voucher' AND name = 'POSTED' LIMIT 1;
    IF v_posted IS NULL THEN
        RETURN;   -- fresh install: statuses are seeded later, and there are no opening_balances rows yet either
    END IF;

    FOR grp IN
        SELECT ob.fiscal_yr, ob.book_id,
               SUM(ob.debit) AS total_debit, SUM(ob.credit) AS total_credit,
               MIN(ob.created_by) AS created_by
          FROM fims.opening_balances ob
         GROUP BY ob.fiscal_yr, ob.book_id
        HAVING BOOL_AND(ob.jev_id IS NULL)
         ORDER BY ob.fiscal_yr, ob.book_id
    LOOP
        v_prefix := 'JEV-' || LPAD((grp.fiscal_yr % 100)::TEXT, 2, '0') || '-01-';
        SELECT COALESCE(MAX(CAST(SUBSTRING(jev_no FROM '[0-9]+$') AS INTEGER)), 0) + 1 INTO v_next
          FROM fims.journal_entry_vouchers
         WHERE jev_no LIKE v_prefix || '%' AND jev_no ~ '-[0-9]+$';
        v_jev_no := v_prefix || LPAD(v_next::TEXT, 4, '0');

        INSERT INTO fims.journal_entry_vouchers
            (jev_no, jev_date, fiscal_yr, book_id, jev_classification, jev_type, source_module, doc_ref_no,
             particulars, total_debit, total_credit, status_id, created_by, posted_by, posted_at)
        VALUES
            (v_jev_no, make_date(grp.fiscal_yr, 1, 1), grp.fiscal_yr, grp.book_id, 'OPENING', 'SETUP', 'ACCOUNTING',
             'OPENING BALANCE ' || grp.fiscal_yr,
             'Opening Balance — beginning balances for fiscal year ' || grp.fiscal_yr,
             grp.total_debit, grp.total_credit, v_posted, grp.created_by, grp.created_by, CURRENT_TIMESTAMP)
        RETURNING jev_id INTO v_jev_id;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        SELECT v_jev_id, ROW_NUMBER() OVER (ORDER BY ob.account_code), ob.account_code, ob.debit, ob.credit, 'Opening balance'
          FROM fims.opening_balances ob
         WHERE ob.fiscal_yr = grp.fiscal_yr AND ob.book_id = grp.book_id;

        UPDATE fims.opening_balances SET jev_id = v_jev_id
         WHERE fiscal_yr = grp.fiscal_yr AND book_id = grp.book_id;
    END LOOP;
END $$;
