-- Region 6 and Region 7 Finance users.
--
-- Same shape as the per-region accounts already seeded here — r1.finance ("22"),
-- r3.finance ("14"), r4.finance ("15"), r6.finance ("23") and ncre.finance ("24"):
-- the 'Region Finance' user_level (9, created by "14") with uac.users.rc_id set to
-- the region's own RC id, which is what actually scopes the account.
--
--   r6.finance -> R06 (35-074-0000006-000, Region 6 Regional Office)
--   r7.finance -> R07 (35-074-0000007-000, Region 7 Regional Office)
--
-- NOTE ON r6.finance: it is ALSO seeded by "23 - region6_finance_user.sql". The row
-- here is identical to that one (same level, same rc_id, same password), so whichever
-- runs last writes the same values and the duplication is harmless — it is kept so
-- this file stands on its own as "the Region 6 and 7 accounts". If Region 6's details
-- ever need to change, change them in BOTH files or delete the R06 row from one:
-- seeds run in filename order, so this file (45) would otherwise silently win over 23.
--
-- WHY rc_id AND NOT region_code: rc_id is what GlobalService::getUserRcId() /
-- getUserRcScope() read to scope a user's own fims.budget_req / fims.budget_allocation
-- rows and to derive the RC code for program codes (generateProgramCode() joins rc_id
-- to fims.responsibility_code — uac.users.rc_code no longer exists, see
-- "02 - alter_table/09 - users_replace_rc_code_with_rc_id.sql"). region_code is left
-- NULL on purpose so neither account is row-restricted on the Chart of Accounts page
-- (ChartOfAccountsService).
--
-- WHY LEVEL 9 AND NOT -1: user_level_id '-1' is superadmin and bypasses rc_id /
-- region_code scoping app-wide, which would defeat the point of a regional account.
-- Level 9 carries no permission wiring of its own; it exists only so these accounts
-- are scoped normally.
--
-- WHY THIS FILE IS IN THE FIMS PHASE, not "00 - uac/04 - seed_data": rc_id references
-- fims.responsibility_code, which does not exist yet when the uac phase runs (the uac
-- phase runs entirely before the fims phase in the installer).
--
-- Password for both: 123456 — bcrypt of the LOWERCASED password, per
-- CASE_SENSITIVE_PASSWORD = false (src/config.php / src/phpfn.php ComparePassword()).

-- The role, in case this file is run before "14" (which is where level 9 is defined).
INSERT INTO uac.user_levels (user_level_id, name, description, system_id) VALUES
    (9, 'Region Finance', 'Finance role for regional offices; access is scoped via uac.users.rc_id/region_code, not this level', NULL)
ON CONFLICT (user_level_id) DO UPDATE SET
    name = EXCLUDED.name,
    description = EXCLUDED.description;

INSERT INTO uac.users (
    username, email, password_hash, first_name, last_name,
    user_level_id, department_id, rc_id, is_active
) VALUES
    ('r6.finance',
     'r6.finance@nha.gov.ph',
     '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', -- 123456
     'Region 6', 'Finance',
     '9', NULL, 'R06', true),
    ('r7.finance',
     'r7.finance@nha.gov.ph',
     '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', -- 123456
     'Region 7', 'Finance',
     '9', NULL, 'R07', true)
ON CONFLICT (username) DO UPDATE SET
    email         = EXCLUDED.email,
    password_hash = EXCLUDED.password_hash,
    user_level_id = EXCLUDED.user_level_id,
    rc_id         = EXCLUDED.rc_id,
    is_active     = true;
