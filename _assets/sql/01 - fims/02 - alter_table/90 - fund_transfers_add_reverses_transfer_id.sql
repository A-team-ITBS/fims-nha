-- A REVERSION movement (transfer_type = 'REVERSION') now explicitly records WHICH outstanding
-- temporary transfer it's reversing, instead of leaving that to be inferred from matching
-- to/from accounts + amounts + dates (the same "guess dressed up as a fact" problem already
-- fixed once for Collections/Deposits — see "89 - collection_reports_prevent_duplicate_lines.sql").
-- This is what CrossAccessService::getReversionMonitoring() uses to tell an is_temporary
-- transfer that's genuinely still outstanding apart from one that's already been reversed.

ALTER TABLE fims.fund_transfers ADD COLUMN IF NOT EXISTS reverses_transfer_id INTEGER;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conname = 'fk_fund_transfers_reverses_transfer_id'
          AND conrelid = 'fims.fund_transfers'::regclass
    ) THEN
        ALTER TABLE fims.fund_transfers ADD CONSTRAINT fk_fund_transfers_reverses_transfer_id
          FOREIGN KEY (reverses_transfer_id) REFERENCES fims.fund_transfers(fund_transfer_id);
    END IF;
END $$;

COMMENT ON COLUMN fims.fund_transfers.reverses_transfer_id IS 'For a REVERSION movement: the original is_temporary transfer this one reverses (self-referencing FK)';

CREATE INDEX IF NOT EXISTS idx_fund_transfers_reverses_transfer_id ON fims.fund_transfers (reverses_transfer_id);
