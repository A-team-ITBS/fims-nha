-- Positions of the Financial Management Department (FMD), taken from "FMD ORGANIZATIONAL CHART (ACTUAL)" (RAT Plan, 9-4-2025).
-- They fill uac.positions — the master behind Position Management and the "Position" field of User Access — one row per distinct position title on the chart,
-- NOT one per person: a position is a template ("Corporate Budget Officer B"), shared by everyone who holds it.
--
--   Office of the Department Manager : Department Manager A (SG-26, the head post — shown vacant, with an Officer-in-Charge designation), Loans Management Chief A,
--                                      Financial Planning Specialist A, Administrative Services Officer A, Secretary, Clerk Processor A, Reprographic Machine Operator A, Driver Mechanic B
--   Financial Planning and Control Division (Capital Outlay / Monitoring / COE) : Division Manager A, Chief Corporate Budget Officer A / B, Financial Planning Specialist B,
--                                      Corporate Budget Officer B, Senior Financial Planning Analyst
--   Fund Sourcing Division           : Division Manager A, Finance Officer A, Financial Planning Specialist B, Senior Financial Planning Analyst
--
-- salary_grade = the chart's SG. The chart also gives a Job Grade (JG); uac.positions has no column for it, so it is written in job_description ("SG-24 / JG-12").
-- Contract of Service Workers (CoSW, the blue entries on the chart) are not plantilla items, so they get their OWN rows suffixed "(CoSW)" instead of sharing the plantilla
-- title; the chart gives them an SG / PG only (no JG). Where the chart shows an "Officer-in-Charge" or "With Official Designation" box, the person's own plantilla position
-- is the one seeded (the chart's footnotes: Division Manager A SG-24/JG-12, Loans Management Chief A SG-22/JG-12, Clerk Processor A SG-8/JG-6) — a designation is not a position.
-- The abbreviations on the chart are spelled out (Corp. -> Corporate, Fin'l -> Financial, Admin. -> Administrative, Repro. -> Reprographic).
--
-- position_level = how high the position sits in the chart's reporting lines, 1 = the top (the chart prints no level number — this is read off who reports to whom):
--   1 Department Manager A
--   2 Division Manager A                                               (reports to the Department Manager)
--   3 Loans Management Chief A, Chief Corporate Budget Officer A, Finance Officer A   (the Office's chief, and the second line under each Division Manager)
--   4 Chief Corporate Budget Officer B, Financial Planning Specialist A / B           (section heads / senior specialists)
--   5 Administrative Services Officer A, Senior Financial Planning Analyst, Corporate Budget Officer B
--   6 Secretary, Clerk Processor A, Reprographic Machine Operator A, Driver Mechanic B (the Office's support staff, under the Administrative Services Officer A)
-- A (CoSW) row takes the level of the plantilla title it mirrors. Every manager on the chart has a lower number than the people under them.
--
-- position_category = the civil service classification of the position (the table's own comment: "First/Second/Third Level, Elective, etc."). The chart does not print it either —
-- it is read off the kind of work and the salary grade, so check it:
--   Third Level         Department Manager A (SG-26, executive / managerial head of the department)
--   Second Level        Division Manager A up to the professional / technical / supervisory titles (Chief ... Officer, Finance Officer, Specialists, Analysts, Administrative Services Officer, Loans Management Chief)
--   First Level         the clerical / trades / sub-professional titles (Secretary, Clerk Processor A, Reprographic Machine Operator A, Driver Mechanic B)
--   Contract of Service the (CoSW) rows — engaged outside the plantilla, so not a civil service level
-- The four categories are created here (uac.position_categories has no seed data and no unique constraint on the name): a category is looked up by LOWER(category_name) and only
-- inserted when it is missing, so one you already created by hand keeps its own description and is reused.
--
-- uac.positions has no unique constraint on position_code (the Position Management page checks it in PHP, case-insensitively), so this seed matches on LOWER(position_code):
-- a code that already exists is updated (title, category, level, salary grade, description — is_active is left alone), a new one is inserted. Safe to re-run.

-- 1) Categories
INSERT INTO uac.position_categories (category_name, description, is_active)
SELECT f.category_name, f.description, true
  FROM (VALUES
    ('First Level',         'Clerical, trades, crafts and custodial service positions: sub-professional work, in a non-supervisory or supervisory capacity, requiring less than four years of collegiate studies.'),
    ('Second Level',        'Professional, technical and scientific positions, in a non-supervisory or supervisory capacity, requiring at least four years of college work — up to the division chief level.'),
    ('Third Level',         'Executive and managerial positions, at the level of the Career Executive Service (assistant bureau director and above).'),
    ('Contract of Service', 'Contract of Service Workers (CoSW): engaged outside the plantilla, not a civil service position.')
  ) AS f (category_name, description)
 WHERE NOT EXISTS (SELECT 1 FROM uac.position_categories c WHERE LOWER(c.category_name) = LOWER(f.category_name));

-- 2) Positions

WITH fmd_position (position_code, position_title, category_name, position_level, salary_grade, job_description) AS (
    VALUES
    ('DEPT-MGR-A', 'Department Manager A', 'Third Level', 1, 26, 'SG-26 / JG-13. Head of the Office of the Department Manager (FMD). Vacant on the FMD organizational chart (actual), 9-4-2025 — shown with an Officer-in-Charge designation.'),
    ('DIV-MGR-A', 'Division Manager A', 'Second Level', 2, 24, 'SG-24 / JG-12. Head of a division of the FMD (Financial Planning and Control Division, Fund Sourcing Division). FMD organizational chart (actual), 9-4-2025.'),
    ('LOANS-MGMT-CHIEF-A', 'Loans Management Chief A', 'Second Level', 3, 22, 'SG-22 / JG-12. FMD organizational chart (actual), 9-4-2025.'),
    ('CHIEF-CORP-BUDGET-OFFICER-A', 'Chief Corporate Budget Officer A', 'Second Level', 3, 21, 'SG-21 / JG-11. FMD organizational chart (actual), 9-4-2025.'),
    ('FIN-OFFICER-A', 'Finance Officer A', 'Second Level', 3, 21, 'SG-21 / JG-11. FMD organizational chart (actual), 9-4-2025.'),
    ('CHIEF-CORP-BUDGET-OFFICER-B', 'Chief Corporate Budget Officer B', 'Second Level', 4, 20, 'SG-20 / JG-11. FMD organizational chart (actual), 9-4-2025.'),
    ('FIN-PLAN-SPECIALIST-A', 'Financial Planning Specialist A', 'Second Level', 4, 19, 'SG-19 / JG-11. FMD organizational chart (actual), 9-4-2025.'),
    ('FIN-PLAN-SPECIALIST-B', 'Financial Planning Specialist B', 'Second Level', 4, 18, 'SG-18 / JG-11. FMD organizational chart (actual), 9-4-2025.'),
    ('ADMIN-SVC-OFFICER-A', 'Administrative Services Officer A', 'Second Level', 5, 16, 'SG-16 / JG-10. FMD organizational chart (actual), 9-4-2025.'),
    ('SR-FIN-PLAN-ANALYST', 'Senior Financial Planning Analyst', 'Second Level', 5, 15, 'SG-15 / JG-10. FMD organizational chart (actual), 9-4-2025.'),
    ('CORP-BUDGET-OFFICER-B', 'Corporate Budget Officer B', 'Second Level', 5, 15, 'SG-15 / JG-10. FMD organizational chart (actual), 9-4-2025.'),
    ('SECRETARY', 'Secretary', 'First Level', 6, 9, 'SG-9 / JG-7. Vacant on the FMD organizational chart (actual), 9-4-2025; the chart shows it filled by a Clerk Processor A under a designation.'),
    ('CLERK-PROCESSOR-A', 'Clerk Processor A', 'First Level', 6, 8, 'SG-8 / JG-6. FMD organizational chart (actual), 9-4-2025.'),
    ('REPRO-MACHINE-OPERATOR-A', 'Reprographic Machine Operator A', 'First Level', 6, 7, 'SG-7 / JG-5. FMD organizational chart (actual), 9-4-2025.'),
    ('DRIVER-MECHANIC-B', 'Driver Mechanic B', 'First Level', 6, 7, 'SG-7 / JG-5. FMD organizational chart (actual), 9-4-2025 — the incumbent is shown as transferred to the GSD Transport Division.'),
    -- Contract of Service Workers (CoSW) — not plantilla items
    ('SR-FIN-PLAN-ANALYST-COSW', 'Senior Financial Planning Analyst (CoSW)', 'Contract of Service', 5, 15, 'Contract of Service Worker, PG-15 (no JG on the chart). FMD organizational chart (actual), 9-4-2025.'),
    ('CORP-BUDGET-OFFICER-B-COSW', 'Corporate Budget Officer B (CoSW)', 'Contract of Service', 5, 15, 'Contract of Service Worker, SG-15 (no JG on the chart). FMD organizational chart (actual), 9-4-2025.'),
    ('CLERK-PROCESSOR-A-COSW', 'Clerk Processor A (CoSW)', 'Contract of Service', 6, 8, 'Contract of Service Worker, SG-8 (no JG on the chart). FMD organizational chart (actual), 9-4-2025.')
),
fmd_resolved AS (
    SELECT f.position_code, f.position_title, c.position_category_id, f.position_level, f.salary_grade, f.job_description
      FROM fmd_position f
      LEFT JOIN (SELECT DISTINCT ON (LOWER(category_name)) LOWER(category_name) AS category_key, position_category_id
                   FROM uac.position_categories
                  ORDER BY LOWER(category_name), position_category_id) c ON c.category_key = LOWER(f.category_name)
),
updated AS (
    UPDATE uac.positions p
       SET position_title       = f.position_title,
           position_category_id = f.position_category_id,
           position_level  = f.position_level,
           salary_grade    = f.salary_grade,
           job_description = f.job_description,
           updated_at      = CURRENT_TIMESTAMP
      FROM fmd_resolved f
     WHERE LOWER(p.position_code) = LOWER(f.position_code)
    RETURNING p.position_id
)
INSERT INTO uac.positions (position_code, position_title, position_category_id, position_level, salary_grade, step_increment, job_description, is_active)
SELECT f.position_code, f.position_title, f.position_category_id, f.position_level, f.salary_grade, 1, f.job_description, true
  FROM fmd_resolved f
 WHERE NOT EXISTS (SELECT 1 FROM uac.positions p WHERE LOWER(p.position_code) = LOWER(f.position_code));
