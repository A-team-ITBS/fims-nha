-- Funding Agency register: the UACS Code is removed (12-10, user request: "what is the purpose of the uacs code? if not needed remove it also").
-- Nothing in FIMS ever read it - not a fund form, a report, an import or the ledgers; it only showed in the Funding Agency table / form, was searched, and was unique-checked there.
-- Drops fims.agency.uacs_code (added by "95 - agency_add_uacs_code_acronym.sql") and its unique index. The acronym stays. Whatever codes were typed in are lost.
-- Run it AFTER deploying the API / page that no longer select or write the column (the older AgencyServices read it - the register would fail the moment it is gone).
-- Safe to re-run, and safe on a database that never had the column.
DROP INDEX IF EXISTS fims.agency_uacs_code_key;
ALTER TABLE fims.agency DROP COLUMN IF EXISTS uacs_code;
