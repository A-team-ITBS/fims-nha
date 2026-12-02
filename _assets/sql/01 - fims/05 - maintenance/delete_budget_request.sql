-- ============================================================
-- Delete ONE budget request (fims.budget_req) and everything connected to it, by its
-- budget_reference_number (e.g. 'BP-001').
--
-- This whole "06 - maintenance" folder is EXCLUDED from install_system.js's automatic SQL run
-- (see its EXCLUDED_SQL_DIR_NAMES) — these are manual, parameterized utility scripts, run by hand
-- against one target budget_reference_number at a time, never part of the install/seed flow.
--
-- WHAT CASCADES AUTOMATICALLY (already enforced by foreign keys — see the migrations named below):
--   fims.budget_req_program            ON DELETE CASCADE -> fims.budget_req
--   fims.budget_req_project            ON DELETE CASCADE -> fims.budget_req
--   fims.budget_line_items             ON DELETE CASCADE -> fims.budget_req
--   fims.budget_req_project_attachment ON DELETE CASCADE -> fims.budget_req
--   (all four are FK'd straight to budget_req, not just transitively through budget_req_program
--    -- see "03 - alter_table/45 - budget_req_drop_request_type.sql"'s own note on this)
--   fims.budget_line_item_earmark             ON DELETE CASCADE -> fims.budget_line_items
--   fims.budget_line_item_revision_transaction ON DELETE CASCADE -> fims.budget_line_items
-- So a single `DELETE FROM fims.budget_req WHERE budget_reference_number = ...` already takes
-- every one of those with it.
--
-- WHAT DOES NOT CASCADE (handled explicitly below):
--   fims.budget_revision.from_budget_line_item_id / to_budget_line_item_id are PLAIN INTEGER
--   columns with NO foreign key at all (see "03 - alter_table/23 -
--   budget_revision_on_budget_reference_number.sql") — left alone, they'd dangle, pointing at a
--   budget_line_item_id that no longer exists. This script deletes those budget_revision rows too.
--
-- SAFETY CHECK — refuses to run if any budget_allocation (CBA / RFA / LAA / CFA) has already been
-- Approved against one of this budget request's own line items (fims.budget_line_item_earmark).
-- Deleting the budget request would cascade those earmark rows away, silently breaking a REAL,
-- still-existing memo request (it would keep believing it reserved budget that, after this, has no
-- record of ever being reserved). If this check fires, that memo request needs to be dealt with
-- first (e.g. deleted or re-pointed) — don't bypass this without understanding that consequence.
--
-- USAGE:
--   1. Edit the budget_reference_number below.
--   2. Run the PREVIEW block first (read-only) and look over the counts/rows.
--   3. Run the DELETE block. It is wrapped in its own transaction: if the safety check raises,
--      nothing is changed.
--   e.g.: psql -f "delete_budget_request.sql" -d fims
-- ============================================================

\set budget_ref 'BP-001'

-- ── PREVIEW (read-only) — run this first ──────────────────────────────────────────────────────
SELECT 'budget_req'                      AS table_name, COUNT(*) FROM fims.budget_req                      WHERE budget_reference_number = :'budget_ref'
UNION ALL
SELECT 'budget_req_program',             COUNT(*) FROM fims.budget_req_program             WHERE budget_reference_number = :'budget_ref'
UNION ALL
SELECT 'budget_req_project',             COUNT(*) FROM fims.budget_req_project             WHERE budget_reference_number = :'budget_ref'
UNION ALL
SELECT 'budget_line_items',              COUNT(*) FROM fims.budget_line_items              WHERE budget_reference_number = :'budget_ref'
UNION ALL
SELECT 'budget_req_project_attachment',  COUNT(*) FROM fims.budget_req_project_attachment  WHERE budget_reference_number = :'budget_ref'
UNION ALL
SELECT 'budget_line_item_earmark',       COUNT(*)
    FROM fims.budget_line_item_earmark ear
    JOIN fims.budget_line_items li ON li.budget_line_item_id = ear.budget_line_item_id
    WHERE li.budget_reference_number = :'budget_ref'
UNION ALL
SELECT 'budget_line_item_revision_transaction', COUNT(*)
    FROM fims.budget_line_item_revision_transaction t
    JOIN fims.budget_line_items li ON li.budget_line_item_id = t.budget_line_item_id
    WHERE li.budget_reference_number = :'budget_ref'
UNION ALL
SELECT 'budget_revision (dangling from/to line)', COUNT(*)
    FROM fims.budget_revision r
    WHERE r.from_budget_line_item_id IN (SELECT budget_line_item_id FROM fims.budget_line_items WHERE budget_reference_number = :'budget_ref')
       OR r.to_budget_line_item_id   IN (SELECT budget_line_item_id FROM fims.budget_line_items WHERE budget_reference_number = :'budget_ref');

-- Which CBA/RFA/LAA/CFA (if any) would be affected by the safety check below — only meaningful if
-- the 'budget_line_item_earmark' count above is > 0.
SELECT DISTINCT a.allocation_id, a.allocation_type, a.allocation_number, a.request_referrence_no, a.status_id
FROM fims.budget_line_item_earmark ear
JOIN fims.budget_line_items li ON li.budget_line_item_id = ear.budget_line_item_id
JOIN fims.budget_allocation a ON a.allocation_id = ear.allocation_id
WHERE li.budget_reference_number = :'budget_ref';

-- ── DELETE — run this after reviewing the preview above ───────────────────────────────────────
BEGIN;

DO $$
DECLARE
    blocking_count INTEGER;
BEGIN
    SELECT COUNT(*) INTO blocking_count
    FROM fims.budget_line_item_earmark ear
    JOIN fims.budget_line_items li ON li.budget_line_item_id = ear.budget_line_item_id
    WHERE li.budget_reference_number = :'budget_ref';

    IF blocking_count > 0 THEN
        RAISE EXCEPTION 'Refusing to delete %: % budget_line_item_earmark row(s) still reference its line items (a CBA/RFA/LAA/CFA has been approved against this budget request). See the preview query above for which allocation(s) — resolve those first.',
            :'budget_ref', blocking_count;
    END IF;
END $$;

-- Not FK'd (see the note at the top) — would otherwise dangle.
DELETE FROM fims.budget_revision
WHERE from_budget_line_item_id IN (SELECT budget_line_item_id FROM fims.budget_line_items WHERE budget_reference_number = :'budget_ref')
   OR to_budget_line_item_id   IN (SELECT budget_line_item_id FROM fims.budget_line_items WHERE budget_reference_number = :'budget_ref');

-- Everything else cascades from this one DELETE — see the note at the top.
DELETE FROM fims.budget_req WHERE budget_reference_number = :'budget_ref';

COMMIT;
