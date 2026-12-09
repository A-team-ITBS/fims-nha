-- ============================================================================
-- Disbursement Vouchers + Checks — sample data for the Check Disbursement
-- Voucher module (Check Preparation / Check Registry). Replaces the old,
-- fully-commented-out "08 - fims_disbursement_vouchers_sample.sql" (status
-- was a plain text column back then; it's status_id -> fims.settings_status
-- now, plus several newer workflow columns — see fims.disbursement_vouchers).
--
-- 15 DVs are left at FOR_TREASURY — exactly what CheckProcessingService::
-- getDvsForPrep() lists in the "Prepare Check" modal, so there's something
-- real to prepare a check against. The other 10 are seeded as already
-- RELEASED, each paired with a real fims.checks + fims.check_register row
-- against "NHA General Fund - Main"'s own Series A booklet (see "09 -
-- fims_bank_accounts_check_booklets_sample.sql"), so Check Registry has real
-- history to show. checks.status is PREPARED — saveCheck() itself always
-- inserts a freshly-prepared check at PREPARED (not ISSUED; that's only the
-- check_register's current_status, via its own PREPARED -> ISSUED mapping,
-- see CheckProcessingService's STATUS_TO_REGISTER map) — PREPARED only moves
-- on to RELEASED/ENCASHED/OUTSTANDING/STALE/CANCELLED/VOIDED through a
-- separate later status-update action. Deliberately NOT replicated: the
-- Payment JEV / cash_position debit saveCheck() posts live — this is sample
-- data standing in for that end state, not a re-run of the transaction.
-- ============================================================================

INSERT INTO fims.disbursement_vouchers
    (dv_no, dv_date, fiscal_yr, expense_class, status_id,
     requesting_department_id, dept_project, fund_source,
     claimant_name, claimant_address, employee_no_tin,
     particulars, gross_amount, net_amount, account_code,
     budget_amount, obligation_amount, balance_amount,
     created_by, submitted_by, submitted_at,
     fmd_approved_by, fmd_approved_at,
     accounting_processed_by, accounting_processed_at,
     treasury_released_by, treasury_released_at, remarks)
SELECT
    v.dv_no, v.dv_date::date, v.fiscal_yr, v.expense_class, st.id,
    v.requesting_department_id, v.dept_project, v.fund_source,
    v.claimant_name, v.claimant_address, v.employee_no_tin,
    v.particulars, v.amount, v.amount, v.account_code,
    v.amount, v.amount, 0,
    v.created_by, v.submitted_by, v.submitted_at::timestamp,
    v.fmd_approved_by, v.fmd_approved_at::timestamp,
    v.accounting_processed_by, v.accounting_processed_at::timestamp,
    v.treasury_released_by, v.treasury_released_at::timestamp, v.remarks
FROM (VALUES
    -- dv_no,          dv_date,      fiscal_yr, expense_class, dept_id, dept_project,                          fund_source,    claimant_name,                     claimant_address,                      employee_no_tin,   particulars,                                               amount,    account_code,  created_by, submitted_by, submitted_at,          fmd_approved_by, fmd_approved_at,       accounting_processed_by, accounting_processed_at, treasury_released_by, treasury_released_at,  status,          remarks
    ('DV-2026-00001', '2026-11-03', 2026, 'MOOE', 955, 'Planning Division - Office Supplies',  'General Fund', 'Maria Santos',                    NULL::text,                             NULL::text,         'Payment for office supplies, Q4 2026',                    15500.00,  '5-02-03-010', 2,          2,            '2026-11-01 09:00:00', 3,               '2026-11-02 10:00:00', 4,                       '2026-11-02 15:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00002', '2026-11-02', 2026, 'MOOE', 956, 'Fund Management Division - Training',  'General Fund', 'PHINMA Training Institute',       '123 Katipunan Ave, Quezon City',      NULL::text,         'Training fees for 10 staff, Financial Mgmt seminar',      42000.00,  '5-02-02-010', 2,          2,            '2026-10-30 09:00:00', 3,               '2026-10-31 10:00:00', 4,                       '2026-11-01 15:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00003', '2026-10-28', 2026, 'MOOE', 955, 'Planning Division - Utilities',        'General Fund', 'Manila Electric Company',         '1 Lopez Drive, Pasig City',           NULL::text,         'Electric bill, October 2026',                             68250.75,  '5-02-04-020', 2,          2,            '2026-10-26 09:00:00', 3,               '2026-10-27 10:00:00', 4,                       '2026-10-27 15:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00004', '2026-10-20', 2026, 'MOOE', 956, 'Fund Management Division - Travel',    'General Fund', 'Juan Dela Cruz',                  NULL::text,                             '123-456-789-000',  'Reimbursement for approved travel expenses, Region 3 site visit', 8750.00, '5-02-01-010', 2,          2,            '2026-10-20 08:30:00', 3,               '2026-10-21 11:00:00', 4,                       '2026-10-22 09:45:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00005', '2026-10-18', 2026, 'MOOE', 955, 'Planning Division - Supplies',         'General Fund', 'ABC Construction Supplies',       '45 Industrial Rd, Caloocan City',     NULL::text,         'Payment for construction materials, PO# 2026-0045',       125000.00, '5-02-13-040', 2,          2,            '2026-10-18 13:20:00', 3,               '2026-10-19 10:00:00', 4,                       '2026-10-20 16:10:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00006', '2026-10-15', 2026, 'MOOE', 956, 'Fund Management Division - Rent',      'General Fund', 'Ortigas Center Properties Inc.',  '789 Ortigas Ave, Pasig City',          NULL::text,         'Office rent, October 2026',                               55000.00,  '5-02-99-060', 2,          2,            '2026-10-15 08:00:00', 3,               '2026-10-16 09:30:00', 4,                       '2026-10-17 11:20:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00007', '2026-11-01', 2026, 'MOOE', 955, 'Planning Division - Equipment',        'General Fund', 'Office Depot Philippines',        '321 Shaw Blvd, Mandaluyong City',     NULL::text,         'Purchase of printers and scanners',                       32000.00,  '5-02-99-020', 4,          4,            '2026-10-29 09:00:00', 3,               '2026-10-30 10:00:00', 4,                       '2026-10-30 15:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00008', '2026-10-05', 2026, 'MOOE', 956, 'Fund Management Division - Travel',    'General Fund', 'Philippine Airlines',             NULL::text,                             NULL::text,         'Airfare for regional conference delegates',               18500.00,  '5-02-01-010', 2,          2,            '2026-10-02 10:00:00', 3,               '2026-10-03 11:00:00', 4,                       '2026-10-03 16:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00009', '2026-11-05', 2026, 'MOOE', 955, 'Planning Division - Communication',    'General Fund', 'PLDT Inc.',                       '116 E. Rodriguez Jr Ave, Quezon City', NULL::text,         'Internet and telephone bill, November 2026',              9800.00,   '5-02-05-020', 2,          2,            '2026-11-04 09:00:00', 3,               '2026-11-05 10:00:00', 4,                       '2026-11-05 15:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00010', '2026-11-04', 2026, 'MOOE', 956, 'Fund Management Division - Repairs',   'General Fund', 'AutoCare Motors Corp.',           '55 EDSA, Mandaluyong City',            NULL::text,         'Repair and maintenance of service vehicle',               22350.00,  '5-02-13-060', 2,          2,            '2026-11-03 10:15:00', 3,               '2026-11-04 09:00:00', 4,                       '2026-11-04 14:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00011', '2026-09-20', 2026, 'MOOE', 955, 'Planning Division - Security',         'General Fund', 'Guardforce Security Agency',      '88 Timog Ave, Quezon City',            NULL::text,         'Security services, August-September 2026',                95000.00,  '5-02-12-030', 2,          2,            '2026-09-18 08:30:00', 3,               '2026-09-19 10:00:00', 4,                       '2026-09-19 16:00:00',  2,                    '2026-09-22 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00012', '2026-09-10', 2026, 'MOOE', 956, 'Fund Management Division - Legal',     'General Fund', 'Atty. Ramon Villanueva',          NULL::text,                             '234-567-891-000',  'Professional fee, legal consultancy on loan documentation', 35000.00, '5-02-11-010', 2,          2,            '2026-09-08 09:00:00', 3,               '2026-09-09 10:30:00', 4,                       '2026-09-09 15:45:00',  2,                    '2026-09-12 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00013', '2026-09-05', 2026, 'MOOE', 955, 'Planning Division - Janitorial',       'General Fund', 'CleanPro Services Inc.',          'Shaw Blvd, Mandaluyong City',          NULL::text,         'Janitorial services, August 2026',                        48000.00,  '5-02-12-020', 2,          2,            '2026-09-03 09:00:00', 3,               '2026-09-04 10:00:00', 4,                       '2026-09-04 15:00:00',  2,                    '2026-09-08 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00014', '2026-08-28', 2026, 'MOOE', 956, 'Fund Management Division - Water',     'General Fund', 'Maynilad Water Services Inc.',    'MWSI Building, Pasay City',            NULL::text,         'Water bill, August 2026',                                 7650.30,   '5-02-04-010', 4,          4,            '2026-08-26 09:00:00', 3,               '2026-08-27 10:00:00', 4,                       '2026-08-27 15:30:00',  2,                    '2026-08-29 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00015', '2026-08-20', 2026, 'MOOE', 955, 'Planning Division - Fidelity Bond',    'General Fund', 'Government Service Insurance System', 'GSIS Headquarters, Pasay City',    NULL::text,         'Fidelity bond premium, CY 2026',                          12500.00,  '5-02-15-020', 4,          4,            '2026-08-18 09:00:00', 3,               '2026-08-19 10:00:00', 4,                       '2026-08-19 15:00:00',  2,                    '2026-08-21 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00016', '2026-11-10', 2026, 'MOOE', 955, 'Planning Division - Courier',           'General Fund', 'LBC Express',                     'Pasong Tamo, Makati City',             NULL::text,         'Courier services for regional offices, November 2026',   3200.00,   '5-02-05-010', 2,          2,            '2026-11-08 09:00:00', 3,               '2026-11-09 10:00:00', 4,                       '2026-11-09 15:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00017', '2026-11-09', 2026, 'MOOE', 956, 'Fund Management Division - Fuel',       'General Fund', 'Petron Corporation',              'Petron Megaplaza, Makati City',        NULL::text,         'Fuel, oil and lubricants for official vehicles, November 2026', 14200.50, '5-02-03-090', 2,     2,            '2026-11-07 08:00:00', 3,               '2026-11-08 09:30:00', 4,                       '2026-11-08 16:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00018', '2026-11-07', 2026, 'MOOE', 955, 'Planning Division - Advertising',       'General Fund', 'Manila Bulletin Publishing Corp.', 'Intramuros, Manila',                  NULL::text,         'Publication of public bidding notice',                    9500.00,   '5-02-99-010', 4,          4,            '2026-11-05 09:00:00', 3,               '2026-11-06 10:00:00', 4,                       '2026-11-06 15:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00019', '2026-11-06', 2026, 'MOOE', 956, 'Fund Management Division - Meetings',   'General Fund', 'Red Ribbon Bakeshop',             NULL::text,                             NULL::text,         'Meals for stakeholders meeting, Board of Directors',      6200.00,   '5-02-99-030', 2,          2,            '2026-11-04 08:00:00', 3,               '2026-11-05 09:30:00', 4,                       '2026-11-05 14:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00020', '2026-11-11', 2026, 'MOOE', 955, 'Planning Division - Misc',              'General Fund', 'SM Supplies Trading',             'SM City Caloocan, Caloocan City',      NULL::text,         'Miscellaneous office maintenance supplies',               4850.00,   '5-02-99-990', 2,          2,            '2026-11-09 09:00:00', 3,               '2026-11-10 10:00:00', 4,                       '2026-11-10 15:00:00',  NULL::int,            NULL::text,            'FOR_TREASURY', 'Ready for check preparation'),
    ('DV-2026-00021', '2026-08-12', 2026, 'MOOE', 956, 'Fund Management Division - Courier',    'General Fund', 'LBC Express',                     'Pasong Tamo, Makati City',             NULL::text,         'Courier services for regional offices, August 2026',      2950.00,   '5-02-05-010', 2,          2,            '2026-08-10 09:00:00', 3,               '2026-08-11 10:00:00', 4,                       '2026-08-11 15:00:00',  2,                    '2026-08-14 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00022', '2026-08-05', 2026, 'MOOE', 955, 'Planning Division - Fuel',              'General Fund', 'Petron Corporation',              'Petron Megaplaza, Makati City',        NULL::text,         'Fuel, oil and lubricants for official vehicles, August 2026', 13850.00, '5-02-03-090', 4,       4,            '2026-08-03 08:00:00', 3,               '2026-08-04 09:30:00', 4,                       '2026-08-04 16:00:00',  2,                    '2026-08-07 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00023', '2026-07-29', 2026, 'MOOE', 956, 'Fund Management Division - Advertising','General Fund', 'Manila Bulletin Publishing Corp.', 'Intramuros, Manila',                  NULL::text,         'Publication of public bidding notice',                    9200.00,   '5-02-99-010', 2,          2,            '2026-07-27 09:00:00', 3,               '2026-07-28 10:00:00', 4,                       '2026-07-28 15:00:00',  2,                    '2026-07-31 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00024', '2026-07-22', 2026, 'MOOE', 955, 'Planning Division - Representation',    'General Fund', 'Red Ribbon Bakeshop',             NULL::text,                             NULL::text,         'Meals for stakeholders meeting, management committee',   5800.00,   '5-02-99-030', 2,          2,            '2026-07-20 08:00:00', 3,               '2026-07-21 09:30:00', 4,                       '2026-07-21 14:00:00',  2,                    '2026-07-24 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00025', '2026-07-15', 2026, 'MOOE', 956, 'Fund Management Division - Misc',       'General Fund', 'SM Supplies Trading',             'SM City Caloocan, Caloocan City',      NULL::text,         'Miscellaneous office maintenance supplies',               4200.00,   '5-02-99-990', 4,          4,            '2026-07-13 09:00:00', 3,               '2026-07-14 10:00:00', 4,                       '2026-07-14 15:00:00',  2,                    '2026-07-17 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00026', '2026-12-04', 2026, 'MOOE', 955, 'Planning Division - Office Supplies',   'General Fund', 'National Bookstore Corp.',        'Recto Ave, Manila',                    NULL::text,         'Payment for office supplies, December 2026',              11200.00,  '5-02-03-010', 2,          2,            '2026-12-02 09:00:00', 3,               '2026-12-03 10:00:00', 4,                       '2026-12-03 15:00:00',  2,                    '2026-12-04 09:00:00', 'RELEASED',     'Released via check'),
    ('DV-2026-00027', '2026-12-04', 2026, 'MOOE', 956, 'Fund Management Division - Communication','General Fund', 'Globe Telecom Inc.',            'Mandaluyong City',                     NULL::text,         'Internet and telephone bill, December 2026',              8900.00,   '5-02-05-020', 2,          2,            '2026-12-02 09:00:00', 3,               '2026-12-03 10:00:00', 4,                       '2026-12-03 15:00:00',  2,                    '2026-12-04 09:00:00', 'RELEASED',     'Released via check')
) AS v(dv_no, dv_date, fiscal_yr, expense_class, requesting_department_id, dept_project, fund_source, claimant_name, claimant_address, employee_no_tin, particulars, amount, account_code, created_by, submitted_by, submitted_at, fmd_approved_by, fmd_approved_at, accounting_processed_by, accounting_processed_at, treasury_released_by, treasury_released_at, status, remarks)
JOIN fims.settings_status st ON st.status_for = 'disbursement_voucher' AND st.name = v.status
WHERE NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers dv WHERE dv.dv_no = v.dv_no);

