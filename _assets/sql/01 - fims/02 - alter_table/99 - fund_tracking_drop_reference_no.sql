-- Funding Registry, SARO form: the typed "Reference No." field is taken out again (12-10, user request: return the Reference ID / Reference No. split to the original).
-- The form has ONE number again — the generated Reference No. (fims.fund_tracking.reference_id), which is editable. Nothing reads or writes reference_no any more.
-- Drops fims.fund_tracking.reference_no (added by "97 - fund_tracking_add_reference_no.sql", which stays as history). Whatever was typed into it is lost.
-- Run it AFTER deploying the API / pages that no longer select or write the column (the older FundTrackingServices read it - every fund_tracking read would fail the moment it is gone).
-- Safe to re-run, and safe on a database that never ran 97.
ALTER TABLE fims.fund_tracking DROP COLUMN IF EXISTS reference_no;
