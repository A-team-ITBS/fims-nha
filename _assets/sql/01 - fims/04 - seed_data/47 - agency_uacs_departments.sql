-- Funding Agency register — the 40 UACS departments of "Unified Accounts Code Structure" (the client's download.pdf: # · Department · UACS code · Status).
-- UACS code = the department code (01–40, e.g. DPWH = 18 — the first part of an agency code like "18 001"); the name is as printed in the PDF; the acronym is its first
-- parenthesis; Status Inactive (23 DOTC, 28 JLEC) = is_active FALSE.
-- Needs "02 - alter_table/95 - agency_add_uacs_code_acronym.sql". Safe to re-run, and safe over agencies that already exist (they were typed in / imported by name, and
-- fims.fund_tracking.agency_name keeps pointing at that exact text — so an existing row is NEVER renamed): an existing agency whose name is the acronym or the full
-- department name (any case) just gets its uacs_code and acronym filled in; every other department is added.
WITH src (uacs_code, name, acronym, is_active) AS (
    VALUES
    ('01', 'Congress of the Philippines (CONGRESS)', 'CONGRESS', TRUE),
    ('02', 'Office of the President (OP)', 'OP', TRUE),
    ('03', 'Office of the Vice-President (OVP)', 'OVP', TRUE),
    ('04', 'Department of Agrarian Reform (DAR)', 'DAR', TRUE),
    ('05', 'Department of Agriculture (DA)', 'DA', TRUE),
    ('06', 'Department of Budget and Management (DBM)', 'DBM', TRUE),
    ('07', 'Department of Education (DepEd)', 'DepEd', TRUE),
    ('08', 'State Universities and Colleges (SUCs)', 'SUCs', TRUE),
    ('09', 'Department of Energy (DOE)', 'DOE', TRUE),
    ('10', 'Department of Environment and Natural Resources (DENR)', 'DENR', TRUE),
    ('11', 'Department of Finance (DOF)', 'DOF', TRUE),
    ('12', 'Department of Foreign Affairs (DFA)', 'DFA', TRUE),
    ('13', 'Department of Health (DOH)', 'DOH', TRUE),
    ('14', 'Department of the Interior and Local Government (DILG)', 'DILG', TRUE),
    ('15', 'Department of Justice (DOJ)', 'DOJ', TRUE),
    ('16', 'Department of Labor and Employment (DOLE)', 'DOLE', TRUE),
    ('17', 'Department of National Defense (DND)', 'DND', TRUE),
    ('18', 'Department of Public Works and Highways (DPWH)', 'DPWH', TRUE),
    ('19', 'Department of Science and Technology (DOST)', 'DOST', TRUE),
    ('20', 'Department of Social Welfare and Development (DSWD)', 'DSWD', TRUE),
    ('21', 'Department of Tourism (DOT)', 'DOT', TRUE),
    ('22', 'Department of Trade and Industry (DTI)', 'DTI', TRUE),
    ('23', 'Department of Transportation and Communications (DOTC)', 'DOTC', FALSE),
    ('24', 'Department of Economy, Planning, and Development (DEPDev) (formerly National Economic and Development Authority (NEDA))', 'DEPDev', TRUE),
    ('25', 'Presidential Communications Office (PCO) (formerly Office of the Press Secretary (OPS))', 'PCO', TRUE),
    ('26', 'Other Executive Offices (OEOs)', 'OEOs', TRUE),
    ('27', 'Autonomous Region in Muslim Mindanao (ARMM)', 'ARMM', TRUE),
    ('28', 'Joint Legislative-Executive Councils (JLEC)', 'JLEC', FALSE),
    ('29', 'The Judiciary (JUD)', 'JUD', TRUE),
    ('30', 'Civil Service Commission (CSC)', 'CSC', TRUE),
    ('31', 'Commission on Audit (COA)', 'COA', TRUE),
    ('32', 'Commission on Elections (COMELEC)', 'COMELEC', TRUE),
    ('33', 'Office of the Ombudsman (OMB)', 'OMB', TRUE),
    ('34', 'Commission on Human Rights (CHR)', 'CHR', TRUE),
    ('35', 'Budgetary Support to Government Corporations (BSGC)', 'BSGC', TRUE),
    ('36', 'Allocations to Local Government Units (ALGU)', 'ALGU', TRUE),
    ('37', 'Department of Information and Communications Technology (DICT)', 'DICT', TRUE),
    ('38', 'Department of Transportation (DOTr)', 'DOTr', TRUE),
    ('39', 'Department of Human Settlements and Urban Development (DHSUD)', 'DHSUD', TRUE),
    ('40', 'Department of Migrant Workers (DMW)', 'DMW', TRUE)
),
adopt AS (
    -- an existing agency named like a department ("DPWH", "dpwh", "Department of Public Works and Highways") — fill in its code, keep its name and its status
    -- (one row per department, the oldest, if the same department was typed in twice)
    UPDATE fims.agency a
       SET uacs_code = m.uacs_code,
           acronym   = COALESCE(a.acronym, m.acronym)
      FROM (
            SELECT DISTINCT ON (s.uacs_code) s.uacs_code, s.acronym, x.agency_id
              FROM src s
              JOIN fims.agency x
                ON x.uacs_code IS NULL
               AND (UPPER(x.name) = UPPER(s.acronym) OR UPPER(x.name) = UPPER(s.name) OR UPPER(x.name) = UPPER(TRIM(REGEXP_REPLACE(s.name, ' [(].*$', ''))))
             WHERE NOT EXISTS (SELECT 1 FROM fims.agency k WHERE k.uacs_code = s.uacs_code)
             ORDER BY s.uacs_code, x.agency_id
           ) m
     WHERE a.agency_id = m.agency_id
    RETURNING a.uacs_code
)
INSERT INTO fims.agency (uacs_code, name, acronym, is_active)
SELECT s.uacs_code, s.name, s.acronym, s.is_active
  FROM src s
 WHERE NOT EXISTS (SELECT 1 FROM fims.agency a WHERE a.uacs_code = s.uacs_code)
   AND NOT EXISTS (SELECT 1 FROM adopt d WHERE d.uacs_code = s.uacs_code)
   AND NOT EXISTS (SELECT 1 FROM fims.agency a WHERE UPPER(a.name) = UPPER(s.name));
