-- ============================================================================
-- LIBIS integration — service account.
--
-- The account LIBIS signs in with against POST /LIBIS/api/v1/login (LIBIS/api/v1/login/index.php) to get its
-- JWT. Non-interactive: it has NO user level (user_level_id NULL — it holds no FIMS role) and profile.system =
-- 'LIBIS' marks it as a LIBIS account. That marker is what the LIBIS API checks: login and every token check
-- (LIBIS/api/v1/_shared/auth.php libis_is_libis_account()) refuse any account that does not carry it. The FIMS side
-- reads the same marker (_shared/libis-account.php): a LIBIS account cannot sign in to FIMS, gets no FIMS token, and a
-- FIMS token or session of one is refused (app/api.php, models/Login.php). Do not remove it from `profile`.
--
-- Created INACTIVE, with a hash that matches no password, on purpose: no password is committed to the
-- repository. To switch it on, set its password (and nothing else is needed):
--
--   1. php -r "echo password_hash(strtolower('<the password>'), PASSWORD_DEFAULT);"
--        strtolower() is required: FIMS runs with CASE_SENSITIVE_PASSWORD = false (src/config.php), so every
--        login path lowercases what is typed before checking it, and the stored hash must be of the
--        LOWERCASED password — a hash of the mixed-case text can never match.
--   2. UPDATE uac.users
--         SET password_hash = '<the hash from step 1>', is_active = TRUE
--       WHERE username = 'libis_service';
--   3. give the same user name + password to LIBIS.
--
-- Idempotent and non-destructive: ON CONFLICT DO NOTHING, so running it again never touches an account that
-- has been set up.
-- ============================================================================

INSERT INTO uac.users (username, email, password_hash, first_name, last_name, user_level_id, is_active, date_created, profile)
VALUES (
    'libis_service',
    'libis-integration@nha.gov.ph',
    '$2y$10$cB7orw3ai.BR5gMjAOZQRe6K2L2Vy5WnymMn0dzlOGg7oVQv8Fn66',   -- not a bcrypt hash: password_verify() is false for any input until step 2 above is done
    'LIBIS',
    'Integration Service',
    NULL,
    FALSE,
    CURRENT_TIMESTAMP,
    '{"account_type":"service","system":"LIBIS","note":"Non-interactive service account the LIBIS integration API (/LIBIS/api/v1) signs in with. Not for a person."}'
)
ON CONFLICT (username) DO NOTHING;
