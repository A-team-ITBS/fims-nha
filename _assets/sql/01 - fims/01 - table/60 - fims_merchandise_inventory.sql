-- ============================================================================
-- fims.merchandise_inventory — what was RECORDED from the Sales Register of the Merchandise Inventory page
--
-- Merchandise Inventory page → tab "Sales Register" lists the awards of LIBIS (GET /fims/lot-sales); the user ticks the awards and presses "Record selected awards to Sales Register": a pro-forma JEV
-- (Credit the Completed Development for Sale account with the TOTAL SELLING PRICE, Debit the accounts the user enters; particulars "Cost of Sales: 42 accounts; 849 sq. m.") is submitted, and ONE row
-- per submission is saved here — only the TOTALS, like the JEV:
--   type_of_merchandise   what the row is: 'SR-AWARDED' = awards of the Sales Register (the type of the merchandise the other registers will add later)
--   total_no_accounts     the number of accounts (awardees) of all the lots
--   total_area            the area of all the lots (sq. m.)
--   total_selling_price   the total selling price of all the lots (= the Credit of the JEV)
--   common_codes          TEXT: the common codes of the lots recorded, separated by commas — the Sales Register hides every lot found here, so a lot is recorded once and no longer shows in the list
-- plus swa_id / project_code (the Merchandise Inventory record the awards are disposed from — the Ledger Card), jev_id (the JEV they were taken up in) and who / when.
-- A batch only counts in the Ledger Card / the balances of the list once its JEV is APPROVED / POSTED.
-- Idempotent (IF NOT EXISTS).
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.merchandise_inventory (
    merchandise_inventory_id  BIGSERIAL PRIMARY KEY,
    type_of_merchandise       VARCHAR(30)   NOT NULL DEFAULT 'SR-AWARDED',
    total_no_accounts         INTEGER       NOT NULL DEFAULT 0,
    total_area                NUMERIC(16,2) NOT NULL DEFAULT 0,
    total_selling_price       NUMERIC(18,2) NOT NULL DEFAULT 0,
    common_codes              TEXT,
    line_transaction          JSONB,
    swa_id                    INTEGER,
    project_code              VARCHAR(100),
    jev_id                    INTEGER,
    recorded_by               INTEGER,
    recorded_at               TIMESTAMPTZ   NOT NULL DEFAULT now()
);
ALTER TABLE fims.merchandise_inventory ADD COLUMN IF NOT EXISTS line_transaction JSONB;
COMMENT ON COLUMN fims.merchandise_inventory.line_transaction IS 'The uploaded Sales Register / Cancellation / TSP / Adjustment line (JSONB array with one object: project, project_ref, rc, sr_ref, period, sale_date, amounts, entries); NULL for the batch rows. common_codes stays empty for these rows';
DROP INDEX IF EXISTS fims.idx_merchandise_inventory_common_codes;
ALTER TABLE fims.merchandise_inventory ALTER COLUMN common_codes DROP DEFAULT, ALTER COLUMN common_codes DROP NOT NULL;
ALTER TABLE fims.merchandise_inventory ALTER COLUMN common_codes TYPE TEXT USING NULLIF(translate(common_codes::text, '[]" ', ''), '');
CREATE INDEX IF NOT EXISTS idx_merchandise_inventory_swa_id ON fims.merchandise_inventory (swa_id);
CREATE INDEX IF NOT EXISTS idx_merchandise_inventory_type ON fims.merchandise_inventory (type_of_merchandise);
CREATE INDEX IF NOT EXISTS idx_merchandise_inventory_jev_id ON fims.merchandise_inventory (jev_id);

COMMENT ON TABLE  fims.merchandise_inventory IS 'Totals of what was recorded from the Sales Register of the Merchandise Inventory page (one row per submitted pro-forma JEV)';
COMMENT ON COLUMN fims.merchandise_inventory.type_of_merchandise IS 'SR-AWARDED = awards of the Sales Register; SR-CANCELLATION = cancellations of sales (Sales Adjustment)';
COMMENT ON COLUMN fims.merchandise_inventory.common_codes IS 'The common codes recorded, separated by commas — those lots no longer show in the Sales Register list';
COMMENT ON COLUMN fims.merchandise_inventory.swa_id IS 'The Merchandise Inventory record (fims.statement_work_accomplishments, Completed Development for Sale - Land / Building) the awards are disposed from: the LEDGER CARD of the project (disposable area / project cost, minus these dispositions = the balance) and its Area / Units and Total Amount on the list';
COMMENT ON COLUMN fims.merchandise_inventory.project_code IS 'The Project Code (the LIBIS project code = the Project Reference) the batch was recorded for';
COMMENT ON COLUMN fims.merchandise_inventory.jev_id IS 'The journal entry voucher (fims.journal_entry_vouchers) they were taken up in';