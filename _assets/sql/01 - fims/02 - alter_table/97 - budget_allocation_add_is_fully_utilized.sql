-- ============================================================
-- ALTER: fims.budget_allocation (the Memo Request page)
-- Adds is_fully_utilized BOOLEAN (default FALSE) — a CBA an FMD reviewer / superadmin has marked as fully
-- utilized: its funds are considered spent, so it is no longer offered as a Parent CBA when creating an
-- RFA or LAA (see BudgetAllocationService::fetchAlls() exclude_fully_utilized filter and the parent-CBA
-- validation in validateReferences()). Setting it also releases whatever the CBA never drew into an
-- RFA/LAA — both the COB line's held earmark (BudgetLineItemService::releaseUnusedCbaRemainder()) and the
-- CBA's own SARO charge (BudgetAllocationService::syncSaroLedger() — the un-drawn amount comes off the
-- SARO's ledger the same way an edit or delete already does, via its existing diff-based charge logic).
-- One-way in the UI (Memo Requests list "Fully Utilized" action, CBA rows only, Approved only) — no Undo.
-- RFA / LAA never have this column set — it is CBA-only, same as is_bidding's own existing column.
-- Safe to re-run.
-- ============================================================

ALTER TABLE fims.budget_allocation
    ADD COLUMN IF NOT EXISTS is_fully_utilized BOOLEAN NOT NULL DEFAULT FALSE;

COMMENT ON COLUMN fims.budget_allocation.is_fully_utilized IS 'A CBA marked fully utilized (FMD / superadmin only, one-way): excluded from the Parent CBA picker, releases its unused COB earmark and SARO charge. CBA only — never set on an RFA/LAA.';
