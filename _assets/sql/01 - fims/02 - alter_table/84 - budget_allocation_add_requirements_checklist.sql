-- CBA issuance requirements checklist ("Attached as Required: Original / Photocopy" per requirement item,
-- e.g. Board Approved COB, ABC/Project Profile, Cost Estimates, Annual Procurement Plan, Project Proposal,
-- Variation Order endorsement). CBA only — see BudgetAllocationService::normalize()/literal(),
-- budget-allocation-form.php (Requirements Checklist section) and memo-process-readone.php.
ALTER TABLE fims.budget_allocation
    ADD COLUMN IF NOT EXISTS requirements_checklist JSONB;

COMMENT ON COLUMN fims.budget_allocation.requirements_checklist IS
    'CBA issuance requirements checklist: { "<requirement id>": { "original": bool, "photocopy": bool } }. CBA only.';
