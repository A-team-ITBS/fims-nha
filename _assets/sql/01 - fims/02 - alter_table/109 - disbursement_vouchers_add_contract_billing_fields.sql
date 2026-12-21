-- ============================================================================
-- fims.disbursement_vouchers — links a DV to the Infrastructure contract it
-- pays against, and carries the per-billing labeling the "Status of Payment on
-- Contracts" report needs (period covered / % of accomplishment / whether this
-- row is the advance/mobilization payment vs a regular progress billing).
--
-- The contract itself is NOT a new table — it is
-- fims.statement_work_accomplishments (SWA), the existing Infrastructure IAR
-- record that already carries the contract text, dates and duration per
-- approved Infrastructure RFA (see "01 - table/50 -
-- fims_statement_work_accomplishments.sql"). Contractor/project/cost figures
-- are read live through its allocation_id -> fims.budget_allocation -> vendor
-- /project/program, the same way InfraIarService.php reads them — see
-- StatusOfPaymentService.php, which reuses InfraIarService::fetchById() for
-- that join instead of re-deriving it.
--
-- swa_id is only ever set when the DV is also is_billing = TRUE (see
-- "02 - alter_table/97 - disbursement_vouchers_add_is_billing.sql") — a plain
-- vendor DV with no contract keeps this NULL. is_mobilization distinguishes the
-- one advance-payment row per contract from the regular billing rows, since the
-- report totals (REGION row) exclude the advance payment from the billing sum
-- and track it separately (Balance of Advance Payment). is_retention_release
-- is excluded the same way (it pays back withheld retention, not new billing).
-- ============================================================================
ALTER TABLE fims.disbursement_vouchers
    ADD COLUMN IF NOT EXISTS swa_id                     INTEGER REFERENCES fims.statement_work_accomplishments(swa_id),
    ADD COLUMN IF NOT EXISTS is_mobilization            BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS is_retention_release        BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS billing_label              VARCHAR(100), -- e.g. 'First Billing', 'Second Billing', 'Release of Retention'
    ADD COLUMN IF NOT EXISTS percentage_accomplishment  NUMERIC(5,2);

COMMENT ON COLUMN fims.disbursement_vouchers.swa_id IS 'fims.statement_work_accomplishments.swa_id this billing/advance payment is drawn against; NULL for non-contract DVs';
COMMENT ON COLUMN fims.disbursement_vouchers.is_mobilization IS 'TRUE for the single advance/mobilization payment DV of a contract; FALSE for regular progress billings';
COMMENT ON COLUMN fims.disbursement_vouchers.is_retention_release IS 'TRUE for the DV that pays back previously withheld retention after contract completion — like is_mobilization, excluded from the REGION progress-billing totals (it is not new contract billing)';
COMMENT ON COLUMN fims.disbursement_vouchers.billing_label IS 'Free-text period-covered label shown on the Status of Payment on Contracts report (e.g. "First Billing")';

CREATE INDEX IF NOT EXISTS idx_disbursement_vouchers_swa_id ON fims.disbursement_vouchers (swa_id);

-- A second non-tax deduction type: recoupment of the advance/mobilization payment, applied
-- against progress billings alongside (or instead of) retention. Same table/shape as RETENTION
-- (see "01 - table/20 - fims_deduction_types.sql" / "21 - fims_disbursement_voucher_deductions.sql").
INSERT INTO fims.deduction_types (code, name, description) VALUES
    ('RECOUPMENT', 'Recoupment', 'Advance/mobilization payment recouped against a progress billing')
ON CONFLICT (code) DO UPDATE SET
    name        = EXCLUDED.name,
    description = EXCLUDED.description;
