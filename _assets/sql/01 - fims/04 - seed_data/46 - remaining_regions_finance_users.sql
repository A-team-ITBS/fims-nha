-- Finance accounts for every Regional office that still has none.
--
-- Same shape as the per-region accounts already seeded ("14"/"15"/"22"/"23"/"24"/"45"):
-- the 'Region Finance' user_level (9, created by "14") with uac.users.rc_id set to the
-- region's own RC id, which is what actually scopes the account (GlobalService::
-- getUserRcId()/getUserRcScope()).
--
-- Already covered elsewhere (NOT repeated here): R01 (22), R03 (14), R04 (15),
-- R06 (23 / 45), R07 (45), NES (24). This file is the remaining 11 Regional offices
-- in fims.responsibility_code (office_type = 'Regional') that had no uac.users row at
-- all pointing at them:
--
--   r2.finance   -> R02   (Region 2 & CAR 2 Regional Office)
--   r5.finance   -> R05   (Region 5 Regional Office)
--   r8.finance   -> R08   (Region 8 - Regional Office)
--   r9.finance   -> R09   (Region 9 - Regional Office)
--   r10.finance  -> R10   (Region 10 - Regional Office)
--   r11.finance  -> R11   (Region 11 - Regional Office)
--   r12.finance  -> R12   (Region 12 - Regional Office)
--   r13.finance  -> R13   (Region 13 - Regional Office)
--   ncrn.finance -> NNS   (NCR North Sector - Regional Office)
--   ncrw.finance -> NWS   (NCR West Sector - Regional Office)
--   ncrs.finance -> NSS   (NCR South Sector - Regional Office)
--
-- WHY rc_id AND NOT region_code: rc_id is what GlobalService::getUserRcId() /
-- getUserRcScope() read to scope a user's own fims.budget_req / fims.budget_allocation
-- rows and to derive the RC code for program codes (generateProgramCode() joins rc_id
-- to fims.responsibility_code -- uac.users.rc_code no longer exists, see
-- "02 - alter_table/09 - users_replace_rc_code_with_rc_id.sql"). region_code is left
-- NULL on purpose so none of these accounts is row-restricted on the Chart of Accounts
-- page (ChartOfAccountsService).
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
-- Password for all: 123456 -- bcrypt of the LOWERCASED password, per
-- CASE_SENSITIVE_PASSWORD = false (src/config.php / src/phpfn.php ComparePassword()),
-- same hash already used by every other *.finance seed account above.

-- The role, in case this file is run before "14" (where level 9 is first defined).
INSERT INTO uac.user_levels (user_level_id, name, description, system_id) VALUES
    (9, 'Region Finance', 'Finance role for regional offices; access is scoped via uac.users.rc_id/region_code, not this level', NULL)
ON CONFLICT (user_level_id) DO UPDATE SET
    name = EXCLUDED.name,
    description = EXCLUDED.description;

INSERT INTO uac.users (
    username, email, password_hash, first_name, last_name,
    user_level_id, department_id, rc_id, is_active
) VALUES
    ('r2.finance',   'r2.finance@nha.gov.ph',   '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'Region 2',        'Finance', '9', NULL, 'R02', true),
    ('r5.finance',   'r5.finance@nha.gov.ph',   '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'Region 5',        'Finance', '9', NULL, 'R05', true),
    ('r8.finance',   'r8.finance@nha.gov.ph',   '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'Region 8',        'Finance', '9', NULL, 'R08', true),
    ('r9.finance',   'r9.finance@nha.gov.ph',   '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'Region 9',        'Finance', '9', NULL, 'R09', true),
    ('r10.finance',  'r10.finance@nha.gov.ph',  '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'Region 10',       'Finance', '9', NULL, 'R10', true),
    ('r11.finance',  'r11.finance@nha.gov.ph',  '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'Region 11',       'Finance', '9', NULL, 'R11', true),
    ('r12.finance',  'r12.finance@nha.gov.ph',  '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'Region 12',       'Finance', '9', NULL, 'R12', true),
    ('r13.finance',  'r13.finance@nha.gov.ph',  '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'Region 13',       'Finance', '9', NULL, 'R13', true),
    ('ncrn.finance', 'ncrn.finance@nha.gov.ph', '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'NCR North Sector', 'Finance', '9', NULL, 'NNS', true),
    ('ncrw.finance', 'ncrw.finance@nha.gov.ph', '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'NCR West Sector',  'Finance', '9', NULL, 'NWS', true),
    ('ncrs.finance', 'ncrs.finance@nha.gov.ph', '$2y$10$.3hCaZZ/e0QROvj1bmVpe.5tEvnsaGTWvToJW9pDH6v6jLZ6p2VsK', 'NCR South Sector', 'Finance', '9', NULL, 'NSS', true)
ON CONFLICT (username) DO UPDATE SET
    email         = EXCLUDED.email,
    password_hash = EXCLUDED.password_hash,
    user_level_id = EXCLUDED.user_level_id,
    rc_id         = EXCLUDED.rc_id,
    is_active     = true;

-- Safety net: this file assumes NO uac.users row currently points at any of the 11
-- rc_id values above (that's the premise — "regions with no account yet"). If that
-- premise ever turns out to be wrong for a given environment (an account under a
-- DIFFERENT username already carries one of these rc_id values), this query lists
-- it so it isn't silently shadowed by a brand-new, differently-named row above:
--
-- SELECT rc_id, username, email FROM uac.users
-- WHERE rc_id IN ('R02','R05','R08','R09','R10','R11','R12','R13','NNS','NWS','NSS');
