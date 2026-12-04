-- ============================================================
-- BACKFILL: fims.budget_line_items.component_id, derived from sub_component_id
-- component_id has no FK (see "02 - alter_table/06") and is filled independently of sub_component_id when a line
-- item is created, so the two can end up inconsistent — or component_id can end up pointing at a component_type
-- row that doesn't exist (e.g. a stale/bad id), which a LEFT JOIN silently turns into a blank Component in the
-- Memo Request form (budget-allocation-form.php's cobSelect()) with no indication anything is actually wrong.
--
-- sub_component_id is reliably set and displays correctly wherever this shows up, so it is used here as the
-- source of truth: every Sub-Component belongs to exactly one of the three Components, via the same fixed,
-- name-based three-way split SubComponentTypeService::fetchAlls() uses to filter the Sub-Component dropdown
-- (OTHER_CAPITAL_OUTLAY_NAMES / COE_NAMES; everything else defaults to Capital Outlay). This mirrors that split
-- exactly — keep the two in sync if that list ever changes.
--
-- Overwrites component_id on EVERY line item that has a sub_component_id (not just the blank/orphaned ones) —
-- sub_component_id is the authority here, so a line item whose component_id merely disagreed with it is fixed
-- too. Line items with no sub_component_id at all are left untouched (nothing to derive from).
-- Idempotent: safe to run any number of times.
-- ============================================================

UPDATE fims.budget_line_items li
SET component_id = ct.component_type_id,
    updated_at = CURRENT_TIMESTAMP
FROM fims.sub_component_type sct
JOIN fims.component_type ct
     ON ct.deleted_at IS NULL
    AND ct.name = (
        CASE
            WHEN UPPER(sct.name) IN ('EQUIPMENT OUTLAY', 'NHA BUILDING CONSTRUCTION AND REPAIR') THEN 'OTHER-CAPITAL OUTLAY'
            WHEN UPPER(sct.name) IN ('PERSONNEL SERVICES', 'MOOE') THEN 'COE'
            ELSE 'CAPITAL OUTLAY'
        END
    )
WHERE li.sub_component_id = sct.sub_component_type_id
  AND sct.deleted_at IS NULL
  AND (li.component_id IS DISTINCT FROM ct.component_type_id);
