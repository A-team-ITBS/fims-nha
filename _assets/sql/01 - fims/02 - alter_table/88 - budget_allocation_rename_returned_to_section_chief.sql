-- ============================================================
-- ALTER: fims.settings_status (status_for = 'budget_allocation' — the Memo Request page)
-- The status a memo request takes when the Division Chief returns it is now called 'Returned to Budget Officer'
-- (it was 'Returned to Section Chief' — the role was renamed, and a new "For Division Chief" step inserted right
-- after it; see "01 - fims/04 - seed_data/16, 17, 18" and "00 - uac/02 - alter_table/07"). This renames it in a
-- database that already has the old name, keeping its id — so every request already sitting in 'Returned to
-- Section Chief' is now 'Returned to Budget Officer', and its colour stays as it is.
--
-- A new database gets 'Returned to Budget Officer' straight from "04 - seed_data/18" and this file does nothing. If
-- both names exist (the seed was run again after the code was updated), the requests are pointed at the 'Returned
-- to Budget Officer' row and the old row is removed. The status history (fims.status_change_log) is renamed with
-- it, so a request's history reads the same name as its status.
-- Safe to re-run.
-- ============================================================

DO $$
DECLARE
    old_id INTEGER;
    new_id INTEGER;
BEGIN
    SELECT id INTO old_id FROM fims.settings_status
        WHERE status_for = 'budget_allocation' AND name = 'Returned to Section Chief' ORDER BY id LIMIT 1;

    IF old_id IS NOT NULL THEN
        SELECT id INTO new_id FROM fims.settings_status
            WHERE status_for = 'budget_allocation' AND name = 'Returned to Budget Officer' ORDER BY id LIMIT 1;

        IF new_id IS NULL THEN
            UPDATE fims.settings_status SET name = 'Returned to Budget Officer' WHERE id = old_id;
        ELSE
            UPDATE fims.budget_allocation SET status_id = new_id WHERE status_id = old_id;
            DELETE FROM fims.settings_status WHERE id = old_id;
        END IF;
    END IF;

    IF to_regclass('fims.status_change_log') IS NOT NULL THEN
        UPDATE fims.status_change_log
           SET status = 'Returned to Budget Officer'
         WHERE status_for = 'budget_allocation' AND status = 'Returned to Section Chief';
    END IF;
END $$;
