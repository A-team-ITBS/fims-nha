-- ============================================================================
-- ALTER: fims.journal_entry_vouchers — the SARO ID a Journal Entry Voucher is for
--
-- The Add / Edit JEV form (journal-entry-voucher.php) has a "SARO Reference No." field: a searchable dropdown of the SAROs that have no JEV yet, where a SARO
-- ID that is not in the list can be typed too. What is saved on the JEV is the SARO ID itself — text — in:
--   saro_id  VARCHAR(225) NULL  — the SARO ID. NULL = not connected to a SARO (optional on the form, and every JEV made before this column has none).
--
-- NOT a link to fund_tracking: no foreign key, no id column, no link table — just the SARO ID on the JEV row, so a JEV reads "SARO-xxxx" without a join.
-- The SARO does not have to exist: a JEV can be saved with a SARO ID that has not been entered in the SARO Registry yet (when a live SARO already has that
-- ID, DisbursementVoucherService stores it as that SARO spells it). Matching to a SARO is by the text, ignoring case and surrounding spaces.
--
-- What reads it:
--   * the SARO Registry (saro-registry-page.php) — a SARO lists the JEVs whose saro_id is its own SARO ID (`jev_count`, `jevs` on /fund_tracking/list and
--     /fund_tracking/read/{id}) — including a JEV saved before the SARO was entered —, and the "+" that files an NCA under a SARO is shown only for a SARO
--     that has at least one JEV;
--   * the JEV form's dropdown — a SARO that already has a JEV is not suggested again (GET /voucher/journal-entry/saros);
--   * the SARO form (form/saro-processing-form.php) — typing a SARO ID that a JEV carries fills the SARO's Amount with that JEV's amount
--     (GET /fund_tracking/jev-amount);
--   * the JEV register — shows the SARO ID under the JEV number.
--
-- Idempotent: safe to run any number of times, on any environment. No backfill: a JEV made before this has no SARO ID to carry over.
-- RENAMED by "89 - fund_tracking_rename_saro_id_to_reference_id.sql": the column is `reference_id` from then on (it holds the same ID text as
-- fims.fund_tracking.reference_id). This file still adds it as `saro_id` — 89 renames it straight after — and does nothing in a database that has been renamed already
-- (the installer runs every file again, in order). Read `saro_id` above as `reference_id` in anything written after 89.
-- Run this BEFORE deploying the API that reads / writes it.
-- ============================================================================

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                    WHERE table_schema = 'fims' AND table_name = 'journal_entry_vouchers' AND column_name IN ('saro_id', 'reference_id')) THEN
        ALTER TABLE fims.journal_entry_vouchers ADD COLUMN saro_id VARCHAR(225);
    END IF;

    -- only while the column still has this file's name (89 gives the comment and the index their new names)
    IF EXISTS (SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'fims' AND table_name = 'journal_entry_vouchers' AND column_name = 'saro_id') THEN
        COMMENT ON COLUMN fims.journal_entry_vouchers.saro_id IS 'The SARO ID (the SARO''s reference number text, as in fims.fund_tracking.saro_id) this JEV is for — the "SARO Reference No." on the Add / Edit JEV form; optional. Stored as text, not as a link to fund_tracking: no FK, no id, and the SARO need not exist (yet). The SARO Registry lists the JEV under the SARO with this ID (ignoring case) and shows the SARO''s NCA "+" only once the SARO has a JEV. NULL = none.';

        -- looked up by the SARO ID ignoring case and spaces (the registry's jev_count / jevs, the dropdown's "already has a JEV")
        CREATE INDEX IF NOT EXISTS idx_journal_entry_vouchers_saro_id
            ON fims.journal_entry_vouchers (LOWER(BTRIM(saro_id))) WHERE saro_id IS NOT NULL;
    END IF;
END $$;
