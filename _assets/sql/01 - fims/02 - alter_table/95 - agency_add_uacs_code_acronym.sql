-- Funding Agency register: an agency gets its UACS department code (01-40, e.g. DPWH = 18) and its acronym.
-- Both are optional — an agency typed in on a Trust Fund / NDRRMC form, or created by the Trust Fund import, has neither until it is filled in on the Funding Agency page.
-- fims.agency.name stays the key that fims.fund_tracking.agency_name points at (plain text), so nothing here renames or re-keys an agency.
ALTER TABLE fims.agency ADD COLUMN IF NOT EXISTS uacs_code VARCHAR(10);
ALTER TABLE fims.agency ADD COLUMN IF NOT EXISTS acronym   VARCHAR(50);

-- one agency per code (a partial index: many agencies may have no code yet)
CREATE UNIQUE INDEX IF NOT EXISTS agency_uacs_code_key ON fims.agency (uacs_code) WHERE uacs_code IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_agency_acronym ON fims.agency (UPPER(acronym));

COMMENT ON COLUMN fims.agency.uacs_code IS 'UACS department code (Unified Accounts Code Structure), e.g. 18 = DPWH. The first part of the agency code "18 001"';
COMMENT ON COLUMN fims.agency.acronym   IS 'Short name, e.g. DPWH (the Trust Fund import also matches an agency by this)';