-- ---------------------------------------------------------------------------
-- Checks — one PREPARED check per RELEASED DV above, against "NHA General
-- Fund - Main"'s own Series A booklet (0000001-0000050). check_register's
-- current_status is 'ISSUED' — that's PREPARED's own mapped register state
-- (CheckProcessingService's STATUS_TO_REGISTER), not a further checks.status.
-- ---------------------------------------------------------------------------
INSERT INTO fims.checks
    (booklet_id, bank_account_id, check_number, check_date, dv_id, dv_number, payee, amount, entry_type, status,
     signatory1_name, signatory1_designation, signatory2_name, signatory2_designation, prepared_by, prepared_at, printed_at)
SELECT cb.booklet_id, ba.bank_account_id, v.check_number, v.check_date::date, dv.dv_id, dv.dv_no, dv.claimant_name, dv.net_amount,
       'Issued', 'PREPARED', 'Juan M. Reyes', 'Treasurer', 'Maria L. Santos', 'Accountant III', 2, v.check_date::timestamp, v.check_date::timestamp
FROM (VALUES
    -- dv_no,           check_number, check_date
    ('DV-2026-00011',   '0000001',    '2026-09-22'),
    ('DV-2026-00012',   '0000002',    '2026-09-12'),
    ('DV-2026-00013',   '0000003',    '2026-09-08'),
    ('DV-2026-00014',   '0000004',    '2026-08-29'),
    ('DV-2026-00015',   '0000005',    '2026-08-21'),
    ('DV-2026-00021',   '0000006',    '2026-08-14'),
    ('DV-2026-00022',   '0000007',    '2026-08-07'),
    ('DV-2026-00023',   '0000008',    '2026-07-31'),
    ('DV-2026-00024',   '0000009',    '2026-07-24'),
    ('DV-2026-00025',   '0000010',    '2026-07-17'),
    ('DV-2026-00026',   '0000011',    '2026-12-04'),
    ('DV-2026-00027',   '0000012',    '2026-12-04')
) AS v(dv_no, check_number, check_date)
JOIN fims.disbursement_vouchers dv ON dv.dv_no = v.dv_no
JOIN fims.bank_accounts ba ON ba.account_number = '1461-1234-56'
JOIN fims.check_booklets cb ON cb.bank_account_id = ba.bank_account_id AND cb.series = 'A'
WHERE NOT EXISTS (
    SELECT 1 FROM fims.checks c WHERE c.bank_account_id = ba.bank_account_id AND c.check_number = v.check_number
);

INSERT INTO fims.check_register
    (bank_account_id, check_number, check_series, check_id, entry_date, entry_type, current_status,
     payee_name, amount, voucher_reference, booklet_no, department_type, recorded_by, recorded_at)
SELECT ba.bank_account_id, v.check_number, 'A', c.check_id, v.check_date::date, 'ISSUED', 'ISSUED',
       dv.claimant_name, dv.net_amount, dv.dv_no, 'A', 'main', 2, v.check_date::timestamp
FROM (VALUES
    ('DV-2026-00011',   '0000001',    '2026-09-22'),
    ('DV-2026-00012',   '0000002',    '2026-09-12'),
    ('DV-2026-00013',   '0000003',    '2026-09-08'),
    ('DV-2026-00014',   '0000004',    '2026-08-29'),
    ('DV-2026-00015',   '0000005',    '2026-08-21'),
    ('DV-2026-00021',   '0000006',    '2026-08-14'),
    ('DV-2026-00022',   '0000007',    '2026-08-07'),
    ('DV-2026-00023',   '0000008',    '2026-07-31'),
    ('DV-2026-00024',   '0000009',    '2026-07-24'),
    ('DV-2026-00025',   '0000010',    '2026-07-17'),
    ('DV-2026-00026',   '0000011',    '2026-12-04'),
    ('DV-2026-00027',   '0000012',    '2026-12-04')
) AS v(dv_no, check_number, check_date)
JOIN fims.disbursement_vouchers dv ON dv.dv_no = v.dv_no
JOIN fims.bank_accounts ba ON ba.account_number = '1461-1234-56'
JOIN fims.checks c ON c.bank_account_id = ba.bank_account_id AND c.check_number = v.check_number
WHERE NOT EXISTS (
    SELECT 1 FROM fims.check_register cr WHERE cr.bank_account_id = ba.bank_account_id AND cr.check_number = v.check_number
);
