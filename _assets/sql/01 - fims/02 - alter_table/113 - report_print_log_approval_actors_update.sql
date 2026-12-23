-- ============================================================================
-- Report Print Log approval workflow — change who may PREPARE a print.
-- Was "Accounting Officer" (migration 112's default); now "Accounting Department Manager".
-- Review (Accounting Section Chief) and Certify (Accounting Division Manager) are unchanged.
-- ============================================================================

UPDATE fims.settings_status
   SET next_actors = '{"users": [], "userLevel": "Accounting Department Manager", "department": ""}'::jsonb
 WHERE status_for = 'report_print_log' AND name = 'DRAFT';
