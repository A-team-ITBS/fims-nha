-- ============================================================
-- ALTER: uac.user_levels
-- The CBA/RFA/LAA Memo Request review chain's first step (BudgetAllocationService::REVIEW_STEPS) is acted on by the
-- SAME "Budget Officer" uac.user_levels row BudgetReqService's own review chain already uses — deliberately shared,
-- not a separate FMD-only level (a new "FMD Division Chief" step was inserted right after it, see "01 - fims/04 -
-- seed_data/16, 17, 18"). Earlier work on this branch tried a separate "FMD Budget Officer" level instead (renamed
-- from "FMD Section Chief"); this merges either of those names, wherever still found, INTO "Budget Officer" — every
-- user who held one keeps exactly the same access, just under the role everybody else already shares.
--
-- A fresh database never has either old name, so this file does nothing on it (fmd_approver_users.sql looks "Budget
-- Officer" up by name directly and never creates a level of its own). "Budget Officer" itself always already exists
-- by the time this runs (seeded by "00 - uac/04 - seed_data/02 - budget_approval_roles.sql", as id 2 on a fresh
-- install — looked up BY NAME here regardless, since the id differs per install).
-- uac.users.user_level_id is a comma-separated VARCHAR (PHPMaker allows more than one level per user), so each merge
-- replaces the old id WITHIN that list rather than assuming it is the only value there, and de-duplicates (DISTINCT)
-- in case a user already held "Budget Officer" too, so the result never ends up with the same id listed twice.
-- Safe to re-run.
-- ============================================================

DO $$
DECLARE
    old_name TEXT;
    old_id INTEGER;
    new_id INTEGER;
BEGIN
    FOREACH old_name IN ARRAY ARRAY['FMD Section Chief', 'FMD Budget Officer']
    LOOP
        SELECT user_level_id INTO old_id FROM uac.user_levels
            WHERE LOWER(name) = LOWER(old_name) ORDER BY user_level_id LIMIT 1;

        IF old_id IS NOT NULL THEN
            SELECT user_level_id INTO new_id FROM uac.user_levels
                WHERE LOWER(name) = LOWER('Budget Officer') ORDER BY user_level_id LIMIT 1;

            IF new_id IS NULL THEN
                -- "Budget Officer" doesn't exist yet (budget_approval_roles.sql hasn't run) -- rename the old row
                -- in place rather than leave this database without either.
                UPDATE uac.user_levels
                   SET name = 'Budget Officer',
                       description = 'Prepares the budget request / reviews a submitted Memo Request first'
                 WHERE user_level_id = old_id;
            ELSIF new_id != old_id THEN
                UPDATE uac.users u
                   SET user_level_id = (
                           SELECT string_agg(DISTINCT
                                      CASE WHEN elem = old_id::text THEN new_id::text ELSE elem END,
                                      ','
                                  )
                           FROM unnest(string_to_array(u.user_level_id, ',')) AS elem
                       )
                 WHERE string_to_array(u.user_level_id, ',') @> ARRAY[old_id::text];

                DELETE FROM uac.user_levels WHERE user_level_id = old_id;
            END IF;
        END IF;
    END LOOP;
END $$;
