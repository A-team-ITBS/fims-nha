-- ============================================================================
-- Bank Reconciliation approval workflow: Draft -> Prepared -> Reviewed -> Certified Correct.
--
-- The print format (Bank Reconciliation Statement) carries three sign-offs: Prepared by,
-- Reviewed by and Certified Correct. This records who signed each and when.
--
--   fims.bank_reconciliations.approval_status_id  -> fims.settings_status (status_for = 'bank_reconciliation')
--   prepared_by (already existed) / prepared_at, reviewed_by / reviewed_at, certified_by / certified_at
--
-- Statuses live in Settings Status like every other workflow. settings_status.next_actors says who may
-- act on a record that has REACHED that status, so:
--   DRAFT     -> the preparer marks it Prepared        (default: Accounting Officer)
--   PREPARED  -> the reviewer marks it Reviewed        (default: Accounting Section Chief)
--   REVIEWED  -> the certifier marks it Certified      (default: Accounting Division Manager)
--   CERTIFIED -> terminal
-- Change who may act by editing next_actors on these rows (userLevel by NAME, optional department,
-- optional "users" id list) — no code change. Superadmins (user level -1) can always act.
-- Reviewed and Certified are LOCKED (no edits / ticking / pairing) until returned to Draft.
--
-- Seeds use the same WHERE NOT EXISTS idempotent convention as the other settings_status files
-- (the table has no unique constraint on (name, status_for)); existing rows are never overwritten,
-- so a customised next_actors survives a re-run. Idempotent: safe to run more than once.
-- ============================================================================
ALTER TABLE fims.bank_reconciliations
    ADD COLUMN IF NOT EXISTS approval_status_id INTEGER REFERENCES fims.settings_status (id),
    ADD COLUMN IF NOT EXISTS prepared_at        TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS reviewed_by        INTEGER,
    ADD COLUMN IF NOT EXISTS reviewed_at        TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS certified_by       INTEGER,
    ADD COLUMN IF NOT EXISTS certified_at       TIMESTAMPTZ;

INSERT INTO fims.settings_status (name, status_for, color, next_actors)
SELECT 'DRAFT', 'bank_reconciliation', '#6B7280', '{"users": [], "userLevel": "Accounting Officer", "department": ""}'::jsonb
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'DRAFT' AND status_for = 'bank_reconciliation');

INSERT INTO fims.settings_status (name, status_for, color, next_actors)
SELECT 'PREPARED', 'bank_reconciliation', '#D97706', '{"users": [], "userLevel": "Accounting Section Chief", "department": ""}'::jsonb
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'PREPARED' AND status_for = 'bank_reconciliation');

INSERT INTO fims.settings_status (name, status_for, color, next_actors)
SELECT 'REVIEWED', 'bank_reconciliation', '#7C3AED', '{"users": [], "userLevel": "Accounting Division Manager", "department": ""}'::jsonb
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'REVIEWED' AND status_for = 'bank_reconciliation');

INSERT INTO fims.settings_status (name, status_for, color, next_actors)
SELECT 'CERTIFIED', 'bank_reconciliation', '#16A34A', NULL
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'CERTIFIED' AND status_for = 'bank_reconciliation');

-- Reconciliations saved before this migration start as DRAFT.
UPDATE fims.bank_reconciliations
   SET approval_status_id = (SELECT id FROM fims.settings_status WHERE name = 'DRAFT' AND status_for = 'bank_reconciliation' ORDER BY id LIMIT 1)
 WHERE approval_status_id IS NULL;

COMMENT ON COLUMN fims.bank_reconciliations.approval_status_id IS 'Approval workflow status (settings_status, status_for = bank_reconciliation): DRAFT -> PREPARED -> REVIEWED -> CERTIFIED. REVIEWED/CERTIFIED lock the reconciliation.';
