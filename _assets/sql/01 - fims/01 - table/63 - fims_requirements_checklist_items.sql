-- ============================================================
-- TABLE: fims.requirements_checklist_items
--
-- The "Requirements Checklist" shown on the Memo Request form (app/pages/form/budget-allocation-form.php,
-- CBA/RFA/LAA_REQUIREMENTS) and mirrored read-only on the Process/View modal
-- (app/pages/readone/memo-process-readone.php, MPR_CBA/RFA/LAA_REQUIREMENTS) — flat, numbered lists of
-- supporting documents, one list per doc_type, each row markable as Original / Photocopy (preparer) and FMD
-- Check (Budget Officer, while processing). Used to be three JS arrays hand-kept in step across those two
-- files; this table is now the single source both read from (app/services/RequirementsChecklistService.php,
-- app/routes/requirements_checklist.php), and an admin can add, reorder or retire an item without a code
-- change.
--
-- doc_type is deliberately NOT a DB-level enum (no CHECK constraint): CBA/RFA/LAA are seeded below, but this
-- table is meant to carry any other document's own checklist too (e.g. a Disbursement Voucher one, should
-- that get added later) without a migration — RequirementsChecklistService validates doc_type against its own
-- allowlist constant, which is a one-line change to extend.
--
-- item_key is the stable id a saved checklist's ticks key off
-- (budget_allocation.requirements_checklist / fmd_checklist JSON shape: {item_key: {original, photocopy,
-- fmd_check}}), unique per doc_type — never reused or repointed once anything may have been saved against it.
-- Retiring an item (status = 'INACTIVE') hides it from the form/modal without losing what was already ticked
-- on requests that already reference it; it is never hard-deleted.
-- ============================================================

CREATE TABLE IF NOT EXISTS fims.requirements_checklist_items (
    requirements_checklist_item_id SERIAL PRIMARY KEY,
    doc_type VARCHAR(10) NOT NULL,
    item_key VARCHAR(10) NOT NULL,
    label TEXT NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_by INTEGER
);

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'requirements_checklist_items_status_check') THEN
        ALTER TABLE fims.requirements_checklist_items
            ADD CONSTRAINT requirements_checklist_items_status_check CHECK (status IN ('ACTIVE', 'INACTIVE'));
    END IF;
END $$;

CREATE UNIQUE INDEX IF NOT EXISTS uq_requirements_checklist_items_type_key
    ON fims.requirements_checklist_items (doc_type, item_key);
CREATE INDEX IF NOT EXISTS idx_requirements_checklist_items_sort
    ON fims.requirements_checklist_items (doc_type, sort_order);

COMMENT ON TABLE fims.requirements_checklist_items IS 'Requirements Checklist items (CBA/RFA/LAA today, open to other doc types later), one row per document, admin-editable — replaces the old hand-kept JS arrays.';
COMMENT ON COLUMN fims.requirements_checklist_items.doc_type IS 'Which checklist this item belongs to (CBA, RFA, LAA, ...). Not DB-enforced — validated in RequirementsChecklistService against its own allowlist, so a new doc type needs no migration.';
COMMENT ON COLUMN fims.requirements_checklist_items.item_key IS 'Stable id a saved checklist''s ticks key off ({item_key: {original, photocopy, fmd_check}}), unique per doc_type. Never reused or changed once saved against — retire (status=INACTIVE) instead of deleting.';

-- Seed: the existing CBA / RFA / LAA checklists, unchanged in id/text/order, so no saved checklist's ticks move.
INSERT INTO fims.requirements_checklist_items (doc_type, item_key, label, sort_order, status) VALUES
    ('CBA', '1', 'The above Project is included in the Board Approved Corporate Operating Budget (COB) for CY %YEAR%', 10, 'ACTIVE'),
    ('CBA', '2', 'Approved Budget for the Contract (ABC) for Bid-Out Projects or Project Profile for Community Based Initiative Approach (CBIA)/LGU Implemented Projects', 20, 'ACTIVE'),
    ('CBA', '3', 'Cost Estimates (for Insurance Premium, Security/Janitorial Services, etc)', 30, 'ACTIVE'),
    ('CBA', '4', 'Management Approved Annual Procurement Plan', 40, 'ACTIVE'),
    ('CBA', '5', 'Project Proposal', 50, 'ACTIVE'),
    ('CBA', '6', 'For Variation Order (VO), endorsement from the HTTRD or POSDD', 60, 'ACTIVE'),

    ('RFA', '1', 'The above Project is included in the Board Approved Corporate Operating Budget (COB) for CY %YEAR%', 10, 'ACTIVE'),
    ('RFA', '2a', 'Issued CBA for the Project', 20, 'ACTIVE'),
    ('RFA', '2b', 'Notice of Award (NOA)', 30, 'ACTIVE'),
    ('RFA', '2c', 'Board Resolution', 40, 'ACTIVE'),
    ('RFA', '2d', 'Approved ABC/Project Proposal duly approved by the GM', 50, 'ACTIVE'),
    ('RFA', '4b', 'Notarized Memorandum of Agreement (MOA)', 60, 'ACTIVE'),
    ('RFA', '5a', 'Project Proposal duly approved by the Regional Manager', 70, 'ACTIVE'),
    ('RFA', '6a', 'Memorandum for funding to be approved by the General Manager', 80, 'ACTIVE'),

    ('LAA', '1', 'The above Project is included in the Board Approved Corporate Operating Budget (COB) for CY %YEAR%', 10, 'ACTIVE'),
    ('LAA', '2a', 'Issued CBA for the Project', 20, 'ACTIVE'),
    ('LAA', '2b', 'NOA', 30, 'ACTIVE'),
    ('LAA', '2c', 'Board Resolution', 40, 'ACTIVE'),
    ('LAA', '3c', 'Notarized MOA', 50, 'ACTIVE'),
    ('LAA', '4a', 'Project Proposal duly approved by the Regional Manager', 60, 'ACTIVE')
ON CONFLICT (doc_type, item_key) DO UPDATE SET label = EXCLUDED.label, sort_order = EXCLUDED.sort_order;
