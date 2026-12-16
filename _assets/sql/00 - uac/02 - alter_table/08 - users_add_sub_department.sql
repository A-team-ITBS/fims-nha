-- ============================================================
-- ALTER: uac.users
-- Adds sub_department — the user's Division within their Department.
-- The Department is users.rc_id (fims.responsibility_code); the Division is a
-- Division row of fims.rc_division_section whose rc_id is that Department (e.g.
-- 110 Financial Planning and Control Division under 013 — see "01 - fims/
-- 04 - seed_data/51 - rc_division_section.sql"), and sub_department holds its unit_id.
--
-- No foreign key on purpose: this file runs in the uac phase, before
-- fims.rc_division_section exists. UserAccessService checks on save that the
-- Division really is one of the chosen Department's divisions.
-- NULL when the user has no Division (or no Department).
--
-- Idempotent (IF NOT EXISTS), safe to run any number of times.
-- ============================================================

ALTER TABLE uac.users
    ADD COLUMN IF NOT EXISTS sub_department varchar(100);

COMMENT ON COLUMN uac.users.sub_department IS
    'The user''s Division: the unit_id of a Division row of fims.rc_division_section under the user''s Department (users.rc_id). NULL when unassigned.';
