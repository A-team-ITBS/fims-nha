-- Infrastructure IAR -> "Add Donated Asset": a donated asset is recorded on fims.statement_work_accomplishments like an infrastructure project, but it is NOT
-- based on an RFA (allocation_id is empty) and has no started date / progress. Its own details are kept in ONE JSONB column instead of new columns:
--   donation_details = { "description": the Donation Name (one long text: what was donated and by whom), "location", "rc_id": the responsibility center,
--                        "multiple_node_id": its documents (Certification of Donation ...: fims.file_attachments) }
-- A row is a donated asset when donation_details IS NOT NULL. The existing columns are reused: completion_date_revised = the DONATED DATE, total_land_area, tct_number,
-- line_transaction (its ONE permanent fixed-asset account entry), transfer_line / category (set when its pro-forma JEV is submitted, like a transfer).
-- There is no pro-forma: saving creates its JEV (Debit the fixed-asset account, Credit 4-04-02-020 Donations in Kind, in the book chosen in the form) and sends it for approval;
-- once that JEV is approved the asset shows on the Fixed Assets page. Re-runnable.
ALTER TABLE fims.statement_work_accomplishments ALTER COLUMN allocation_id DROP NOT NULL;
ALTER TABLE fims.statement_work_accomplishments ADD COLUMN IF NOT EXISTS donation_details JSONB;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_swa_allocation_or_donated') THEN
        ALTER TABLE fims.statement_work_accomplishments
            ADD CONSTRAINT chk_swa_allocation_or_donated CHECK (donation_details IS NOT NULL OR allocation_id IS NOT NULL);
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_swa_donated ON fims.statement_work_accomplishments ((donation_details IS NOT NULL)) WHERE donation_details IS NOT NULL;
COMMENT ON COLUMN fims.statement_work_accomplishments.donation_details IS 'Donated asset (Infrastructure IAR > Add Donated Asset), no RFA: {description (donation name), location, rc_id, multiple_node_id}; NULL for an RFA-based record';
