-- Movement Request form: a Linked DV (dv_id, optional — the Disbursement Voucher this movement
-- relates to) and, for Reversion-type requests only, an Expected Source of Reversion (free text —
-- where the funds to reverse/repay are expected to come from). The Justification field was
-- removed from the form at the same time; its column stays (already nullable, simply unused by
-- new requests) rather than being dropped, since existing PENDING/approved requests still carry it.
-- ADD CONSTRAINT has no IF NOT EXISTS of its own (unlike ADD COLUMN) — guarded with a DO block
-- instead so this is safe to run any number of times.
ALTER TABLE fims.cross_access_requests
    ADD COLUMN IF NOT EXISTS dv_id integer,
    ADD COLUMN IF NOT EXISTS expected_reversion_source text;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'fk_cross_access_requests_dv_id'
    ) THEN
        ALTER TABLE fims.cross_access_requests
            ADD CONSTRAINT fk_cross_access_requests_dv_id FOREIGN KEY (dv_id)
                REFERENCES fims.disbursement_vouchers(dv_id) ON DELETE SET NULL;
    END IF;
END $$;
