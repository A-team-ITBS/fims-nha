-- SAMPLE positions for the Accounting Department (RC 012) and the Treasury Department (RC 014). Unlike "08 - fmd_positions.sql" these do NOT come from an organizational chart — there is none
-- for these two departments yet — so the titles are plausible stand-ins built on the vocabulary this project already uses (the Accounting Section Chief / Division Manager / Department Manager review chain,
-- the Accounting Officer and Treasury Officer roles, Collecting Officers, Disbursing Officers, the Cashiering Division and its Disbursing / Receiving / Cash Position / Status Fund sections), and the
-- salary grades are PLACEHOLDERS on the same scale the FMD chart uses. Replace the titles / grades with the real plantilla once the Accounting and Treasury charts are available (edit them on the
-- Position Management page, or change the rows below and re-run — a code that already exists is updated).
--
-- Reused from the FMD seed, not repeated here (a position is a department-independent template — "Department Manager A" can exist in several departments): Department Manager A (DEPT-MGR-A) and
-- Division Manager A (DIV-MGR-A) for the department / division heads of both departments, Clerk Processor A (CLERK-PROCESSOR-A) for the clerical staff.
--
--   Accounting Department (Financial Accounting / General Accounting / Disbursement Control Divisions)
--     L3  Chief Accountant A        SG-21   second in line under a Division Manager
--     L4  Chief Accountant B        SG-20   section chief (Asset Management, Project Cost & Departmental, Bookkeeping and Bank Reconciliation ...)
--     L4  Accountant A              SG-18
--     L5  Accountant B              SG-15
--     L6  Accounting Processor A    SG-9    voucher / ledger processing support
--   Treasury Department (Cashiering Division, RACED/CCD)
--     L3  Chief Cashier A           SG-21   second in line under the Cashiering Division Manager
--     L4  Cashier A                 SG-20   section head (Disbursing, Receiving, Cash Position, Status Fund)
--     L4  Cashier B                 SG-18
--     L5  Disbursing Officer        SG-15
--     L5  Collecting Officer        SG-15
--
-- Level and category follow the same rules as the FMD seed: position_level 1 = the top of the department (L1 Department Manager A, L2 Division Manager A, ...), every manager has a lower number than the people
-- under them; category First / Second Level by the kind of work (professional / supervisory = Second Level, clerical / sub-professional = First Level). The two categories are created here when they are missing
-- (looked up by LOWER(category_name), never duplicated), with the same descriptions as in the FMD seed, so this file also runs on its own.
-- uac.positions has no unique constraint on position_code, so this seed matches on LOWER(position_code): an existing code is updated (title, category, level, salary grade, description — is_active is left alone),
-- a new one is inserted. Safe to re-run.

-- 1) Categories (the same two as "08 - fmd_positions.sql")
INSERT INTO uac.position_categories (category_name, description, is_active)
SELECT f.category_name, f.description, true
  FROM (VALUES
    ('First Level',  'Clerical, trades, crafts and custodial service positions: sub-professional work, in a non-supervisory or supervisory capacity, requiring less than four years of collegiate studies.'),
    ('Second Level', 'Professional, technical and scientific positions, in a non-supervisory or supervisory capacity, requiring at least four years of college work — up to the division chief level.')
  ) AS f (category_name, description)
 WHERE NOT EXISTS (SELECT 1 FROM uac.position_categories c WHERE LOWER(c.category_name) = LOWER(f.category_name));

-- 2) Positions
WITH sample_position (position_code, position_title, category_name, position_level, salary_grade, job_description) AS (
    VALUES
    -- Accounting Department
    ('CHIEF-ACCOUNTANT-A',      'Chief Accountant A',       'Second Level', 3, 21, 'SAMPLE position, Accounting Department — salary grade SG-21 is a placeholder (FMD scale), replace with the real plantilla.'),
    ('CHIEF-ACCOUNTANT-B',      'Chief Accountant B',       'Second Level', 4, 20, 'SAMPLE position, Accounting Department — salary grade SG-20 is a placeholder (FMD scale), replace with the real plantilla.'),
    ('ACCOUNTANT-A',            'Accountant A',             'Second Level', 4, 18, 'SAMPLE position, Accounting Department — salary grade SG-18 is a placeholder (FMD scale), replace with the real plantilla.'),
    ('ACCOUNTANT-B',            'Accountant B',             'Second Level', 5, 15, 'SAMPLE position, Accounting Department — salary grade SG-15 is a placeholder (FMD scale), replace with the real plantilla.'),
    ('ACCOUNTING-PROCESSOR-A',  'Accounting Processor A',   'First Level',  6,  9, 'SAMPLE position, Accounting Department — salary grade SG-9 is a placeholder (FMD scale), replace with the real plantilla.'),
    -- Treasury Department
    ('CHIEF-CASHIER-A',         'Chief Cashier A',          'Second Level', 3, 21, 'SAMPLE position, Treasury Department — salary grade SG-21 is a placeholder (FMD scale), replace with the real plantilla.'),
    ('CASHIER-A',               'Cashier A',                'Second Level', 4, 20, 'SAMPLE position, Treasury Department — salary grade SG-20 is a placeholder (FMD scale), replace with the real plantilla.'),
    ('CASHIER-B',               'Cashier B',                'Second Level', 4, 18, 'SAMPLE position, Treasury Department — salary grade SG-18 is a placeholder (FMD scale), replace with the real plantilla.'),
    ('DISBURSING-OFFICER',      'Disbursing Officer',       'Second Level', 5, 15, 'SAMPLE position, Treasury Department — salary grade SG-15 is a placeholder (FMD scale), replace with the real plantilla.'),
    ('COLLECTING-OFFICER',      'Collecting Officer',       'Second Level', 5, 15, 'SAMPLE position, Treasury Department — salary grade SG-15 is a placeholder (FMD scale), replace with the real plantilla.')
),
sample_resolved AS (
    SELECT f.position_code, f.position_title, c.position_category_id, f.position_level, f.salary_grade, f.job_description
      FROM sample_position f
      LEFT JOIN (SELECT DISTINCT ON (LOWER(category_name)) LOWER(category_name) AS category_key, position_category_id
                   FROM uac.position_categories
                  ORDER BY LOWER(category_name), position_category_id) c ON c.category_key = LOWER(f.category_name)
),
updated AS (
    UPDATE uac.positions p
       SET position_title       = f.position_title,
           position_category_id = f.position_category_id,
           position_level       = f.position_level,
           salary_grade         = f.salary_grade,
           job_description      = f.job_description,
           updated_at           = CURRENT_TIMESTAMP
      FROM sample_resolved f
     WHERE LOWER(p.position_code) = LOWER(f.position_code)
    RETURNING p.position_id
)
INSERT INTO uac.positions (position_code, position_title, position_category_id, position_level, salary_grade, step_increment, job_description, is_active)
SELECT f.position_code, f.position_title, f.position_category_id, f.position_level, f.salary_grade, 1, f.job_description, true
  FROM sample_resolved f
 WHERE NOT EXISTS (SELECT 1 FROM uac.positions p WHERE LOWER(p.position_code) = LOWER(f.position_code));
