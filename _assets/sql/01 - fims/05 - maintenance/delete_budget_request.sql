-- ============================================================
-- Delete ONE budget request (fims.budget_req) and everything connected to it, by its
-- budget_reference_number (e.g. 'BP-001').
--
-- WHAT CASCADES AUTOMATICALLY (already enforced by foreign keys):
--   fims.budget_req_program            ON DELETE CASCADE -> fims.budget_req
--   fims.budget_req_project            ON DELETE CASCADE -> fims.budget_req
--   fims.budget_line_items             ON DELETE CASCADE -> fims.budget_req
--   fims.budget_req_project_attachment ON DELETE CASCADE -> fims.budget_req
--   fims.budget_line_item_earmark             ON DELETE CASCADE -> fims.budget_line_items
--   fims.budget_line_item_revision_transaction ON DELETE CASCADE -> fims.budget_line_items
--
-- WHAT DOES NOT CASCADE (handled explicitly below):
--   fims.budget_revision.from_budget_line_item_id / to_budget_line_item_id have NO foreign key —
--   left alone they'd dangle. This script deletes those rows too.
--
-- SAFETY CHECK — refuses to run if any budget_allocation (CBA/RFA/LAA/CFA) has already been
-- Approved against this request's line items. Resolve that allocation first if it fires.
-- Only earmark rows with status 'active' or 'converted' count as blocking — both still represent
-- a live reservation/obligation (see fims.budget_line_item_earmark's own comment). A 'released' row
-- is leftover history from an allocation that was already deleted/freed and is not actually in the
-- way, so it must NOT block this delete (earlier versions of this script counted every status and
-- so refused to run even when nothing live was left).
-- ============================================================

-- ── PREVIEW (read-only) — run this first ──────────────────────────────────────────────────────
SELECT 'budget_req'                      AS table_name, COUNT(*) FROM fims.budget_req                      WHERE budget_reference_number = 'BP-001'
UNION ALL
SELECT 'budget_req_program',             COUNT(*) FROM fims.budget_req_program             WHERE budget_reference_number = 'BP-001'
UNION ALL
SELECT 'budget_req_project',             COUNT(*) FROM fims.budget_req_project             WHERE budget_reference_number = 'BP-001'
UNION ALL
SELECT 'budget_line_items',              COUNT(*) FROM fims.budget_line_items              WHERE budget_reference_number = 'BP-001'
UNION ALL
SELECT 'budget_req_project_attachment',  COUNT(*) FROM fims.budget_req_project_attachment  WHERE budget_reference_number = 'BP-001'
UNION ALL
SELECT 'budget_line_item_earmark (any status)', COUNT(*)
    FROM fims.budget_line_item_earmark ear
    JOIN fims.budget_line_items li ON li.budget_line_item_id = ear.budget_line_item_id
    WHERE li.budget_reference_number = 'BP-001'
UNION ALL
SELECT 'budget_line_item_earmark (active/converted — these are what actually block the delete below)', COUNT(*)
    FROM fims.budget_line_item_earmark ear
    JOIN fims.budget_line_items li ON li.budget_line_item_id = ear.budget_line_item_id
    WHERE li.budget_reference_number = 'BP-001'
      AND ear.status IN ('active', 'converted')
UNION ALL
SELECT 'budget_line_item_revision_transaction', COUNT(*)
    FROM fims.budget_line_item_revision_transaction t
    JOIN fims.budget_line_items li ON li.budget_line_item_id = t.budget_line_item_id
    WHERE li.budget_reference_number = 'BP-001'
UNION ALL
SELECT 'budget_revision (dangling from/to line)', COUNT(*)
    FROM fims.budget_revision r
    WHERE r.from_budget_line_item_id IN (SELECT budget_line_item_id FROM fims.budget_line_items WHERE budget_reference_number = 'BP-001')
       OR r.to_budget_line_item_id   IN (SELECT budget_line_item_id FROM fims.budget_line_items WHERE budget_reference_number = 'BP-001');

-- Which CBA/RFA/LAA/CFA (if any) would actually block the safety check below — only meaningful if
-- the 'active/converted' count above is > 0. A 'released' earmark's allocation is deliberately left
-- out here: that allocation is already resolved and isn't what's stopping the delete.
SELECT DISTINCT a.allocation_id, a.allocation_type, a.allocation_number, a.request_referrence_no, a.status_id, ear.status AS earmark_status
FROM fims.budget_line_item_earmark ear
JOIN fims.budget_line_items li ON li.budget_line_item_id = ear.budget_line_item_id
JOIN fims.budget_allocation a ON a.allocation_id = ear.allocation_id
WHERE li.budget_reference_number = 'BP-001'
  AND ear.status IN ('active', 'converted');

-- ── DELETE — run this after reviewing the preview above ───────────────────────────────────────
BEGIN;

DO $$
DECLARE
    blocking_count INTEGER;
BEGIN
    SELECT COUNT(*) INTO blocking_count
    FROM fims.budget_line_item_earmark ear
    JOIN fims.budget_line_items li ON li.budget_line_item_id = ear.budget_line_item_id
    WHERE li.budget_reference_number = 'BP-001'
      AND ear.status IN ('active', 'converted');

    IF blocking_count > 0 THEN
        RAISE EXCEPTION 'Refusing to delete %: % budget_line_item_earmark row(s) (status active/converted) still reference its line items (a CBA/RFA/LAA/CFA has been approved against this budget request). See the preview query above for which allocation(s) — resolve those first.',
            'BP-001', blocking_count;
    END IF;
END $$;

-- Not FK'd (see the note at the top) — would otherwise dangle.
DELETE FROM fims.budget_revision
WHERE from_budget_line_item_id IN (SELECT budget_line_item_id FROM fims.budget_line_items WHERE budget_reference_number = 'BP-001')
   OR to_budget_line_item_id   IN (SELECT budget_line_item_id FROM fims.budget_line_items WHERE budget_reference_number = 'BP-001');

-- Everything else cascades from this one DELETE — see the note at the top.
DELETE FROM fims.budget_req WHERE budget_reference_number = 'BP-001';

COMMIT;
