-- ============================================================================
-- Report Print Log — add an approval workflow.
-- Every print/download row (fims.report_print_log) now starts as 'pending' and must be
-- approved before it counts as the official record of what was printed; the Print History
-- grids filter to approved rows by default (see BalanceSheetPrintLogService::fetchAll).
-- Generic column added to the shared table (report_type-agnostic); wired into the UI for the
-- Trial Balance Print History page only for now (app/pages/trial-balance-print-history-page.php).
-- ============================================================================

ALTER TABLE fims.report_print_log
ADD COLUMN IF NOT EXISTS approval_status VARCHAR(20) NOT NULL DEFAULT 'pending',
ADD COLUMN IF NOT EXISTS approved_by INTEGER,
ADD COLUMN IF NOT EXISTS approved_by_name VARCHAR(255),
ADD COLUMN IF NOT EXISTS approved_at TIMESTAMP(6),
ADD COLUMN IF NOT EXISTS approval_remarks VARCHAR(500);

ALTER TABLE fims.report_print_log DROP CONSTRAINT IF EXISTS report_print_log_approval_status_check;
ALTER TABLE fims.report_print_log
ADD CONSTRAINT report_print_log_approval_status_check CHECK (approval_status IN ('pending', 'approved', 'rejected'));

CREATE INDEX IF NOT EXISTS idx_report_print_log_approval ON fims.report_print_log (report_type, approval_status);

COMMENT ON COLUMN fims.report_print_log.approval_status IS 'pending | approved | rejected — set on insert to pending; Print History approves/rejects it';
