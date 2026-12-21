-- Administration Fee: the RFA FMD raises for an APPROVED billing's fee (admin-fee-page.php "Create RFA" → RFA/LAA Memo Request page
-- ?open=new&afee=<id> → memo-req-page.php mrq_onMemoSaved() → PATCH /admin-fee/billings/{id}/rfa → AdminFeeService::linkRfa()).
-- rfa_allocation_id = that RFA (fims.budget_allocation, allocation_type 'RFA'). The Admin Fee DV of the billing must cite exactly this RFA once it
-- is Approved, and the fee is charged against its balance (AdminFeeService::spendsFromSql()). A billing with no rfa_allocation_id whose Admin Fee DV
-- was made before this column keeps the old rule (the DV cites the billing DV's RFA and does not use its balance).
-- One RFA pays one billing (partial unique index). A deleted RFA (budget_allocation.deleted_at) is treated as none, so FMD can raise a new one.
-- Needs "01 - table/57 - fims_admin_fee.sql" and "01 - table/15 - fims_budget_allocation.sql". Safe to re-run.

ALTER TABLE fims.admin_fee_billings
    ADD COLUMN IF NOT EXISTS rfa_allocation_id INTEGER REFERENCES fims.budget_allocation (allocation_id) ON DELETE SET NULL;

CREATE UNIQUE INDEX IF NOT EXISTS uq_admin_fee_billings_rfa_allocation ON fims.admin_fee_billings (rfa_allocation_id) WHERE rfa_allocation_id IS NOT NULL;

COMMENT ON COLUMN fims.admin_fee_billings.rfa_allocation_id IS
    'The RFA FMD raised for this billing''s admin fee; the Admin Fee DV cites it and draws from its balance (one RFA per billing)';
