-- Regional Operating Cash Advance — the region's Confirmation of Receipt, one per release (fims.cash_advance_releases).
-- Once the DV that releases an LAA's cash is RELEASED the release is "For Confirmation"; the region then records the
-- actual date the cash was credited to its bank account and the actual amount received, and certifies it. Only then
-- may the region utilize that cash. These columns ARE the confirmation (and the source of the Regional Cash in Bank
-- Register's receipts): NULL confirmed_at = not confirmed yet.
ALTER TABLE fims.cash_advance_releases
    ADD COLUMN IF NOT EXISTS confirmed_at          TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS confirmed_by          INTEGER,
    ADD COLUMN IF NOT EXISTS date_credited         DATE,
    ADD COLUMN IF NOT EXISTS amount_received       NUMERIC(18,2),
    ADD COLUMN IF NOT EXISTS confirmation_remarks  TEXT;

COMMENT ON COLUMN fims.cash_advance_releases.date_credited IS 'Actual date the cash was credited to the region''s bank account (Confirmation of Receipt)';
COMMENT ON COLUMN fims.cash_advance_releases.amount_received IS 'Actual amount received (Confirmation of Receipt)';
