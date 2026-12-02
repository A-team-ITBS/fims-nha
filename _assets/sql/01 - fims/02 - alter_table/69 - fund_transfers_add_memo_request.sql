-- FTLA Request Memo saved as a Draft FTLA (ftla-page.php "FTLA Request Memo" → Save Draft / Submit to Treasury).
-- The memo's own fields already live on fims.fund_transfers (for_name / for_title / thru_name / thru_title / subject /
-- signatory_name_memo / signatory_position_memo / purpose / transfer_amount / to_bank_account_id / rfa_id / laa_id;
-- rfa_date and laa_fiscal_year in the signatories jsonb). These columns mark an FTLA that was started from a memo:
--   memo_status NULL       = an ordinary FTLA (made with the FTLA form)
--               'DRAFT'     = the memo is saved and still editable by its preparer
--               'SUBMITTED' = the memo is sent to Treasury (locked); the FTLA itself stays DRAFT until Treasury completes it
--                             (debit account, transfer type, DVs) in the FTLA form and submits it into the FTLA chain.

ALTER TABLE fims.fund_transfers ADD COLUMN IF NOT EXISTS memo_status       VARCHAR(20);
ALTER TABLE fims.fund_transfers ADD COLUMN IF NOT EXISTS memo_submitted_at TIMESTAMP;
ALTER TABLE fims.fund_transfers ADD COLUMN IF NOT EXISTS memo_submitted_by INTEGER;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fund_transfers_memo_status_chk') THEN
        ALTER TABLE fims.fund_transfers
            ADD CONSTRAINT fund_transfers_memo_status_chk CHECK (memo_status IS NULL OR memo_status IN ('DRAFT', 'SUBMITTED'));
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_fund_transfers_memo_status ON fims.fund_transfers (memo_status) WHERE memo_status IS NOT NULL;

COMMENT ON COLUMN fims.fund_transfers.memo_status       IS 'NULL = ordinary FTLA; DRAFT / SUBMITTED = started from an FTLA Request Memo (ftla-page.php) — SUBMITTED = sent to Treasury, locked';
COMMENT ON COLUMN fims.fund_transfers.memo_submitted_at IS 'When the FTLA Request Memo was submitted to Treasury';
COMMENT ON COLUMN fims.fund_transfers.memo_submitted_by IS 'uac user who submitted the FTLA Request Memo';
