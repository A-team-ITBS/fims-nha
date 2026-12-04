-- Property Records -> Add Donated Asset: donations (PIS SERV 4) recorded with a Journal Entry Voucher.
-- A donation is ONE row of fims.property_records (po_number = its donation number DON-YYYY-MM-0001, line_transaction = the PAR items):
--   donation_details   JSONB  { donor_department, multiple_node_id (Deed of Donation and Acceptance),
--                              rc_code, date_acquired, purchase_orders[{po_no, po_date}], book_id, jev_id, jev_no, total_amount, accounts[{account_code, amount}] }
--   procured_by_dept   the PIS PROCURED_BY_DEPT code (e.g. R4, RIZ)      procured_by_dept_description   its meaning (the PIS dept_proj_desc)
-- A donation shows in the Property Records list once its JEV is APPROVED / POSTED.
ALTER TABLE fims.property_records
    ADD COLUMN IF NOT EXISTS donation_details JSONB,
    ADD COLUMN IF NOT EXISTS procured_by_dept VARCHAR(50),
    ADD COLUMN IF NOT EXISTS procured_by_dept_description VARCHAR(255);
CREATE INDEX IF NOT EXISTS idx_property_records_donated ON fims.property_records ((donation_details IS NOT NULL)) WHERE donation_details IS NOT NULL;
COMMENT ON COLUMN fims.property_records.donation_details IS 'A donated asset (PIS SERV 4): donor department, deed date, reference no., deed documents (multiple_node_id), rc_code, PO no./date, JEV';
COMMENT ON COLUMN fims.property_records.procured_by_dept IS 'PIS PROCURED_BY_DEPT code of a donation';
COMMENT ON COLUMN fims.property_records.procured_by_dept_description IS 'PIS dept_proj_desc (the meaning of procured_by_dept) of a donation';
