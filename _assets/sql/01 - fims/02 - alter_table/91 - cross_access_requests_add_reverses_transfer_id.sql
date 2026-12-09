-- A Movement Request for a REVERSION needs to carry which outstanding temporary transfer it
-- reverses through to approval time, same as fund_transfers.reverses_transfer_id itself
-- ("02 - alter_table/90") — CrossAccessService::approveMovementRequest() passes this straight
-- through to FtlaService::create() when the request is approved.

ALTER TABLE fims.cross_access_requests ADD COLUMN IF NOT EXISTS reverses_transfer_id INTEGER;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conname = 'fk_cross_access_requests_reverses_transfer_id'
          AND conrelid = 'fims.cross_access_requests'::regclass
    ) THEN
        ALTER TABLE fims.cross_access_requests ADD CONSTRAINT fk_cross_access_requests_reverses_transfer_id
          FOREIGN KEY (reverses_transfer_id) REFERENCES fims.fund_transfers(fund_transfer_id);
    END IF;
END $$;
