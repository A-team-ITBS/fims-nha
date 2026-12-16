-- Funding Registry, SARO form: a second number, typed in by the user, beside the generated one.
-- reference_id (the "SARO-2026-0001" style number the API generates; the form's "Reference ID") stays as it is.
-- reference_no is new: the "Reference No." the user TYPES on the SARO form (e.g. the number on the document) — free text, optional, NOT unique, never generated.
-- Only a SARO on the Funding Registry fills it; every other record type leaves it empty.
--
-- "97 - fund_tracking_add_reference_no.sql" added a column of this name once and "99 - fund_tracking_drop_reference_no.sql" dropped it again; both stay as history.
-- This file runs after them, so on any database — one that ran 97 and 99, one that ran neither, a fresh one — the column ends up present, and empty if it was just created.
--
-- Run it BEFORE deploying the API / pages that select the column: FundTrackingServices names it in its SELECT, so until it exists every fund_tracking read fails.
-- Safe to re-run.

ALTER TABLE fims.fund_tracking ADD COLUMN IF NOT EXISTS reference_no VARCHAR(225);

COMMENT ON COLUMN fims.fund_tracking.reference_no IS 'The Reference No. typed in on the Funding Registry SARO form (free text, optional, not unique) — distinct from reference_id (the form''s Reference ID), which the API generates';
