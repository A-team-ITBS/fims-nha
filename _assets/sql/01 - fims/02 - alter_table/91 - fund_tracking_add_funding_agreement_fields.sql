-- ============================================================================
-- fims.fund_tracking — Part 1 (General Information) of a fund received other than a SARO: a Trust Fund or an NDRRMC record.
--
-- The Funding Registry's Trust Fund form (trust-fund-form.php) is now also the NDRRMC form, and both record the funding agreement the money came under:
--   Reference ID               reference_id  (already there)
--   Fiscal Year                fiscal_year   (already there)
--   Fund Source                fund_source             TF_NGA | TF_LGU | NDRRMC | OTHER_EXTERNAL          (TF - NGA, TF - LGU, NDRRMC, Other External Funds)
--   Funding Agency             agency_name   (already there — typed, or picked from fims.agency)
--   Type of Funding Authority  funding_authority_type  MOA | FUND_TRANSFER_AGREEMENT | GRANT_AGREEMENT | OTHERS
--   Document Reference No.     document_reference_no   typed
--   Date of Agreement          agreement_date
--   Subject to Liquidation     subject_to_liquidation  checkbox; when it is checked the form asks for
--   Liquidation Deadline       liquidation_deadline    (NULL whenever the record is not subject to liquidation)
--   Approved Funding Amount    amount        (already there)
-- `date` keeps being what it was: the day the record was created (a Trust Fund / NDRRMC form has no Date field of its own).
--
-- All six are nullable / defaulted, so every existing record stays valid (a record saved before this has no fund source, no agreement, and is not subject to liquidation).
-- The codes are plain text: FundTrackingServices (FUND_SOURCES, FUNDING_AUTHORITY_TYPES) is what a request is checked against — fims.fund_tracking declares
-- no constraints of its own (see "01 - table/29"). Safe to re-run.
-- Run this BEFORE deploying the API that reads it: baseSelect() selects these columns, so until they exist EVERY fund_tracking read fails.
-- ============================================================================
ALTER TABLE fims.fund_tracking
    ADD COLUMN IF NOT EXISTS fund_source            VARCHAR(30),
    ADD COLUMN IF NOT EXISTS funding_authority_type VARCHAR(30),
    ADD COLUMN IF NOT EXISTS document_reference_no  VARCHAR(225),
    ADD COLUMN IF NOT EXISTS agreement_date         DATE,
    ADD COLUMN IF NOT EXISTS subject_to_liquidation BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS liquidation_deadline   DATE;

COMMENT ON COLUMN fims.fund_tracking.fund_source IS
    'Trust Fund / NDRRMC form, Part 1: where the money comes from — TF_NGA (TF - NGA), TF_LGU (TF - LGU), NDRRMC, OTHER_EXTERNAL (Other External Funds). NULL = saved before this column, or a SARO / NCA / OR.';
COMMENT ON COLUMN fims.fund_tracking.funding_authority_type IS
    'Type of Funding Authority: MOA, FUND_TRANSFER_AGREEMENT, GRANT_AGREEMENT, OTHERS. NULL = not recorded.';
COMMENT ON COLUMN fims.fund_tracking.document_reference_no IS
    'Document Reference No. of the agreement (typed). NULL = not recorded.';
COMMENT ON COLUMN fims.fund_tracking.agreement_date IS
    'Date of Agreement (the MOA / agreement''s own date — not the day the record was entered, which is `date`). NULL = not recorded.';
COMMENT ON COLUMN fims.fund_tracking.subject_to_liquidation IS
    'The funds must be liquidated: checked on the form, which then asks for liquidation_deadline. FALSE for every record that is not.';
COMMENT ON COLUMN fims.fund_tracking.liquidation_deadline IS
    'Liquidation Deadline — only while subject_to_liquidation is TRUE (the API clears it otherwise).';

CREATE INDEX IF NOT EXISTS idx_fund_tracking_liquidation_deadline ON fims.fund_tracking (liquidation_deadline) WHERE subject_to_liquidation;
