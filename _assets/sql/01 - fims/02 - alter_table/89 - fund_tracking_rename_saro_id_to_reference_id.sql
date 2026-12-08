-- ============================================================================
-- ALTER: rename `saro_id` -> `reference_id` on fims.fund_tracking and on fims.journal_entry_vouchers
--
-- fims.fund_tracking.saro_id holds the ID of the record in the register it is on: the SARO ID of a SARO, the NCA No. of an NCA, the Trust Fund No. of a Trust
-- Fund, the OR No. of an OR, the NDRRMC ID of an NDRRMC record. With the SARO, NCA, Trust Fund and NDRRMC registers on one page (fund-registry-page.php) a name that
-- says "SARO" is wrong for most of the rows, so the column is now `reference_id`.
--
-- fims.journal_entry_vouchers.saro_id ("02 - alter_table/87") is the same value kept as text on a JEV (the "SARO Reference No." of the JEV form: the ID of the
-- SARO record the JEV is for, no FK, the record need not exist) — it follows, so the two columns still carry the same name for the same thing.
--
-- What changes with it (all in this commit): FundTrackingServices (the column, the `reference_id` key of every record in /fund_tracking/list|read|add|update|import,
-- the `reference_id` filter of the list and of /fund_tracking/jev-amount), DisbursementVoucherService (the JEV column and its `reference_id` field, /voucher/saros),
-- BudgetAllocationService (/budget_allocation/saros), BudgetRevisionService, CheckProcessingService, StatusOfFundService and the pages / forms that read those keys.
-- Run this BEFORE deploying that code — until then the old code is the one that matches the old column name.
-- NOT renamed: the `saro_id` field of a Disbursement Voucher request (voucher/form.php, DisbursementVoucherService::validate) — that one is the NUMERIC id of the fund_tracking
-- row the voucher is linked to (fund_tracking.id), not the reference text.
--
-- Non-destructive: a rename keeps every value, index and constraint (an index follows its column; the JEV index is renamed too, to match). Safe to run any number of
-- times: each rename only runs while the old column is there and the new one is not.
-- ============================================================================

DO $$
BEGIN
    -- fims.fund_tracking
    IF EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'fims' AND table_name = 'fund_tracking' AND column_name = 'saro_id')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'fims' AND table_name = 'fund_tracking' AND column_name = 'reference_id') THEN
        ALTER TABLE fims.fund_tracking RENAME COLUMN saro_id TO reference_id;
    END IF;

    -- fims.journal_entry_vouchers
    IF EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'fims' AND table_name = 'journal_entry_vouchers' AND column_name = 'saro_id')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'fims' AND table_name = 'journal_entry_vouchers' AND column_name = 'reference_id') THEN
        ALTER TABLE fims.journal_entry_vouchers RENAME COLUMN saro_id TO reference_id;
    END IF;

    -- the index "87" made on the JEV column keeps working after the rename; give it the matching name
    IF EXISTS (SELECT 1 FROM pg_indexes WHERE schemaname = 'fims' AND indexname = 'idx_journal_entry_vouchers_saro_id')
       AND NOT EXISTS (SELECT 1 FROM pg_indexes WHERE schemaname = 'fims' AND indexname = 'idx_journal_entry_vouchers_reference_id') THEN
        ALTER INDEX fims.idx_journal_entry_vouchers_saro_id RENAME TO idx_journal_entry_vouchers_reference_id;
    END IF;
END $$;

-- a JEV that was made before the index existed / a database that never had it: make sure there is one, on the column's new name
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'fims' AND table_name = 'journal_entry_vouchers' AND column_name = 'reference_id') THEN
        CREATE INDEX IF NOT EXISTS idx_journal_entry_vouchers_reference_id
            ON fims.journal_entry_vouchers (LOWER(BTRIM(reference_id))) WHERE reference_id IS NOT NULL;
    END IF;
END $$;

COMMENT ON COLUMN fims.fund_tracking.reference_id IS 'The ID of the record in its own register: the SARO ID of a SARO, the NCA No. of an NCA, the Trust Fund No. of a Trust Fund, the OR No. of an OR, the NDRRMC ID of an NDRRMC record (was saro_id, was reference_number).';

COMMENT ON COLUMN fims.journal_entry_vouchers.reference_id IS 'The reference ID (fims.fund_tracking.reference_id — the SARO''s ID) of the SARO this JEV is for — the "SARO Reference No." on the Add / Edit JEV form; optional. Stored as text, not as a link to fund_tracking: no FK, no id, and the SARO need not exist (yet). The SARO Registry lists the JEV under the SARO with this ID (ignoring case) and shows the SARO''s NCA "+" only once the SARO has a JEV. NULL = none. (was saro_id)';
