-- Responsibility Center — the Divisions and Sections of the three Financial Services Group departments, taken from the old department list
-- (uac.departments, DIVISION and SECTION levels). They are NOT rows of fims.responsibility_code: Divisions and Sections share ONE table,
-- fims.rc_division_section — a Division under the responsibility center it belongs to (rc_id), a Section under its Division (parent_unit_id) — so the
-- "Division" / "Group" fields of the User Access form can list "the divisions of the selected department" / "the sections of the selected division".
--
--   Financial Management Department (013, 35-074-0000000-032)
--     110 Financial Planning and Control Division : 111 Capital Outlay Section, 112 Financial Monitoring Section, 113 Current Operating Expenditures Section
--     120 Fund Sourcing Division
--   Accounting Department (012, 35-074-0000000-031)
--     210 Financial Accounting Division : 211 Asset Management Section, 212 Project Cost & Departmental Section
--     220 General Accounting Division   : 221 Bookkeeping and Bank Reconciliation
--     230 Disbursement Control Division
--   Treasury Department (014, 35-074-0000000-033)
--     310 Cashiering Division : 311 Disbursing Section, 312 Receiving Section, 313 Cash Position Section, 314 Status Fund Section
--     320 RACED/CCD           : 321 Fidelity Bond Coverage
--
-- unit_id = the old department_id, so a row traces back to the old list (and a user already saved with one keeps it).
-- The CODES FOLLOW THE PARENT'S RC CODE: a Division is <parent rc_code>-NN (35-074-0000000-031 Accounting Department -> 35-074-0000000-031-01 ...), a Section
-- is <division code>-NN. The old list's own short code (AD-DCD, FMD-COS ...) is kept in source_document. Change a code on the Department Management page.
--
-- Needs "03 - fims_responsibility_code.sql" (the parent departments) and the table "68 - fims_rc_division_section.sql". Safe to re-run (upsert on unit_id).
--
-- A database that already ran the earliest version of this seed ("49 - responsibility_code_divisions.sql") has these same offices as Division / Section ROWS of
-- fims.responsibility_code (office_type Division / Section, source_document 'Old department list (uac.departments)'): step 3 removes them once they are here.

-- 1) Divisions — under their responsibility center
INSERT INTO fims.rc_division_section (unit_id, unit_type, rc_id, parent_unit_id, unit_code, unit_name, status, source_document) VALUES
('110', 'Division', '013', NULL, '35-074-0000000-032-01', 'Financial Planning and Control Division', 'Active', 'Old department list (uac.departments), code FMD-FPCD'),
('120', 'Division', '013', NULL, '35-074-0000000-032-02', 'Fund Sourcing Division', 'Active', 'Old department list (uac.departments), code FMD-FSD'),
('210', 'Division', '012', NULL, '35-074-0000000-031-01', 'Financial Accounting Division', 'Active', 'Old department list (uac.departments), code AD-FAD'),
('220', 'Division', '012', NULL, '35-074-0000000-031-02', 'General Accounting Division', 'Active', 'Old department list (uac.departments), code AD-GAD'),
('230', 'Division', '012', NULL, '35-074-0000000-031-03', 'Disbursement Control Division', 'Active', 'Old department list (uac.departments), code AD-DCD'),
('310', 'Division', '014', NULL, '35-074-0000000-033-01', 'Cashiering Division', 'Active', 'Old department list (uac.departments), code TD-CD'),
('320', 'Division', '014', NULL, '35-074-0000000-033-02', 'RACED/CCD', 'Active', 'Old department list (uac.departments), code TD-RACED')
ON CONFLICT (unit_id) DO UPDATE SET
    unit_type = EXCLUDED.unit_type,
    rc_id = EXCLUDED.rc_id,
    parent_unit_id = EXCLUDED.parent_unit_id,
    unit_code = EXCLUDED.unit_code,
    unit_name = EXCLUDED.unit_name,
    status = EXCLUDED.status,
    source_document = EXCLUDED.source_document;

-- 2) Sections — under their division (inserted after them so the parent always exists)
INSERT INTO fims.rc_division_section (unit_id, unit_type, rc_id, parent_unit_id, unit_code, unit_name, status, source_document) VALUES
('111', 'Section', NULL, '110', '35-074-0000000-032-01-01', 'Capital Outlay Section', 'Active', 'Old department list (uac.departments), code FMD-COS'),
('112', 'Section', NULL, '110', '35-074-0000000-032-01-02', 'Financial Monitoring Section', 'Active', 'Old department list (uac.departments), code FMD-FMS'),
('113', 'Section', NULL, '110', '35-074-0000000-032-01-03', 'Current Operating Expenditures Section', 'Active', 'Old department list (uac.departments), code FMD-COES'),
('211', 'Section', NULL, '210', '35-074-0000000-031-01-01', 'Asset Management Section', 'Active', 'Old department list (uac.departments), code AD-AMS'),
('212', 'Section', NULL, '210', '35-074-0000000-031-01-02', 'Project Cost & Departmental Section', 'Active', 'Old department list (uac.departments), code AD-PCDS'),
('221', 'Section', NULL, '220', '35-074-0000000-031-02-01', 'Bookkeeping and Bank Reconciliation', 'Active', 'Old department list (uac.departments), code AD-BBR'),
('311', 'Section', NULL, '310', '35-074-0000000-033-01-01', 'Disbursing Section', 'Active', 'Old department list (uac.departments), code TD-DS'),
('312', 'Section', NULL, '310', '35-074-0000000-033-01-02', 'Receiving Section', 'Active', 'Old department list (uac.departments), code TD-RS'),
('313', 'Section', NULL, '310', '35-074-0000000-033-01-03', 'Cash Position Section', 'Active', 'Old department list (uac.departments), code TD-CPS'),
('314', 'Section', NULL, '310', '35-074-0000000-033-01-04', 'Status Fund Section', 'Active', 'Old department list (uac.departments), code TD-SFS'),
('321', 'Section', NULL, '320', '35-074-0000000-033-02-01', 'Fidelity Bond Coverage', 'Active', 'Old department list (uac.departments), code TD-FBC')
ON CONFLICT (unit_id) DO UPDATE SET
    unit_type = EXCLUDED.unit_type,
    rc_id = EXCLUDED.rc_id,
    parent_unit_id = EXCLUDED.parent_unit_id,
    unit_code = EXCLUDED.unit_code,
    unit_name = EXCLUDED.unit_name,
    status = EXCLUDED.status,
    source_document = EXCLUDED.source_document;

-- 3) The same offices as rows of fims.responsibility_code, from the earliest version of this seed — gone (sections first: they are the divisions' children)
DELETE FROM fims.responsibility_code
 WHERE rc_id IN (SELECT unit_id FROM fims.rc_division_section WHERE unit_type = 'Section' AND source_document LIKE 'Old department list (uac.departments)%')
   AND office_type = 'Section'
   AND source_document = 'Old department list (uac.departments)';
DELETE FROM fims.responsibility_code
 WHERE rc_id IN (SELECT unit_id FROM fims.rc_division_section WHERE unit_type = 'Division' AND source_document LIKE 'Old department list (uac.departments)%')
   AND office_type = 'Division'
   AND source_document = 'Old department list (uac.departments)';
