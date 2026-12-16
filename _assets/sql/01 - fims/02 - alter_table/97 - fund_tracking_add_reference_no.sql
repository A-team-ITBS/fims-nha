-- Funding Registry, SARO form: a typed "Reference No." beside the generated "Reference ID".
-- reference_id (the "SARO-2026-0001" style number the API generates, unique per record) is what the form now calls "Reference ID".
-- reference_no is the number the user TYPES in (e.g. the SARO number on the document): free text, optional, NOT unique, never generated.
-- Safe to re-run.

ALTER TABLE fims.fund_tracking ADD COLUMN IF NOT EXISTS reference_no VARCHAR(100);

COMMENT ON COLUMN fims.fund_tracking.reference_no IS 'Reference No. typed in on the SARO form (free text, optional, not unique) — distinct from reference_id, which the API generates';
