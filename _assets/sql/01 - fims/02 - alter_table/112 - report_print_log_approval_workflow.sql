-- ============================================================================
-- Report Print Log — replace the single Pending/Approved/Rejected gate (migration 111) with a
-- proper multi-step approval chain, same shape as Bank Reconciliation's:
--   DRAFT -> PREPARED -> REVIEWED -> CERTIFIED
-- Statuses live in fims.settings_status (status_for = 'report_print_log'); a status's next_actors
-- says who may act on a row that has REACHED it (userLevel BY NAME, optional department, optional
-- users[]). Change who may act by editing next_actors — no code change. Superadmin (-1) always
-- passes. CERTIFIED is terminal — that's what counts as "the approved print" (Print History grids
-- default to showing only CERTIFIED rows; see BalanceSheetPrintLogService).
--
-- Generic column added to the shared table (report_type-agnostic, like 111 was); wired into the UI
-- for the Trial Balance Print History page only for now (app/pages/trial-balance-print-history-page.php).
-- ============================================================================

ALTER TABLE fims.report_print_log DROP CONSTRAINT IF EXISTS report_print_log_approval_status_check;
ALTER TABLE fims.report_print_log
    DROP COLUMN IF EXISTS approval_status,
    DROP COLUMN IF EXISTS approved_by,
    DROP COLUMN IF EXISTS approved_by_name,
    DROP COLUMN IF EXISTS approved_at,
    DROP COLUMN IF EXISTS approval_remarks;
DROP INDEX IF EXISTS idx_report_print_log_approval;

ALTER TABLE fims.report_print_log
    ADD COLUMN IF NOT EXISTS approval_status_id INTEGER REFERENCES fims.settings_status (id),
    ADD COLUMN IF NOT EXISTS prepared_by  INTEGER,
    ADD COLUMN IF NOT EXISTS prepared_at  TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS reviewed_by  INTEGER,
    ADD COLUMN IF NOT EXISTS reviewed_at  TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS certified_by INTEGER,
    ADD COLUMN IF NOT EXISTS certified_at TIMESTAMPTZ;

INSERT INTO fims.settings_status (name, status_for, color, next_actors)
SELECT 'DRAFT', 'report_print_log', '#6B7280', '{"users": [], "userLevel": "Accounting Officer", "department": ""}'::jsonb
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'DRAFT' AND status_for = 'report_print_log');

INSERT INTO fims.settings_status (name, status_for, color, next_actors)
SELECT 'PREPARED', 'report_print_log', '#D97706', '{"users": [], "userLevel": "Accounting Section Chief", "department": ""}'::jsonb
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'PREPARED' AND status_for = 'report_print_log');

INSERT INTO fims.settings_status (name, status_for, color, next_actors)
SELECT 'REVIEWED', 'report_print_log', '#7C3AED', '{"users": [], "userLevel": "Accounting Division Manager", "department": ""}'::jsonb
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'REVIEWED' AND status_for = 'report_print_log');

INSERT INTO fims.settings_status (name, status_for, color, next_actors)
SELECT 'CERTIFIED', 'report_print_log', '#16A34A', NULL
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'CERTIFIED' AND status_for = 'report_print_log');

-- Rows recorded before this migration (or before 111) start fresh at DRAFT.
UPDATE fims.report_print_log
   SET approval_status_id = (SELECT id FROM fims.settings_status WHERE name = 'DRAFT' AND status_for = 'report_print_log' ORDER BY id LIMIT 1)
 WHERE approval_status_id IS NULL;

CREATE INDEX IF NOT EXISTS idx_report_print_log_approval ON fims.report_print_log (report_type, approval_status_id);

COMMENT ON COLUMN fims.report_print_log.approval_status_id IS 'Approval workflow status (settings_status, status_for = report_print_log): DRAFT -> PREPARED -> REVIEWED -> CERTIFIED. Only CERTIFIED counts as approved.';
