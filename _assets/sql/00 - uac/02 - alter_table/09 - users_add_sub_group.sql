-- ============================================================
-- ALTER: uac.users
-- Adds sub_group — the user's Group within their Division.
-- Department = users.rc_id, Division = users.sub_department (see
-- "08 - users_add_sub_department.sql"), Group = users.sub_group: the unit_id
-- of a Section row of fims.rc_division_section under the Division (e.g. 311
-- Disbursing Section under 310 Cashiering Division — see "01 - fims/
-- 04 - seed_data/51 - rc_division_section.sql").
--
-- No foreign key on purpose (same reason as sub_department): this file runs in
-- the uac phase, before fims.rc_division_section exists. UserAccessService checks on
-- save that the Group really is one of the chosen Division's sections.
-- NULL when the user has no Group (or no Division).
--
-- Idempotent (IF NOT EXISTS), safe to run any number of times.
-- ============================================================

ALTER TABLE uac.users
    ADD COLUMN IF NOT EXISTS sub_group varchar(100);

COMMENT ON COLUMN uac.users.sub_group IS
    'The user''s Group: the unit_id of a Section row of fims.rc_division_section under the user''s Division (users.sub_department). NULL when unassigned.';
