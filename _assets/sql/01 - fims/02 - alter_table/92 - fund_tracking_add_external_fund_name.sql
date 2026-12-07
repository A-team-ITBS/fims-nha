-- ============================================================================
-- fims.fund_tracking — the NAME of an "Other External Funds" source.
--
-- On the Trust Fund form (trust-fund-form.php) Part 1's Fund Source offers TF - NGA, TF - LGU, NDRRMC and Other External Funds. "Other External Funds" is not one
-- fund but any fund from outside, so choosing it shows a field for the name of that external fund (e.g. a donor or a program). Typing a name nobody has used
-- yet adds a new external fund; one used before is offered in the list. Both end up here:
--   external_fund_name   VARCHAR(200)   the external fund's name. Set only while fund_source = 'OTHER_EXTERNAL' (the API requires it then and clears it otherwise);
--                                       NULL for every other record, and for any record saved before this column.
-- There is no table of external funds of its own: the list the form offers is the distinct names already on live records (GET /fund_tracking/external-funds).
--
-- Nullable, so every existing record stays valid. Safe to re-run.
-- Run this BEFORE deploying the API that reads it: baseSelect() selects the column, so until it exists EVERY fund_tracking read fails.
-- (Needs "91 - fund_tracking_add_funding_agreement_fields.sql", which adds fund_source.)
-- ============================================================================
ALTER TABLE fims.fund_tracking
    ADD COLUMN IF NOT EXISTS external_fund_name VARCHAR(200);

COMMENT ON COLUMN fims.fund_tracking.external_fund_name IS
    'Name of the external fund when fund_source = OTHER_EXTERNAL (Other External Funds) — typed on the Trust Fund form, or picked from the names used before. NULL for any other fund source.';

-- the form's list of external funds reads the distinct names, ignoring case
CREATE INDEX IF NOT EXISTS idx_fund_tracking_external_fund_name ON fims.fund_tracking (LOWER(external_fund_name)) WHERE external_fund_name IS NOT NULL;
