-- DISABLED (12-16, at the user's request: "comment the seed for now") — nothing in this file runs. Everything below is wrapped in ONE block comment, so the installer
-- (npm run install-system / install-consolidated / resurrect) finds an empty file: no funding agencies are added, the old 40 sample agencies are NOT retired, and no
-- GL / SL sub-ledgers are created. To turn it back on, delete the opening "/*" line and the closing "*/" line. Agencies already in a database are not touched either way.
/*
-- Funding Agency register — the sample data: the client's funding agencies, and ONLY these 21 (the client's 20 of 12-10, plus NDRRMC — added 12-10 at the user's request, the Funding Agency of every NDRRMC record; before this the register held the 40 UACS departments of the client's
-- "Unified Accounts Code Structure" PDF, which the old "47 - agency_uacs_departments.sql" added — that file is gone, this one replaces it).
-- The names are exactly as the client wrote them: fims.fund_tracking.agency_name points at fims.agency.name by that text, so the Trust Fund / NDRRMC forms, the imports and
-- the register all agree. (No UACS code: that column was removed — "98 - agency_drop_uacs_code.sql".)
-- Every one of the 21 also gets its General Ledger / Subsidiary Ledger here, generated the way the Funding Agency page does for a new agency (12-10, user request):
-- GL = Accounts Payable (2-01-01-010) and SL = a NEW sub-ledger under it (the next 2-01-01-010-NN), titled with the agency's name.
-- Needs "02 - alter_table/96 - agency_add_gl_sl.sql" (coa_account_id / sl_code) and the chart of accounts (seed 04). Safe to re-run, and safe over agencies that already exist:
--   1. the earlier sample data (the 40 UACS departments, by their exact old names) is RETIRED — deleted, except one a fund record names, which is kept but set Inactive (a fund
--      record points at its text and must not lose it; the Funding Agency page does not delete such an agency either);
--   2. each of the 21 that already exists (any case — typed in or imported) is kept as it is; each one that does not exist is added, Active — in the order the client listed them;
--   3. each of the 21 that has NO GL and NO SL yet gets Accounts Payable + its own sub-ledger. An Active sub-ledger of Accounts Payable with the same title (any case) that no agency
--      and no vendor holds is reused instead of creating a second one, so a re-run makes no duplicates; an agency that already has a GL or SL (set on the page) is left as it is.
--      If Accounts Payable is not an Active account in the chart, step 3 is skipped (a NOTICE says so) and the agencies are left without a GL / SL.
-- An agency that is neither one of the 40 nor one of the 21 (typed on a fund form, or created by an import) is left alone.

CREATE TEMP TABLE IF NOT EXISTS agency_old_sample (name VARCHAR(200) PRIMARY KEY);
TRUNCATE agency_old_sample;
INSERT INTO agency_old_sample (name) VALUES
    ('Congress of the Philippines (CONGRESS)'),
    ('Office of the President (OP)'),
    ('Office of the Vice-President (OVP)'),
    ('Department of Agrarian Reform (DAR)'),
    ('Department of Agriculture (DA)'),
    ('Department of Budget and Management (DBM)'),
    ('Department of Education (DepEd)'),
    ('State Universities and Colleges (SUCs)'),
    ('Department of Energy (DOE)'),
    ('Department of Environment and Natural Resources (DENR)'),
    ('Department of Finance (DOF)'),
    ('Department of Foreign Affairs (DFA)'),
    ('Department of Health (DOH)'),
    ('Department of the Interior and Local Government (DILG)'),
    ('Department of Justice (DOJ)'),
    ('Department of Labor and Employment (DOLE)'),
    ('Department of National Defense (DND)'),
    ('Department of Public Works and Highways (DPWH)'),
    ('Department of Science and Technology (DOST)'),
    ('Department of Social Welfare and Development (DSWD)'),
    ('Department of Tourism (DOT)'),
    ('Department of Trade and Industry (DTI)'),
    ('Department of Transportation and Communications (DOTC)'),
    ('Department of Economy, Planning, and Development (DEPDev) (formerly National Economic and Development Authority (NEDA))'),
    ('Presidential Communications Office (PCO) (formerly Office of the Press Secretary (OPS))'),
    ('Other Executive Offices (OEOs)'),
    ('Autonomous Region in Muslim Mindanao (ARMM)'),
    ('Joint Legislative-Executive Councils (JLEC)'),
    ('The Judiciary (JUD)'),
    ('Civil Service Commission (CSC)'),
    ('Commission on Audit (COA)'),
    ('Commission on Elections (COMELEC)'),
    ('Office of the Ombudsman (OMB)'),
    ('Commission on Human Rights (CHR)'),
    ('Budgetary Support to Government Corporations (BSGC)'),
    ('Allocations to Local Government Units (ALGU)'),
    ('Department of Information and Communications Technology (DICT)'),
    ('Department of Transportation (DOTr)'),
    ('Department of Human Settlements and Urban Development (DHSUD)'),
    ('Department of Migrant Workers (DMW)');

-- 1a. kept, Inactive: a fund record names it
UPDATE fims.agency a
   SET is_active = FALSE
  FROM agency_old_sample o
 WHERE a.name = o.name
   AND EXISTS (SELECT 1 FROM fims.fund_tracking f WHERE f.agency_name = a.name);

-- 1b. deleted: no fund record names it
DELETE FROM fims.agency a
 USING agency_old_sample o
 WHERE a.name = o.name
   AND NOT EXISTS (SELECT 1 FROM fims.fund_tracking f WHERE f.agency_name = a.name);

DROP TABLE agency_old_sample;

-- 2. the 21 (seq = the order the client listed them: the order of their ids and of their sub-ledgers)
CREATE TEMP TABLE agency_sample (seq INT PRIMARY KEY, name VARCHAR(200) NOT NULL);
INSERT INTO agency_sample (seq, name) VALUES
    (1, 'DPWH'),
    (2, 'DOTR'),
    (3, 'Pasig LGU'),
    (4, 'PCSO'),
    (5, 'HUDCC'),
    (6, 'OPAPRU'),
    (7, 'DENR'),
    (8, 'CAAP'),
    (9, 'OCD'),
    (10, 'NGCP'),
    (11, 'MIAA'),
    (12, 'Freeman Financial Group'),
    (13, 'NG SUBSIDY-CISFA'),
    (14, 'Ayala Land Inc.'),
    (15, 'Primelux Holdings Development Inc.'),
    (16, 'Tahir Foundation-Mayapada Group'),
    (17, 'Various Donations'),
    (18, 'National Government Center Housing Development Project'),
    (19, 'PEA'),
    (20, 'PINATUBO'),
    (21, 'NDRRMC');

INSERT INTO fims.agency (name, is_active)
SELECT s.name, TRUE
  FROM agency_sample s
 WHERE NOT EXISTS (SELECT 1 FROM fims.agency a WHERE UPPER(a.name) = UPPER(s.name))
 ORDER BY s.seq;

-- 3. GL = Accounts Payable, SL = its own sub-ledger titled with the agency name — the same rules as AgencyServices::create() (auto_ledger) / AccountingService::createChildAccount():
--    the next numeric account_id, the next -NN under Accounts Payable, an Active, posting sub-ledger of the parent's account type.
DO $seed$
DECLARE
    ap      RECORD;
    ag      RECORD;
    sl      VARCHAR(10);
    new_id  BIGINT;
    new_sfx INTEGER;
    made    INTEGER := 0;
    reused  INTEGER := 0;
BEGIN
    SELECT account_id, account_code, account_type INTO ap
      FROM fims.chart_of_accounts
     WHERE account_code = '2-01-01-010' AND status = 'Active'
     ORDER BY account_id
     LIMIT 1;
    IF NOT FOUND THEN
        RAISE NOTICE 'Accounts Payable (2-01-01-010) is not an Active account in the chart of accounts - the sample agencies are left without a GL / SL.';
        RETURN;
    END IF;

    FOR ag IN
        SELECT a.agency_id, a.name
          FROM fims.agency a
          JOIN agency_sample s ON UPPER(a.name) = UPPER(s.name)
         WHERE a.coa_account_id IS NULL
           AND a.sl_code IS NULL
         ORDER BY s.seq
    LOOP
        -- an unused sub-ledger of Accounts Payable with this title already there (an earlier run, or the agency was deleted and added again): use it
        SELECT c.account_id INTO sl
          FROM fims.chart_of_accounts c
         WHERE TRIM(c.parent_account_id) = ap.account_id
           AND c.status = 'Active'
           AND c.account_code ~ ('^' || ap.account_code || '-[^-]+$')
           AND UPPER(TRIM(c.account_title)) = UPPER(TRIM(ag.name))
           AND NOT EXISTS (SELECT 1 FROM fims.agency k  WHERE k.sl_code = c.account_id)
           AND NOT EXISTS (SELECT 1 FROM fims.vendors v WHERE v.sl_code = c.account_id)
         ORDER BY c.account_code
         LIMIT 1;

        IF sl IS NULL THEN
            SELECT COALESCE(MAX(account_id::BIGINT), 0) + 1 INTO new_id
              FROM fims.chart_of_accounts
             WHERE account_id ~ '^[0-9]+$';
            SELECT COALESCE(MAX(SUBSTRING(c.account_code FROM '[0-9]+$')::INTEGER), 0) + 1 INTO new_sfx
              FROM fims.chart_of_accounts c
             WHERE TRIM(c.parent_account_id) = ap.account_id
               AND c.account_code ~ ('^' || ap.account_code || '-[0-9]+$');

            INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
            VALUES (new_id::TEXT, ap.account_code || '-' || LPAD(new_sfx::TEXT, 2, '0'), TRIM(ag.name), ap.account_type, ap.account_id, TRUE, 'Active')
            RETURNING account_id INTO sl;
            made := made + 1;
        ELSE
            reused := reused + 1;
        END IF;

        UPDATE fims.agency SET coa_account_id = ap.account_id, sl_code = sl WHERE agency_id = ag.agency_id;
    END LOOP;
    RAISE NOTICE 'Agency GL / SL: % sub-ledger(s) created, % existing one(s) reused (GL = % %).', made, reused, ap.account_code, 'Accounts Payable';
END
$seed$;

DROP TABLE agency_sample;
*/
