-- ============================================================================
-- Report Print Log approval workflow — fix actor order to follow the real NHA
-- Accounting hierarchy: Accounting Officer -> Section Chief -> Division Manager ->
-- Department Manager -> FSG (Financial Management Group).
--
-- Migration 113 had moved Prepare to "Accounting Department Manager" (4th in the
-- hierarchy), which put it ABOVE Review (Section Chief, 2nd) and Certify (Division
-- Manager, 3rd) — out of order. This restores Prepare to "Accounting Officer" (the
-- lowest/entry rank), so the 3-step workflow ascends correctly:
--   DRAFT     -> PREPARED  : Accounting Officer
--   PREPARED  -> REVIEWED  : Accounting Section Chief
--   REVIEWED  -> CERTIFIED : Accounting Division Manager
-- (Department Manager / FSG are not used by this 3-step workflow; only the bottom
-- three levels of the hierarchy sign off here.)
-- ============================================================================

UPDATE fims.settings_status
   SET next_actors = '{"users": [], "userLevel": "Accounting Officer", "department": ""}'::jsonb
 WHERE status_for = 'report_print_log' AND name = 'DRAFT';
