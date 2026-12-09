-- Safety net for CollectionsService::findDuplicateLine()/findDuplicateDeposit()
-- (store()/update() now reject an exact-match duplicate before INSERT) — these
-- triggers guarantee the same invariant at the DB layer too, in case any other
-- code path (a future API, a direct DB write) bypasses the application check.
-- "Same transaction re-entered" = same Region/Office + Date + Collecting
-- Officer + GL Account + Amount for a Collection line, or same Region/Office +
-- Bank Account + Period Covered + Amount for a Deposit line.
--
-- A plain UNIQUE index can't express this: the natural key spans two tables
-- (collection_reports' rc_id/report_date/collecting_officer_id + the line's
-- own columns), and Postgres index expressions can't contain subqueries —
-- hence a trigger that raises instead of a constraint that silently can't be
-- created.

CREATE OR REPLACE FUNCTION fims.collection_report_lines_prevent_dupe() RETURNS TRIGGER AS $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM fims.collection_report_lines l
        JOIN fims.collection_reports r ON r.collection_report_id = l.collection_report_id
        JOIN fims.collection_reports nr ON nr.collection_report_id = NEW.collection_report_id
        WHERE l.collection_report_id <> NEW.collection_report_id
          AND r.rc_id = nr.rc_id
          AND r.report_date = nr.report_date
          AND COALESCE(r.collecting_officer_id, -1) = COALESCE(nr.collecting_officer_id, -1)
          AND l.coa_account_id = NEW.coa_account_id
          AND l.amount = NEW.amount
    ) THEN
        RAISE EXCEPTION 'A Collection line for this Region/Office, Date, GL Account, and Amount already exists on a different report.'
            USING ERRCODE = 'unique_violation';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_collection_report_lines_prevent_dupe ON fims.collection_report_lines;
CREATE TRIGGER trg_collection_report_lines_prevent_dupe
    BEFORE INSERT OR UPDATE ON fims.collection_report_lines
    FOR EACH ROW EXECUTE FUNCTION fims.collection_report_lines_prevent_dupe();

CREATE OR REPLACE FUNCTION fims.collection_report_deposits_prevent_dupe() RETURNS TRIGGER AS $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM fims.collection_report_deposits d
        JOIN fims.collection_reports r ON r.collection_report_id = d.collection_report_id
        JOIN fims.collection_reports nr ON nr.collection_report_id = NEW.collection_report_id
        WHERE d.collection_report_id <> NEW.collection_report_id
          AND r.rc_id = nr.rc_id
          AND d.bank_account_id = NEW.bank_account_id
          AND COALESCE(d.period_from, '0001-01-01'::date) = COALESCE(NEW.period_from, '0001-01-01'::date)
          AND COALESCE(d.period_to, '0001-01-01'::date) = COALESCE(NEW.period_to, '0001-01-01'::date)
          AND d.amount = NEW.amount
    ) THEN
        RAISE EXCEPTION 'A Deposit with the same Region/Office, Bank Account, Period Covered, and Amount already exists on a different report.'
            USING ERRCODE = 'unique_violation';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_collection_report_deposits_prevent_dupe ON fims.collection_report_deposits;
CREATE TRIGGER trg_collection_report_deposits_prevent_dupe
    BEFORE INSERT OR UPDATE ON fims.collection_report_deposits
    FOR EACH ROW EXECUTE FUNCTION fims.collection_report_deposits_prevent_dupe();
