-- ============================================================
-- ALTER: fims.journal_entry_voucher_lines, fims.general_ledger
-- Adds project_code (the project the entry belongs to, fims.project.project_code) to the JEV lines and the General Ledger.
-- It is set for the lines of an Infrastructure (IAR module) JEV that touch:
--   WIP   1-04-03-020-01 … -05
--   CIP   1-06-99-010, 1-06-99-020 (+ -01 … -04), 1-06-99-030
--   the permanent accounts a CIP project is transferred to:
--         1-06-04-010, 1-06-09-020, 1-06-01-010, 1-06-04-990-03, 1-06-02-990-02, 1-05-01-010, 1-05-01-020 (and the MPLC accounts)
-- for the recording JEV and for the Transfer JEV; GeneralLedgerService::postJev() copies it from the line to the General Ledger.
-- Nullable: every other entry has none (no backfill: older entries simply keep it empty). Idempotent.
-- ============================================================

ALTER TABLE fims.journal_entry_voucher_lines ADD COLUMN IF NOT EXISTS project_code VARCHAR(50);
ALTER TABLE fims.general_ledger              ADD COLUMN IF NOT EXISTS project_code VARCHAR(50);

CREATE INDEX IF NOT EXISTS idx_journal_entry_voucher_lines_project_code ON fims.journal_entry_voucher_lines (project_code);
CREATE INDEX IF NOT EXISTS idx_general_ledger_project_code              ON fims.general_ledger (project_code);
