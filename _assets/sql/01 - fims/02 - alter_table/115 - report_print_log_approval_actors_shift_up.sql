-- ============================================================================
-- Report Print Log approval workflow — shift actors up one level in the hierarchy
-- (Accounting Officer -> Section Chief -> Division Manager -> Department Manager -> FSG):
--   DRAFT     -> PREPARED  : Accounting Section Chief     (was Accounting Officer)
--   PREPARED  -> REVIEWED  : Accounting Division Manager  (was Accounting Section Chief)
--   REVIEWED  -> CERTIFIED : Accounting Department Manager (was Accounting Division Manager)
-- Still a 3-step chain using 3 consecutive hierarchy levels; Accounting Officer and FSG
-- are not used by this workflow.
-- ============================================================================

UPDATE fims.settings_status
   SET next_actors = '{"users": [], "userLevel": "Accounting Section Chief", "department": ""}'::jsonb
 WHERE status_for = 'report_print_log' AND name = 'DRAFT';

UPDATE fims.settings_status
   SET next_actors = '{"users": [], "userLevel": "Accounting Division Manager", "department": ""}'::jsonb
 WHERE status_for = 'report_print_log' AND name = 'PREPARED';

UPDATE fims.settings_status
   SET next_actors = '{"users": [], "userLevel": "Accounting Department Manager", "department": ""}'::jsonb
 WHERE status_for = 'report_print_log' AND name = 'REVIEWED';
