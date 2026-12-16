-- ============================================================================
-- Report Print Log — an audit trail of printed financial statements.
-- One row is written each time a user explicitly PRINTS or DOWNLOADS a report
-- (today: the Balance Sheet / Statement of Financial Position). Each row keeps a
-- full JSONB snapshot of the exact figures that were on the page when printed,
-- plus a sha256 checksum of those figures. Later the Balance Sheet Print History
-- page can re-pull the live figures for the same filters and compare them against
-- the stored snapshot to tell whether anything was edited after the copy was
-- printed. Write-once (an audit trail): rows are never updated.
--   report_type  'BS' for now (kept generic so other reports can reuse the table)
--   snapshot     { report_type, fiscal_year, book_id, view_mode, period_from,
--                  period_to, title_lines, columns, rows:[{kind,title,values}] }
--   checksum     sha256 of the canonical columns+rows (see BalanceSheetPrintLogService::checksum)
-- ============================================================================

CREATE TABLE IF NOT EXISTS fims.report_print_log();
ALTER TABLE fims.report_print_log
ADD COLUMN IF NOT EXISTS print_log_id BIGSERIAL PRIMARY KEY,
ADD COLUMN IF NOT EXISTS report_type VARCHAR(20) NOT NULL DEFAULT 'BS',
ADD COLUMN IF NOT EXISTS report_title VARCHAR(255),
ADD COLUMN IF NOT EXISTS fiscal_year INTEGER,
ADD COLUMN IF NOT EXISTS book_id INTEGER,
ADD COLUMN IF NOT EXISTS view_mode VARCHAR(30),      -- consolidated | detailed | condensed
ADD COLUMN IF NOT EXISTS period_from DATE,
ADD COLUMN IF NOT EXISTS period_to DATE,
ADD COLUMN IF NOT EXISTS format VARCHAR(10) NOT NULL DEFAULT 'pdf',   -- pdf | xlsx
ADD COLUMN IF NOT EXISTS action VARCHAR(10) NOT NULL DEFAULT 'print', -- print | download
ADD COLUMN IF NOT EXISTS checksum VARCHAR(64) NOT NULL,
ADD COLUMN IF NOT EXISTS snapshot JSONB NOT NULL,
ADD COLUMN IF NOT EXISTS printed_by INTEGER,
ADD COLUMN IF NOT EXISTS printed_by_name VARCHAR(255),
ADD COLUMN IF NOT EXISTS ip_address VARCHAR(64),
ADD COLUMN IF NOT EXISTS printed_at TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP;

COMMENT ON TABLE fims.report_print_log IS 'Audit trail of printed/downloaded financial statements — stores a figure snapshot + checksum per print so edits made after printing can be detected';

CREATE INDEX IF NOT EXISTS idx_report_print_log_type_year ON fims.report_print_log (report_type, fiscal_year);
CREATE INDEX IF NOT EXISTS idx_report_print_log_printed_at ON fims.report_print_log (printed_at DESC);
