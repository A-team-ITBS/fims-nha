-- Administration Fee billings collected through an FTLA Request Memo (admin-fee-page.php "Create FTLA Request Memo" → ftla-page.php
-- "Submit to Treasury" → FtlaService::saveMemo() → AdminFeeService::linkMemo()).
-- fund_transfer_id = the memo's FTLA (fims.fund_transfers, saved as a Draft FTLA). While that FTLA is not CANCELLED the billing is
-- "In FTLA" and leaves the Collect Admin Fee list (no Admin Fee DV and no second memo for it); a CANCELLED FTLA frees it again
-- (the link is kept as history and simply ignored). It shows "Collected" once the FTLA is COMPLETED.
-- Needs "69 - fund_transfers_add_memo_request.sql" (the memo columns) and "01 - table/57 - fims_admin_fee.sql".

ALTER TABLE fims.admin_fee_billings
    ADD COLUMN IF NOT EXISTS fund_transfer_id INTEGER REFERENCES fims.fund_transfers (fund_transfer_id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_admin_fee_billings_fund_transfer ON fims.admin_fee_billings (fund_transfer_id) WHERE fund_transfer_id IS NOT NULL;

COMMENT ON COLUMN fims.admin_fee_billings.fund_transfer_id IS
    'The FTLA Request Memo (Draft FTLA) that requests this billing''s fee from Treasury; ignored when that FTLA is CANCELLED';
